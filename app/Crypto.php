<?php
declare(strict_types=1);

/**
 * Criptografia dos tokens de acesso aos hubs (guardados no banco).
 * AES-256-GCM via OpenSSL (a extensão sodium não está disponível na Locaweb).
 * A chave é derivada da frase secreta APP_KEY definida nos Secrets do GitHub.
 */
final class Crypto
{
    private const CIPHER = 'aes-256-gcm';
    private const IV_BYTES = 12;
    private const TAG_BYTES = 16;

    private static function key(): string
    {
        $secret = (string) config('app_key', '');
        if (strlen($secret) < 32) {
            throw new RuntimeException('APP_KEY ausente ou curta demais (mínimo 32 caracteres).');
        }
        return hash('sha256', 'superahome|' . $secret, true);
    }

    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(self::IV_BYTES);
        $tag = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag, '', self::TAG_BYTES);
        if ($cipher === false) {
            throw new RuntimeException('Falha ao criptografar.');
        }
        return base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(string $encoded): string
    {
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) <= self::IV_BYTES + self::TAG_BYTES) {
            throw new RuntimeException('Dado criptografado inválido.');
        }
        $iv = substr($raw, 0, self::IV_BYTES);
        $tag = substr($raw, self::IV_BYTES, self::TAG_BYTES);
        $plain = openssl_decrypt(substr($raw, self::IV_BYTES + self::TAG_BYTES), self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($plain === false) {
            throw new RuntimeException('Falha ao descriptografar.');
        }
        return $plain;
    }
}
