<?php
declare(strict_types=1);

namespace App;

final class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $id = $_SESSION['user_id'] ?? null;
            if ($id) {
                self::$user = Database::one('SELECT id, name, email, phone, role, address, created_at FROM users WHERE id = ?', [$id]);
                if (!self::$user) {
                    unset($_SESSION['user_id']);
                }
            }
        }
        return self::$user;
    }

    public static function id(): ?int
    {
        return isset(self::user()['id']) ? (int) self::user()['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        return (self::user()['role'] ?? null) === 'admin';
    }

    public static function attempt(string $email, string $password): bool
    {
        $row = Database::one('SELECT * FROM users WHERE email = ?', [strtolower($email)]);
        if (!$row || !password_verify($password, $row['password_hash'])) {
            return false;
        }
        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
            Database::exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $row['id']]);
        }
        self::login((int) $row['id']);
        return true;
    }

    public static function login(int $userId): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        self::$loaded = false;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
        self::$user = null;
    }

    public static function requireLogin(): array
    {
        $user = self::user();
        if (!$user) {
            $_SESSION['intended'] = $_SERVER['REQUEST_URI'] ?? '';
            flash('info', 'Silakan masuk terlebih dahulu.');
            redirect('login.php');
        }
        return $user;
    }

    public static function requireAdmin(): array
    {
        $user = self::requireLogin();
        if ($user['role'] !== 'admin') {
            http_response_code(403);
            exit('Akses ditolak.');
        }
        return $user;
    }
}
