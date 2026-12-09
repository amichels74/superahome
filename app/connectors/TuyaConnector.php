<?php
declare(strict_types=1);

/**
 * Conector da nuvem Tuya (app Smart Life e marcas que usam Tuya, como NovaDigital).
 * Usa a API oficial (Tuya OpenAPI) com assinatura HMAC-SHA256.
 * Documentação: https://developer.tuya.com/en/docs/iot/new-singnature
 */
final class TuyaConnector implements Connector
{
    private const TOKEN_CACHE_KEY = 'tuya_token';
    /** Cômodos quase nunca mudam: guardamos por 15 minutos para economizar chamadas. */
    private const ROOMS_CACHE_SECONDS = 900;

    /** Categorias Tuya que são luzes / tomadas e interruptores / sensores. */
    private const LIGHT_CATEGORIES  = ['dj', 'dd', 'fwd', 'dc', 'xdd', 'fsd', 'tgq', 'tgkg', 'gyd', 'tyndj'];
    private const SWITCH_CATEGORIES = ['kg', 'cz', 'pc', 'tdq', 'dlq', 'qn', 'kj', 'cl'];

    private const SWITCH_CODES = ['switch_led', 'switch_1', 'switch', 'switch_led_1'];
    private const BRIGHT_CODES = [
        'bright_value_v2' => [10, 1000],
        'bright_value_1'  => [10, 1000],
        'bright_value'    => [25, 255],
    ];

    public static function configured(): bool
    {
        $c = config('tuya', []);
        return !empty($c['access_id']) && !empty($c['access_secret']);
    }

    public function provider(): string
    {
        return 'tuya';
    }

    public function label(): string
    {
        return 'Tuya / Smart Life';
    }

    // ------------------------------------------------------------------
    // Dispositivos
    // ------------------------------------------------------------------

    /** Categorias que são o próprio hub/gateway: não aparecem como aparelho. */
    private const GATEWAY_CATEGORIES = ['wg', 'wg2', 'wfcon', 'wgsxj', 'zigbee_gw'];
    private const COVER_CATEGORIES = ['cl', 'clkg', 'mc', 'ckmkzq'];

    /** Erros ao ler cômodos (mostrados na página de diagnóstico). */
    private array $roomErrors = [];

    /** @return list<array<string,mixed>> dispositivos crus da Tuya */
    private function rawDevices(): array
    {
        $raw = [];
        $lastRowKey = '';
        for ($page = 0; $page < 20; $page++) {
            $query = ['size' => 100] + ($lastRowKey !== '' ? ['last_row_key' => $lastRowKey] : []);
            $result = $this->request('GET', '/v1.0/iot-01/associated-users/devices', $query);
            foreach ($result['devices'] ?? [] as $d) {
                $raw[] = $d;
            }
            $lastRowKey = (string) ($result['last_row_key'] ?? '');
            if (empty($result['has_more']) || $lastRowKey === '') {
                break;
            }
        }
        return $raw;
    }

    public static function isGateway(array $d): bool
    {
        $category = (string) ($d['category'] ?? '');
        return in_array($category, self::GATEWAY_CATEGORIES, true) || str_starts_with($category, 'wg');
    }

    public function listDevices(array $connection): array
    {
        $raw = array_values(array_filter($this->rawDevices(), fn ($d) => !self::isGateway($d)));
        $rooms = $this->cachedRoomNames($raw);
        $devices = [];
        foreach ($raw as $d) {
            foreach (self::mapDevice($d) as $mapped) {
                $mapped['room'] = $rooms[(string) $d['id']] ?? null;
                $devices[] = $mapped;
            }
        }
        return $devices;
    }

