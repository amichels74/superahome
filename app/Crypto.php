<?php
declare(strict_types=1);

/**
 * Criptografia dos tokens de acesso aos hubs (guardados no banco).
 * A chave é derivada da frase secreta APP_KEY definida nos Secrets do GitHub.
 */
final class Crypto
{
    private static function key(): string
    {
        $secret = (string) config('app_key', '');
        if (strlen($secret) < 32) {
            throw new RuntimeException('APP_KEY ausente ou curta demais (mínimo 32 caracteres).');
        }
        return sodium_crypto_generichash($secret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    public static function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()));
    }

    public static function decrypt(string $encoded): string
    {
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new RuntimeException('Dado criptografado inválido.');
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, self::key());
        if ($plain === false) {
            throw new RuntimeException('Falha ao descriptografar.');
        }
        return $plain;
    }
}
