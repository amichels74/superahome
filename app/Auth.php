<?php
declare(strict_types=1);

final class Auth
{
    private const MAX_ATTEMPTS = 5;
    private const WINDOW_MINUTES = 15;

    /** @return array<string,mixed>|null */
    public static function user(): ?array
    {
        static $user = false;
        if ($user === false) {
            $id = $_SESSION['user_id'] ?? null;
            $user = $id ? Database::one('SELECT id, name, email FROM users WHERE id = ?', [$id]) : null;
        }
        return $user;
    }

    /** A conta administradora é a primeira criada no sistema. */
    public static function isAdmin(array $user): bool
    {
        $first = Database::one('SELECT MIN(id) AS id FROM users');
        return (int) $user['id'] === (int) ($first['id'] ?? 0);
    }

    public static function require(): array
    {
        $user = self::user();
        if (!$user) {
            redirect('entrar');
        }
        return $user;
    }

    /** @return string|null mensagem de erro, ou null se deu certo */
    public static function register(string $name, string $email, string $password): ?string
    {
        $name = trim($name);
        $email = mb_strtolower(trim($email));

        if ($name === '' || mb_strlen($name) > 100) {
            return 'Informe seu nome.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'E-mail inválido.';
        }
        if (strlen($password) < 8) {
            return 'A senha precisa ter pelo menos 8 caracteres.';
        }
        if (Database::one('SELECT id FROM users WHERE email = ?', [$email])) {
            return 'Já existe uma conta com este e-mail.';
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::run(
                'INSERT INTO users (name, email, password_hash, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())',
                [$name, $email, password_hash($password, PASSWORD_DEFAULT)]
            );
            $userId = Database::lastId();
            Homes::create($userId, 'Minha casa');
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        self::loginById($userId);
        return null;
    }

    /** @return string|null mensagem de erro, ou null se deu certo */
    public static function attempt(string $email, string $password): ?string
    {
        $email = mb_strtolower(trim($email));
        $ip = client_ip();

        $recent = Database::one(
            'SELECT COUNT(*) AS n FROM login_attempts
             WHERE (email = ? OR ip = ?) AND attempted_at > (UTC_TIMESTAMP() - INTERVAL ? MINUTE)',
            [$email, $ip, self::WINDOW_MINUTES]
        );
        if ((int) ($recent['n'] ?? 0) >= self::MAX_ATTEMPTS) {
            return 'Muitas tentativas. Aguarde alguns minutos e tente de novo.';
        }

        $user = Database::one('SELECT id, password_hash FROM users WHERE email = ?', [$email]);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            Database::run(
                'INSERT INTO login_attempts (email, ip, attempted_at) VALUES (?, ?, UTC_TIMESTAMP())',
                [$email, $ip]
            );
            return 'E-mail ou senha incorretos.';
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            Database::run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        Database::run('DELETE FROM login_attempts WHERE email = ?', [$email]);
        Database::run('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = ?', [$user['id']]);

        self::loginById((int) $user['id']);
        return null;
    }

    private static function loginById(int $id): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $id;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }
}
