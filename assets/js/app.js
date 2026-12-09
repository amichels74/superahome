(() => {
  'use strict';

  const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.content ?? '';
  const csrf = meta('csrf-token');
  const base = meta('base-url');
  const pretty = meta('pretty-urls') === '1';
  const apiUrl = (path) => (pretty ? base + path : `${base}?r=${encodeURIComponent(path)}`);

  async function sendCommand(id, action, value) {
    const res = await fetch(apiUrl(`api/dispositivos/${id}/comando`), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ action, value }),
      credentials: 'same-origin',
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || 'Falha ao enviar comando.');
    return data.state;
  }

  function render(card, state) {
    const on = Boolean(state.on);
    card.classList.toggle('is-on', on);
    const sw = card.querySelector('.switch');
    if (sw) sw.setAttribute('aria-checked', on ? 'true' : 'false');
    const label = card.querySelector('.label-state');
    if (label) label.textContent = on ? 'Ligado' : 'Desligado';
    const power = card.querySelector('.power');
    if (power && 'power_w' in state) power.textContent = state.power_w;
    const range = card.querySelector('.brightness');
    if (range && 'brightness' in state) range.value = state.brightness;
    const counter = document.getElementById('stat-on');
    if (counter) counter.textContent = document.querySelectorAll('.device.is-on').length;
  }

  function toast(message) {
    const el = document.createElement('div');
    el.className = 'toast';
    el.textContent = message;
    document.body.appendChild(el);
    setTimeout(() => el.remove(), 3500);
  }

  document.addEventListener('click', async (ev) => {
    const btn = ev.target.closest('.cover-btn');
    if (btn) {
      const card = btn.closest('.device');
      btn.disabled = true;
      try {
        await sendCommand(card.dataset.id, btn.dataset.action);
        toast(btn.dataset.action === 'open' ? 'Abrindo…' : btn.dataset.action === 'close' ? 'Fechando…' : 'Parado');
      } catch (err) {
        toast(err.message);
      } finally {
        btn.disabled = false;
      }
    }
  });

  document.addEventListener('click', async (ev) => {
    const sw = ev.target.closest('.switch');
    if (!sw) return;
    const card = sw.closest('.device');
    sw.disabled = true;
    try {
      render(card, await sendCommand(card.dataset.id, 'toggle'));
    } catch (err) {
      toast(err.message);
    } finally {
      sw.disabled = false;
    }
  });

  // Atualiza os cartões periodicamente (mudanças feitas pelo app Smart Life, Alexa etc.)
  async function poll() {
    if (document.hidden || !document.querySelector('.device')) return;
    try {
      const res = await fetch(apiUrl('api/dispositivos'), { credentials: 'same-origin' });
      if (!res.ok) return;
      const { devices } = await res.json();
      for (const d of devices) {
        const card = document.querySelector(`.device[data-id="${d.id}"]`);
        if (!card || card.contains(document.activeElement)) continue;
        if (['light', 'switch'].includes(d.type) && d.online) render(card, d.state);
      }
    } catch (_) { /* sem conexão: tenta na próxima */ }
  }
  // Economia de chamadas: atualiza a cada 30 s e pausa depois de 10 min sem ninguém mexer na tela
  // (ex.: tablet na parede). Qualquer toque, clique ou tecla volta a atualizar na hora.
  const POLL_MS = 30000;
  const IDLE_MS = 10 * 60 * 1000;
  let lastActivity = Date.now();
  let lastPoll = Date.now();
  const isIdle = () => Date.now() - lastActivity > IDLE_MS;
  setInterval(() => {
    if (isIdle()) return;
    lastPoll = Date.now();
    poll();
  }, POLL_MS);
  const wake = () => {
    const wasIdle = isIdle();
    lastActivity = Date.now();
    if (wasIdle && Date.now() - lastPoll > POLL_MS) { lastPoll = Date.now(); poll(); }
  };
  ['pointerdown', 'keydown', 'touchstart', 'scroll'].forEach((t) => document.addEventListener(t, wake, { passive: true }));
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) return;
    lastActivity = Date.now();
    lastPoll = Date.now();
    poll();
  });

  document.addEventListener('change', async (ev) => {
    const pos = ev.target.closest('.position');
    if (!pos) return;
    const card = pos.closest('.device');
    try {
      const state = await sendCommand(card.dataset.id, 'set_position', Number(pos.value));
      const label = card.querySelector('.pos');
      if (label) label.textContent = state.position;
    } catch (err) {
      toast(err.message);
    }
  });

  document.addEventListener('change', async (ev) => {
    const range = ev.target.closest('.brightness');
    if (!range) return;
    const card = range.closest('.device');
    try {
      render(card, await sendCommand(card.dataset.id, 'set_brightness', Number(range.value)));
    } catch (err) {
      toast(err.message);
    }
  });
})();
