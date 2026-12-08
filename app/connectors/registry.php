<?php
declare(strict_types=1);

final class Connectors
{
    /** @return array<string,Connector> conectores disponíveis */
    public static function all(): array
    {
        static $list = null;
        if ($list === null) {
            $list = [];
            foreach ([new DemoConnector()] as $c) {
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

    /** Marcas planejadas, exibidas como "em breve" na tela. */
    public static function upcoming(): array
    {
        return ['Tuya / Smart Life', 'Samsung SmartThings', 'Aqara', 'Sonoff eWeLink'];
    }

    /** Conecta um hub e importa seus dispositivos. */
    public static function connect(int $homeId, string $provider): int
    {
        $connector = self::get($provider);
        Database::run(
            "INSERT INTO hub_connections (home_id, provider, status, created_at, updated_at)
             VALUES (?, ?, 'active', UTC_TIMESTAMP(), UTC_TIMESTAMP())",
            [$homeId, $provider]
        );
        $connectionId = Database::lastId();
        $connection = Database::one('SELECT * FROM hub_connections WHERE id = ?', [$connectionId]);
        self::sync($connection, $connector);
        return $connectionId;
    }

    /** Atualiza a lista de dispositivos de uma conexão. */
    public static function sync(array $connection, ?Connector $connector = null): void
    {
        $connector ??= self::get($connection['provider']);
        foreach ($connector->listDevices($connection) as $d) {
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
