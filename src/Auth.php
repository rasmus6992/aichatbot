<?php

declare(strict_types=1);

namespace App;

use PDO;

final class Auth
{
    public static function attempt(string $username, string $password): bool
    {
        Security::startSession();

        $username = mb_substr(trim($username), 0, 100);
        if ($username === '' || $password === '') {
            return false;
        }

        $pdo = Database::connection();
        $statement = $pdo->prepare(
            'SELECT id, username, password_hash FROM admin_users WHERE username = :username AND is_active = 1 LIMIT 1'
        );
        $statement->execute(['username' => $username]);
        $admin = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$admin || !password_verify($password, (string) $admin['password_hash'])) {
            usleep(250000);
            return false;
        }

        if (password_needs_rehash((string) $admin['password_hash'], PASSWORD_DEFAULT)) {
            $rehash = $pdo->prepare('UPDATE admin_users SET password_hash = :hash WHERE id = :id');
            $rehash->execute([
                'hash' => password_hash($password, PASSWORD_DEFAULT),
                'id' => (int) $admin['id'],
            ]);
        }

        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $admin['id'];
        $_SESSION['admin_username'] = (string) $admin['username'];
        $_SESSION['authenticated_at'] = time();

        $update = $pdo->prepare('UPDATE admin_users SET last_login_at = UTC_TIMESTAMP() WHERE id = :id');
        $update->execute(['id' => (int) $admin['id']]);

        return true;
    }

    public static function check(): bool
    {
        Security::startSession();
        return isset($_SESSION['admin_id']) && is_int($_SESSION['admin_id']);
    }

    public static function requireAuth(): void
    {
        if (!self::check()) {
            Http::redirect('login.php');
        }
    }

    public static function username(): string
    {
        Security::startSession();
        return (string) ($_SESSION['admin_username'] ?? 'Admin');
    }

    public static function logout(): void
    {
        Security::startSession();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }

        session_destroy();
    }
}