    /** Dados técnicos para a página de diagnóstico (sem chaves nem senhas). */
    public function diagnostics(): array
    {
        $raw = $this->rawDevices();
        $rooms = $this->roomNames(array_values(array_filter($raw, fn ($d) => !self::isGateway($d))));
        $out = [];
        foreach ($raw as $d) {
            $out[] = [
                'name'     => (string) ($d['name'] ?? ''),
                'category' => (string) ($d['category'] ?? ''),
                'online'   => (bool) ($d['online'] ?? false),
                'home'     => isset($d['owner_id']) ? 'sim' : 'não',
                'room'     => $rooms[(string) $d['id']] ?? null,
                'gateway'  => self::isGateway($d),
                'status'   => array_map(fn ($s) => ($s['code'] ?? '?') . ' = ' . json_encode($s['value'] ?? null), $d['status'] ?? []),
            ];
        }
        return [
            'devices'     => $out,
            'room_errors' => array_values(array_unique($this->roomErrors)),
            'calls'       => self::callStats(),
        ];
    }

    /** Chamadas feitas à Tuya hoje e no mês (contador aproximado, para acompanhar o limite do plano). */
    public static function callStats(): array
    {
        return [
            'today' => (int) (Cache::get('tuya_calls_' . gmdate('Y-m-d')) ?? 0),
            'month' => (int) (Cache::get('tuya_calls_' . gmdate('Y-m')) ?? 0),
        ];
    }

    private static function countCall(): void
    {
        try {
            foreach (['tuya_calls_' . gmdate('Y-m-d') => 2 * 86400, 'tuya_calls_' . gmdate('Y-m') => 40 * 86400] as $key => $ttl) {
                Cache::set($key, (string) ((int) (Cache::get($key) ?? 0) + 1), $ttl);
            }
        } catch (Throwable) {
            // O contador nunca pode atrapalhar o funcionamento
        }
    }

    /** Cômodos com cache: só consulta a Tuya de novo a cada 15 minutos (ou se aparecer aparelho novo). */
    private function cachedRoomNames(array $devices): array
    {
        $ids = array_map(fn ($d) => (string) ($d['id'] ?? ''), $devices);
        sort($ids);
        $key = 'tuya_rooms_' . substr(hash('sha256', implode(',', $ids)), 0, 32);
        $cached = Cache::get($key);
        if ($cached !== null && is_array($map = json_decode($cached, true))) {
            return $map;
        }
        $map = $this->roomNames($devices);
        // Se deu erro, tenta de novo em 2 minutos em vez de 15
        Cache::set($key, json_encode($map, JSON_UNESCAPED_UNICODE), $this->roomErrors ? 120 : self::ROOMS_CACHE_SECONDS);
        return $map;
    }

    public function sendCommand(array $connection, array $device, array $command): array
    {
        $state = $device['state'];
        $meta = $state['_tuya'] ?? [];
        $commands = [];
        $action = (string) ($command['action'] ?? '');

        switch ($action) {
            case 'turn_on':
            case 'turn_off':
            case 'toggle':
                if (empty($meta['switch'])) {
                    throw new InvalidArgumentException('Este dispositivo não pode ser ligado/desligado.');
                }
                $on = match ($action) {
                    'turn_on'  => true,
                    'turn_off' => false,
                    default    => empty($state['on']),
                };
                $commands[] = ['code' => $meta['switch'], 'value' => $on];
                $state['on'] = $on;
                break;

            case 'set_brightness':
                if (empty($meta['bright'])) {
                    throw new InvalidArgumentException('Este dispositivo não tem ajuste de brilho.');
                }
                $pct = max(1, min(100, (int) ($command['value'] ?? 100)));
                [$min, $max] = [(int) $meta['bright_min'], (int) $meta['bright_max']];
                $value = (int) round($min + ($max - $min) * $pct / 100);
                if (!empty($meta['switch']) && empty($state['on'])) {
                    $commands[] = ['code' => $meta['switch'], 'value' => true];
                    $state['on'] = true;
                }
                $commands[] = ['code' => $meta['bright'], 'value' => $value];
                $state['brightness'] = $pct;
                break;

            case 'open':
            case 'close':
            case 'stop':
                if (empty($meta['control'])) {
                    throw new InvalidArgumentException('Este dispositivo não é uma cortina.');
                }
                $commands[] = ['code' => $meta['control'], 'value' => $action];
                $state['moving'] = $action;
                break;

            case 'set_position':
                if (empty($meta['position'])) {
                    throw new InvalidArgumentException('Esta cortina não aceita posição.');
                }
                $pos = max(0, min(100, (int) ($command['value'] ?? 0)));
                $commands[] = ['code' => $meta['position'], 'value' => $pos];
                $state['position'] = $pos;
                break;

            default:
                throw new InvalidArgumentException('Comando não suportado.');
        }

        // Interruptores de várias teclas são guardados como "idDoAparelho#switch_2"
        $realId = explode('#', (string) $device['provider_device_id'])[0];
        $this->request('POST', '/v1.0/devices/' . rawurlencode($realId) . '/commands', [], ['commands' => $commands]);
        return $state;
    }

