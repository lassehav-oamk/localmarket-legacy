<?php
declare(strict_types=1);

require_once __DIR__ . '/primitives.php';

function auth_cookie_options(): array
{
    return [
        'path' => '/',
        'secure' => ($_SERVER['HTTPS'] ?? '') === 'on',
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function auth_start_session(): void
{
    session_set_cookie_params(auth_cookie_options());
    if (!session_start([
        'use_strict_mode' => 1,
        'use_only_cookies' => 1,
        'use_trans_sid' => 0,
        'gc_maxlifetime' => 1800,
        'gc_probability' => 1,
        'gc_divisor' => 100,
    ])) {
        throw new RuntimeException('Session unavailable');
    }

    $now = time();
    if (isset($_SESSION['user_id'])) {
        if ($now - ($_SESSION['last_activity'] ?? 0) >= 1800) {
            $_SESSION = [];
        } else {
            $_SESSION['last_activity'] = $now;
        }
    }
}

function auth_user_id(): ?int
{
    return $_SESSION['user_id'] ?? null;
}

function auth_sign_in(int $id): void
{
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Session renewal failed');
    }
    $_SESSION = ['user_id' => $id, 'last_activity' => time()];
    auth_csrf_token($_SESSION);
}

function auth_sign_out(): void
{
    $_SESSION = [];
    if (!session_destroy()) {
        throw new RuntimeException('Session removal failed');
    }
    setcookie(session_name(), '', ['expires' => time() - 3600] + auth_cookie_options());
}
