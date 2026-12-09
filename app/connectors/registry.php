<?php
declare(strict_types=1);

final class Connectors
{
    /** Atualiza os estados vindos da nuvem no máximo a cada N segundos. */
    private const REFRESH_SECONDS = 60;

    /** @return array<string,Connector> conectores disponíveis */
    public static function all(): array
    {
        static $list = null;
        if ($list === null) {
            $list = [];
            $available = [new DemoConnector()];
            if (TuyaConnector::configured()) {
                $available[] = new TuyaConnector();
            }
            foreach ($available as $c) {
                $list[$c->provider()] = $c;
            }
        }
        return $list;
    }

    public static function get(string $provider): Connector
    {
        $all = self::all();
        if (!isset($all[$provider])) {
            throw new InvalidArgumentException('Hub não suportado: ' . $provider);
        }
        return $all[$provider];
    }

    /** Hubs reais que o usuário pode conectar agora (além da demonstração). */
    public static function connectable(array $user): array
    {
        $out = [];
        // Fase de desenvolvimento: a Tuya está vinculada à conta Smart Life da
        // administradora, então só a conta administradora pode conectá-la.
        if (TuyaConnector::configured() && Auth::isAdmin($user)) {
            $out['tuya'] = 'Tuya / Smart Life';
        }
        return $out;
    }

    /** Marcas planejadas, exibidas como "em breve" na tela. */
    public static function upcoming(array $user): array
    {
        $list = ['Tuya / Smart Life', 'Samsung SmartThings', 'Aqara', 'Sonoff eWeLink'];
        return array_values(array_diff($list, self::connectable($user)));
    }

    /** Conecta um hub e importa seus dispositivos. */
    public static function connect(array $user, int $homeId, string $provider): int
    {
        if ($provider !== 'demo' && !isset(self::connectable($user)[$provider])) {
            throw new InvalidArgumentException('Este hub não está disponível para a sua conta.');
        }
        if (Database::one('SELECT id FROM hub_connections WHERE home_id = ? AND provider = ?', [$homeId, $provider])) {
            throw new InvalidArgumentException('Este hub já está conectado.');
        }
        $connector = self::get($provider);
        $devices = $connector->listDevices(['home_id' => $homeId, 'provider' => $provider]);

        Database::run(
            "INSERT INTO hub_connections (home_id, provider, status, created_at, updated_at)
             VALUES (?, ?, 'active', UTC_TIMESTAMP(), UTC_TIMESTAMP())",
            [$homeId, $provider]
        );
        $connectionId = Database::lastId();
        $connection = Database::one('SELECT * FROM hub_connections WHERE id = ?', [$connectionId]);
        self::store($connection, $devices);
        return $connectionId;
    }

    /** Atualiza a lista de dispositivos de uma conexão. */
    public static function sync(array $connection, ?Connector $connector = null): void
    {
        $connector ??= self::get($connection['provider']);
        self::store($connection, $connector->listDevices($connection));
    }

    /** Sincroniza as conexões reais da casa se os dados estiverem velhos. */
    public static function refreshIfStale(int $homeId): void
    {
        $stale = Database::all(
            "SELECT * FROM hub_connections
             WHERE home_id = ? AND provider <> 'demo' AND updated_at < (UTC_TIMESTAMP() - INTERVAL ? SECOND)",
            [$homeId, self::REFRESH_SECONDS]
        );
        foreach ($stale as $connection) {
            // Marca antes para evitar várias sincronizações simultâneas
            Database::run('UPDATE hub_connections SET updated_at = UTC_TIMESTAMP() WHERE id = ?', [$connection['id']]);
            try {
                self::sync($connection);
                Database::run("UPDATE hub_connections SET status = 'active' WHERE id = ?", [$connection['id']]);
            } catch (Throwable $e) {
                error_log('[SuperaHome] Falha ao sincronizar ' . $connection['provider'] . ': ' . $e->getMessage());
                Database::run("UPDATE hub_connections SET status = 'error' WHERE id = ?", [$connection['id']]);
            }
        }
    }

    private static function store(array $connection, array $devices): void
    {
        // Remove aparelhos que não vieram mais da nuvem (ex.: hub escondido, aparelho excluído)
        $ids = array_map(fn ($d) => (string) $d['id'], $devices);
        $existing = Database::all('SELECT id, provider_device_id FROM devices WHERE hub_connection_id = ?', [$connection['id']]);
        foreach ($existing as $row) {
            if (!in_array((string) $row['provider_device_id'], $ids, true)) {
                Database::run('DELETE FROM devices WHERE id = ?', [$row['id']]);
            }
        }
        foreach ($devices as $d) {
            Database::run(
                'INSERT INTO devices (home_id, hub_connection_id, provider_device_id, name, type, room, state, online, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE name = VALUES(name), type = VALUES(type), room = VALUES(room),
                     state = VALUES(state), online = VALUES(online), updated_at = UTC_TIMESTAMP()',
                [
                    $connection['home_id'], $connection['id'], $d['id'], $d['name'], $d['type'],
                    $d['room'], json_encode($d['state']), $d['online'] ? 1 : 0,
                ]
            );
        }
    }

    /** Envia um comando a um dispositivo e grava o novo estado. */
    public static function command(array $device, array $command): array
    {
        $connection = Database::one('SELECT * FROM hub_connections WHERE id = ?', [$device['hub_connection_id']]);
        $state = self::get($device['provider'])->sendCommand($connection, $device, $command);
        Database::run(
            'UPDATE devices SET state = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?',
            [json_encode($state), $device['id']]
        );
        return $state;
    }

    public static function disconnect(int $homeId, int $connectionId): void
    {
        Database::run('DELETE FROM devices WHERE hub_connection_id = ? AND home_id = ?', [$connectionId, $homeId]);
        Database::run('DELETE FROM hub_connections WHERE id = ? AND home_id = ?', [$connectionId, $homeId]);
    }
}