    /**
     * Converte um dispositivo da Tuya para o formato padrão do SuperaHome.
     * Interruptores com várias teclas viram um cartão por tecla.
     * Público e estático para poder ser testado sem acesso à nuvem.
     * @return list<array<string,mixed>>
     */
    public static function mapDevice(array $d): array
    {
        $status = [];
        foreach ($d['status'] ?? [] as $s) {
            if (isset($s['code'])) {
                $status[$s['code']] = $s['value'] ?? null;
            }
        }
        $category = (string) ($d['category'] ?? '');
        $id = (string) $d['id'];
        $name = (string) ($d['name'] ?? 'Dispositivo');
        $online = (bool) ($d['online'] ?? false);
        $common = [];
        $meta = [];

        if (isset($status['battery_percentage']) && is_numeric($status['battery_percentage'])) {
            $common['battery'] = (int) $status['battery_percentage'];
        }

        // Cortinas
        $control = isset($status['control']) && is_string($status['control']) ? 'control'
            : (isset($status['mach_operate']) ? 'mach_operate' : null);
        if ($control || in_array($category, self::COVER_CATEGORIES, true)) {
            $state = $common;
            if ($control) {
                $meta['control'] = $control;
            }
            foreach (['percent_control', 'position'] as $code) {
                if (isset($status[$code]) && is_numeric($status[$code])) {
                    $meta['position'] = $code;
                    $state['position'] = (int) $status[$code];
                    break;
                }
            }
            if (isset($status['percent_state']) && is_numeric($status['percent_state'])) {
                $state['position'] = (int) $status['percent_state'];
            }
            if ($meta) {
                $state['_tuya'] = $meta + ['category' => $category];
                return [['id' => $id, 'name' => $name, 'type' => 'cover', 'room' => null, 'state' => $state, 'online' => $online]];
            }
        }

        // Interruptores de várias teclas (switch_1, switch_2, switch_3...)
        $gangs = [];
        foreach ($status as $code => $value) {
            if (preg_match('/^switch_(\d+)$/', (string) $code, $m) && is_bool($value)) {
                $gangs[(int) $m[1]] = $code;
            }
        }
        ksort($gangs);
        if (count($gangs) > 1 && !in_array($category, self::LIGHT_CATEGORIES, true)) {
            $out = [];
            foreach ($gangs as $n => $code) {
                $out[] = [
                    'id'     => $n === array_key_first($gangs) ? $id : $id . '#' . $code,
                    'name'   => $name . ' – tecla ' . $n,
                    'type'   => 'switch',
                    'room'   => null,
                    'state'  => $common + ['on' => $status[$code], '_tuya' => ['switch' => $code, 'category' => $category]],
                    'online' => $online,
                ];
            }
            return $out;
        }

        $state = $common;
        foreach (self::SWITCH_CODES as $code) {
            if (array_key_exists($code, $status) && is_bool($status[$code])) {
                $meta['switch'] = $code;
                $state['on'] = $status[$code];
                break;
            }
        }
        foreach (self::BRIGHT_CODES as $code => [$min, $max]) {
            if (isset($status[$code]) && is_numeric($status[$code])) {
                $meta += ['bright' => $code, 'bright_min' => $min, 'bright_max' => $max];
                $state['brightness'] = max(1, min(100, (int) round(((float) $status[$code] - $min) / ($max - $min) * 100)));
                break;
            }
        }
        if (isset($status['cur_power']) && is_numeric($status['cur_power'])) {
            $state['power_w'] = round((float) $status['cur_power'] / 10, 1);
        }
        if (isset($status['doorcontact_state'])) {
            $state['contact'] = $status['doorcontact_state'] ? 'open' : 'closed';
        }
        foreach (['va_temperature', 'temp_current'] as $code) {
            if (isset($status[$code]) && is_numeric($status[$code])) {
                $state['temperature'] = round((float) $status[$code] / 10, 1);
                break;
            }
        }
        foreach (['va_humidity', 'humidity_value'] as $code) {
            if (isset($status[$code]) && is_numeric($status[$code])) {
                $h = (float) $status[$code];
                $state['humidity'] = (int) round($h > 100 ? $h / 10 : $h);
                break;
            }
        }
        if (isset($status['pir'])) {
            $state['motion'] = $status['pir'] === 'pir';
        }

        if (in_array($category, self::LIGHT_CATEGORIES, true) || isset($meta['bright'])) {
            $type = isset($meta['switch']) ? 'light' : 'sensor';
        } elseif (in_array($category, self::SWITCH_CATEGORIES, true) || isset($meta['switch'])) {
            $type = isset($meta['switch']) ? 'switch' : 'sensor';
        } else {
            $type = 'sensor';
        }

        $state['_tuya'] = $meta + ['category' => $category];

        return [['id' => $id, 'name' => $name, 'type' => $type, 'room' => null, 'state' => $state, 'online' => $online]];
    }

