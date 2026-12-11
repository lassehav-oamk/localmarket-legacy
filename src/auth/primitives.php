<?php
declare(strict_types=1);

/** Hash a validated registration password. */
function auth_hash_password(string $password): string
{
    if (!function_exists('mb_check_encoding') || !function_exists('mb_strlen')) {
        throw new RuntimeException('The mbstring extension is required');
    }
    if (!mb_check_encoding($password, 'UTF-8')) {
        throw new InvalidArgumentException('Invalid password encoding');
    }
    $length = mb_strlen($password, 'UTF-8');
    if ($length < 12 || $length > 128) {
        throw new InvalidArgumentException('Invalid password length');
    }
    if (!defined('PASSWORD_ARGON2ID') || !in_array('argon2id', password_algos(), true)) {
        throw new RuntimeException('Argon2id is required');
    }
    $hash = password_hash($password, PASSWORD_ARGON2ID, [
        'memory_cost' => 19456,
        'time_cost' => 2,
        'threads' => 1,
    ]);
    if (!is_string($hash)) {
        throw new RuntimeException('Password hashing failed');
    }
    return $hash;
}

/** Verify credentials against a stored password hash. */
function auth_verify_password(string $password, string $hash): bool
{
    try {
        return password_verify($password, $hash);
    } catch (ValueError $exception) {
        return false;
    }
}

/** Return the existing session token or create one using secure randomness. */
function auth_csrf_token(array &$session): string
{
    $token = $session['csrf_token'] ?? null;
    if (!is_string($token) || preg_match('/\A[0-9a-f]{64}\z/', $token) !== 1) {
        $token = bin2hex(random_bytes(32));
        $session['csrf_token'] = $token;
    }
    return $token;
}

/** Check a submitted token against the server-side session token. */
function auth_csrf_valid(array $session, mixed $token): bool
{
    $stored = $session['csrf_token'] ?? null;
    if (!is_string($stored) || !is_string($token)
        || preg_match('/\A[0-9a-f]{64}\z/', $stored) !== 1
        || preg_match('/\A[0-9a-f]{64}\z/', $token) !== 1) {
        return false;
    }
    return hash_equals($stored, $token);
}
