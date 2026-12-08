<?php
declare(strict_types=1);

final class Homes
{
    public static function create(int $ownerId, string $name): int
    {
        Database::run('INSERT INTO homes (name, created_at) VALUES (?, UTC_TIMESTAMP())', [$name]);
        $homeId = Database::lastId();
        Database::run(
            "INSERT INTO home_members (home_id, user_id, role) VALUES (?, ?, 'owner')",
            [$homeId, $ownerId]
        );
        return $homeId;
    }

    /** Casa atual do usuário (a primeira, por enquanto). */
    public static function current(int $userId): ?array
    {
        return Database::one(
            'SELECT h.id, h.name, m.role FROM homes h
             JOIN home_members m ON m.home_id = h.id
             WHERE m.user_id = ? ORDER BY h.id LIMIT 1',
            [$userId]
        );
    }

    /** @return list<array<string,mixed>> */
    public static function devices(int $homeId): array
    {
        $rows = Database::all(
            'SELECT d.id, d.name, d.type, d.room, d.state, d.online, c.provider
             FROM devices d JOIN hub_connections c ON c.id = d.hub_connection_id
             WHERE d.home_id = ? ORDER BY d.room, d.name',
            [$homeId]
        );
        foreach ($rows as &$row) {
            $row['state'] = json_decode((string) $row['state'], true) ?: [];
            $row['online'] = (bool) $row['online'];
        }
        return $rows;
    }

    /** @return list<array<string,mixed>> */
    public static function connections(int $homeId): array
    {
        return Database::all(
            'SELECT id, provider, status, created_at FROM hub_connections WHERE home_id = ? ORDER BY id',
            [$homeId]
        );
    }

    /** Dispositivo, garantindo que pertence a uma casa do usuário. */
    public static function deviceForUser(int $deviceId, int $userId): ?array
    {
        $row = Database::one(
            'SELECT d.*, c.provider FROM devices d
             JOIN hub_connections c ON c.id = d.hub_connection_id
             JOIN home_members m ON m.home_id = d.home_id
             WHERE d.id = ? AND m.user_id = ?',
            [$deviceId, $userId]
        );
        if ($row) {
            $row['state'] = json_decode((string) $row['state'], true) ?: [];
        }
        return $row;
    }
}