    /** Nome do cômodo de cada dispositivo (melhor esforço: se falhar, fica "Sem cômodo"). */
    private function roomNames(array $devices): array
    {
        $map = [];
        $homes = array_filter(array_map(fn ($d) => (string) ($d['owner_id'] ?? ''), $devices));
        // Se a lista não trouxer a casa, busca as casas pelo usuário dono dos aparelhos
        if (!$homes) {
            foreach (array_unique(array_filter(array_map(fn ($d) => (string) ($d['uid'] ?? ''), $devices))) as $uid) {
                try {
                    foreach ((array) $this->request('GET', '/v1.0/users/' . rawurlencode($uid) . '/homes') as $h) {
                        if (isset($h['home_id'])) {
                            $homes[] = (string) $h['home_id'];
                        }
                    }
                } catch (Throwable $e) {
                    $this->roomErrors[] = 'casas do usuário: ' . $e->getMessage();
                }
            }
        }
        if (!$homes) {
            $this->roomErrors[] = 'a Tuya não informou a casa dos aparelhos';
        }
        foreach (array_unique($homes) as $homeId) {
            try {
                $rooms = $this->request('GET', '/v1.0/homes/' . rawurlencode($homeId) . '/rooms');
                $roomList = $rooms['rooms'] ?? (array_is_list($rooms) ? $rooms : []);
                if (!$roomList) {
                    $this->roomErrors[] = 'a casa não tem cômodos cadastrados na Tuya';
                }
                foreach ($roomList as $room) {
                    $roomId = (string) ($room['room_id'] ?? $room['id'] ?? '');
                    if ($roomId === '') {
                        continue;
                    }
                    $list = $this->request('GET', '/v1.0/homes/' . rawurlencode($homeId) . '/rooms/' . rawurlencode($roomId) . '/devices');
                    $list = $list['devices'] ?? $list;
                    foreach ((array) $list as $dev) {
                        $devId = is_array($dev) ? (string) ($dev['id'] ?? $dev['dev_id'] ?? '') : (string) $dev;
                        if ($devId !== '') {
                            $map[$devId] = (string) ($room['name'] ?? 'Cômodo');
                        }
                    }
                }
            } catch (Throwable $e) {
                $this->roomErrors[] = 'cômodos: ' . $e->getMessage();
                error_log('[SuperaHome] Tuya: cômodos indisponíveis: ' . $e->getMessage());
            }
        }
        return $map;
    }

    // ------------------------------------------------------------------
    // Comunicação com a nuvem Tuya
    // ------------------------------------------------------------------

