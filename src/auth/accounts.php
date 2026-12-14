<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/views.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../diagnostics/diagnostics.php';

function account_start(string $route): void
{
    set_exception_handler(static function (Throwable $error): void {
        error_log('Account request failed');
        http_response_code(500);
        account_header('Palvelu ei ole käytettävissä');
        echo '<p>Yritä hetken kuluttua uudelleen.</p><a href="/login.php">Kirjaudu sisään</a>';
        account_footer();
    });

    diagnostics_start($route);
    auth_start_session();
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
}

function account_require_post(string $retry): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        account_error(405, 'Käytä lomaketta.', $retry);
    }
    if (!auth_csrf_valid($_SESSION, $_POST['csrf_token'] ?? null)) {
        account_error(403, 'Lomake on vanhentunut. Avaa se uudelleen.', $retry);
    }
}

function account_field(string $key, string $retry): string
{
    $value = $_POST[$key] ?? null;
    if (!is_string($value) || $value === '' || str_contains($value, "\0")
        || !mb_check_encoding($value, 'UTF-8')) {
        account_error(400, 'Täytä kaikki kentät oikein.', $retry);
    }
    return $value;
}

function account_email(string $retry): string
{
    $email = strtolower(trim(account_field('email', $retry)));
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        account_error(400, 'Tarkista sähköpostiosoite.', $retry);
    }
    return $email;
}

function account_check_login(string $email, string $password): ?int
{
    $key = hash('sha256', $_SERVER['REMOTE_ADDR'] . '|' . $email);
    // Keep a bounded set of files. Hold the lock through verification so
    // simultaneous attempts for the same account cannot skip the limit.
    $file = fopen(session_save_path() . '/attempts-' . $key[0], 'c+');
    if (!$file || !flock($file, LOCK_EX)) {
        throw new RuntimeException('Login limit unavailable');
    }
    try {
        $contents = stream_get_contents($file);
        $attempts = $contents === '' ? [] : json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        $cutoff = time() - 300;
        foreach ($attempts as $id => $times) {
            $attempts[$id] = array_values(array_filter($times, fn($time) => $time > $cutoff));
            if (!$attempts[$id]) {
                unset($attempts[$id]);
            }
        }
        if (count($attempts[$key] ?? []) >= 5) {
            account_error(429, 'Liian monta yritystä. Yritä uudelleen viiden minuutin kuluttua.', '/login.php');
        }

        $user = diagnostics_query(localmarket_db(),
            'SELECT id, password_hash FROM users WHERE email = ?', [$email])->fetch();
        // Spend the same verification effort on unknown and disabled accounts.
        $dummy = '$argon2id$v=19$m=19456,t=2,p=1$ZzcuQnh1Zjd3T0VtUldtTw$ehVboyDcTpWDtAM26IKHDGwehj/0EfqbTa9sGhAiNbQ';
        $enabled = $user && password_get_info($user['password_hash'])['algoName'] === 'argon2id';
        $valid = auth_verify_password($password, $enabled ? $user['password_hash'] : $dummy);
        if ($enabled && $valid) {
            unset($attempts[$key]);
        } else {
            $attempts[$key][] = time();
        }

        $json = json_encode($attempts, JSON_THROW_ON_ERROR);
        if (!rewind($file) || !ftruncate($file, 0) || fwrite($file, $json) !== strlen($json) || !fflush($file)) {
            throw new RuntimeException('Login limit update failed');
        }
        return $enabled && $valid ? (int) $user['id'] : null;
    } finally {
        fclose($file);
    }
}
