<?php
declare(strict_types=1);

/**
 * Cache simples no banco (ex.: token de acesso da Tuya, válido por ~2 horas).
 * Os valores são guardados criptografados.
 */
final class Cache
{
    private static bool $ready = false;

    private static function ensureTable(): void
    {
        if (!self::$ready) {
            Database::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS app_cache (
                    k VARCHAR(100) NOT NULL PRIMARY KEY,
                    v TEXT NOT NULL,
                    expires_at DATETIME NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
            self::$ready = true;
        }
    }

    public static function get(string $key): ?string
    {
        self::ensureTable();
        $row = Database::one('SELECT v FROM app_cache WHERE k = ? AND expires_at > UTC_TIMESTAMP()', [$key]);
        if (!$row) {
            return null;
        }
        try {
            return Crypto::decrypt($row['v']);
        } catch (RuntimeException) {
            return null;
        }
    }

    public static function set(string $key, string $value, int $ttlSeconds): void
    {
        self::ensureTable();
        Database::run(
            'REPLACE INTO app_cache (k, v, expires_at) VALUES (?, ?, UTC_TIMESTAMP() + INTERVAL ? SECOND)',
            [$key, Crypto::encrypt($value), $ttlSeconds]
        );
    }

    public static function forget(string $key): void
    {
        self::ensureTable();
        Database::run('DELETE FROM app_cache WHERE k = ?', [$key]);
    }
}
