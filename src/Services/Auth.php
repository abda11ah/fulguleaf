<?php

declare(strict_types=1);

namespace Pluxleaf\Services;
use Pluxleaf\Exceptions\ValidationException;
use Pluxleaf\Core\Config;
use Pluxleaf\Core\Database;

class Auth
{
    public function __construct(private readonly Database $db, private readonly Config $config)
    {
    }

    public function sessionStart(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        // Strict mode refuses client-supplied session IDs not issued by the
        // server (DbSessionHandler::validateId() applies the same check).
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.use_only_cookies', '1');
        session_name($this->config->siteId() . '_session');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'secure' => false,
            'samesite' => 'Strict',
        ]);
        $handler = new DbSessionHandler($this->db, $this->config->sessionAbsoluteSeconds());
        session_set_save_handler($handler, true);
        @session_start();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            error_log($this->config->siteName() . ': session_start failed.');
        }
    }

    public function check(): bool
    {
        if (empty($_SESSION['admin_id'])) {
            return false;
        }
        $now = time();
        $idle = (int) ($_SESSION['last_activity'] ?? 0);
        $loginAt = (int) ($_SESSION['login_at'] ?? 0);
        if ($now - $idle > $this->config->sessionIdleSeconds()
            || $now - $loginAt > $this->config->sessionAbsoluteSeconds()) {
            $this->logout();
            $_SESSION['expired'] = true;
            return false;
        }
        $_SESSION['last_activity'] = $now;
        return true;
    }

    public function userId(): ?int
    {
        return isset($_SESSION['admin_id']) ? (int) $_SESSION['admin_id'] : null;
    }

    /** @return array<string, mixed>|null */
    public function user(): ?array
    {
        $id = $this->userId();
        if ($id === null) {
            return null;
        }
        return $this->db->fetchOne('SELECT id, username FROM ' . $this->db->table('users') . ' WHERE id = ?', [$id]);
    }

    /** @return array{maxAttempts: int, windowSeconds: int, lockSeconds: int} */
    private function loginThrottle(): array
    {
        $settings = new Settings($this->db);
        $clamp = static function (string $key, int $default, int $min, int $max) use ($settings): int {
            $raw = trim($settings->get($key, (string) $default));
            if ($raw === '' || !ctype_digit($raw)) {
                return $default;
            }
            return max($min, min($max, (int) $raw));
        };
        return [
            'maxAttempts' => $clamp('login_max_attempts', 5, 1, 1000),
            'windowSeconds' => $clamp('login_window_seconds', 180, 1, 86400),
            'lockSeconds' => $clamp('login_lock_seconds', 20, 1, 604800),
        ];
    }

    /** Seconds remaining on the current login lock (lock duration if not locked). */
    public function lockRemainingSeconds(string $username, string $ip): int
    {
        $throttle = $this->loginThrottle();
        $now = time();
        $row = $this->db->fetchOne(
            'SELECT COUNT(*) AS c, MAX(attempted_at) AS latest FROM ' . $this->db->table('login_attempts') . ' '
            . 'WHERE (username = ? OR ip = ?) AND attempted_at >= ?',
            [$username, $ip, $now - $throttle['windowSeconds']]
        );
        $count = (int) ($row['c'] ?? 0);
        $latest = (int) ($row['latest'] ?? 0);
        if ($count >= $throttle['maxAttempts'] && $latest > 0) {
            return max(0, $throttle['lockSeconds'] - ($now - $latest));
        }
        return $throttle['lockSeconds'];
    }

    /** @return 'ok'|'invalid'|'locked' */
    public function attempt(string $username, string $password, string $ip): string
    {
        $now = time();
        $throttle = $this->loginThrottle();
        $windowStart = $now - $throttle['windowSeconds'];
        $retentionCutoff = $now - max($throttle['windowSeconds'], $throttle['lockSeconds']);
        // Bounded retention: prune login attempt rows older than the lockout window.
        $this->db->execute('DELETE FROM ' . $this->db->table('login_attempts') . ' WHERE attempted_at < ?', [$retentionCutoff]);
        $row = $this->db->fetchOne(
            'SELECT COUNT(*) AS c, MAX(attempted_at) AS latest FROM ' . $this->db->table('login_attempts') . ' '
            . 'WHERE (username = ? OR ip = ?) AND attempted_at >= ?',
            [$username, $ip, $windowStart]
        );
        $count = (int) ($row['c'] ?? 0);
        $latest = (int) ($row['latest'] ?? 0);
        if ($count >= $throttle['maxAttempts']) {
            if (($now - $latest) < $throttle['lockSeconds']) {
                return 'locked';
            }
            // Lock expired: the next try starts a fresh period with the
            // attempt window reset to zero.
            $this->db->execute('DELETE FROM ' . $this->db->table('login_attempts') . ' WHERE username = ? OR ip = ?', [$username, $ip]);
        }
        $user = $this->db->fetchOne('SELECT * FROM ' . $this->db->table('users') . ' WHERE username = ?', [$username]);
        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            $this->db->execute(
                'INSERT INTO ' . $this->db->table('login_attempts') . ' (username, ip, attempted_at) VALUES (?, ?, ?)',
                [$username, $ip, $now]
            );
            return 'invalid';
        }
        $this->db->execute('DELETE FROM ' . $this->db->table('login_attempts') . ' WHERE username = ? OR ip = ?', [$username, $ip]);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        // Rotate the CSRF token on login so a pre-login token cannot be reused.
        unset($_SESSION['_csrf']);
        $_SESSION['admin_id'] = (int) $user['id'];
        $_SESSION['login_at'] = $now;
        $_SESSION['last_activity'] = $now;
        unset($_SESSION['expired']);
        return 'ok';
    }

    public function logout(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $p = session_get_cookie_params();
                setcookie(session_name(), '', [
                    'expires' => time() - 42000,
                    'path' => $p['path'] ?: '/',
                    'httponly' => true,
                    'secure' => false,
                    'samesite' => 'Strict',
                ]);
            }
            session_destroy();
        }
    }

    public function changePassword(int $userId, string $current, string $new, string $confirm): void
    {
        $user = $this->db->fetchOne('SELECT * FROM ' . $this->db->table('users') . ' WHERE id = ?', [$userId]);
        if ($user === null || !password_verify($current, (string) $user['password_hash'])) {
            throw new ValidationException('Current password is incorrect.', 'current_password_incorrect');
        }
        if (strlen($new) < 6) {
            throw new ValidationException('New password must be at least 6 characters.', 'new_password_too_short');
        }
        if (!hash_equals($new, $confirm)) {
            throw new ValidationException('New password and confirmation do not match.', 'new_password_mismatch');
        }
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $this->db->execute('UPDATE ' . $this->db->table('users') . ' SET password_hash = ? WHERE id = ?', [$hash, $userId]);
    }
}