    private function endpoint(): string
    {
        return rtrim((string) (config('tuya')['endpoint'] ?? '') ?: 'https://openapi.tuyaus.com', '/');
    }

    private function token(bool $refresh = false): string
    {
        if (!$refresh && ($cached = Cache::get(self::TOKEN_CACHE_KEY))) {
            return $cached;
        }
        $result = $this->request('GET', '/v1.0/token', ['grant_type' => 1], null, false);
        $token = (string) ($result['access_token'] ?? '');
        if ($token === '') {
            throw new RuntimeException('Tuya não devolveu token de acesso.');
        }
        $ttl = max(60, (int) ($result['expire_time'] ?? 7200) - 300);
        Cache::set(self::TOKEN_CACHE_KEY, $token, $ttl);
        return $token;
    }

    /** Monta a string assinada conforme a especificação da Tuya. */
    public static function sign(string $clientId, string $secret, string $accessToken, string $t, string $nonce,
                                string $method, string $pathWithQuery, string $body): string
    {
        $stringToSign = strtoupper($method) . "\n" . hash('sha256', $body) . "\n\n" . $pathWithQuery;
        return strtoupper(hash_hmac('sha256', $clientId . $accessToken . $t . $nonce . $stringToSign, $secret));
    }

    /** @return array<string,mixed> o campo "result" da resposta */
    private function request(string $method, string $path, array $query = [], ?array $body = null,
                             bool $withToken = true, bool $retried = false): array
    {
        $cfg = config('tuya', []);
        ksort($query);
        $pathWithQuery = $path . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        $bodyJson = $body === null ? '' : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $token = $withToken ? $this->token() : '';
        $t = (string) (int) round(microtime(true) * 1000);
        $nonce = bin2hex(random_bytes(16));

        $headers = [
            'client_id: ' . $cfg['access_id'],
            't: ' . $t,
            'nonce: ' . $nonce,
            'sign_method: HMAC-SHA256',
            'sign: ' . self::sign($cfg['access_id'], $cfg['access_secret'], $token, $t, $nonce, $method, $pathWithQuery, $bodyJson),
            'Content-Type: application/json',
            'lang: pt',
        ];
        if ($withToken) {
            $headers[] = 'access_token: ' . $token;
        }

        self::countCall();
        [$status, $response] = self::http($method, $this->endpoint() . $pathWithQuery, $headers, $bodyJson);
        $data = json_decode($response, true);
        if (!is_array($data)) {
            throw new RuntimeException("Tuya: resposta inválida (HTTP {$status}).");
        }
        if (empty($data['success'])) {
            $code = (string) ($data['code'] ?? '');
            // 1010/1011: token inválido ou expirado -> renova uma vez
            if ($withToken && !$retried && in_array($code, ['1010', '1011'], true)) {
                Cache::forget(self::TOKEN_CACHE_KEY);
                $this->token(true);
                return $this->request($method, $path, $query, $body, $withToken, true);
            }
            throw new RuntimeException('Tuya: erro ' . $code . ' - ' . ($data['msg'] ?? 'desconhecido'));
        }
        $result = $data['result'] ?? [];
        return is_array($result) ? $result : ['value' => $result];
    }

    /** @return array{0:int,1:string} */
    private static function http(string $method, string $url, array $headers, string $body): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST  => $method,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_CONNECTTIMEOUT => 8,
            ]);
            if ($body !== '') {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
            $response = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            if ($response === false) {
                throw new RuntimeException('Tuya: falha de conexão (' . $error . ').');
            }
            return [$status, (string) $response];
        }

        $context = stream_context_create(['http' => [
            'method'        => $method,
            'header'        => implode("\r\n", $headers),
            'content'       => $body,
            'timeout'       => 15,
            'ignore_errors' => true,
        ]]);
        $response = @file_get_contents($url, false, $context);
        if ($response === false) {
            throw new RuntimeException('Tuya: falha de conexão.');
        }
        $status = 0;
        if (isset($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $m)) {
            $status = (int) $m[1];
        }
        return [$status, $response];
    }
}
