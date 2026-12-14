<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth/accounts.php';
account_start('/actions/register.php');
account_require_post('/register.php');

$name = trim(account_field('display_name', '/register.php'));
if ($name === '' || mb_strlen($name, 'UTF-8') > 80) {
    account_error(400, 'Näyttönimessä on oltava 1–80 merkkiä.', '/register.php');
}
$email = account_email('/register.php');
try {
    $hash = auth_hash_password(account_field('password', '/register.php'));
} catch (InvalidArgumentException $error) {
    account_error(400, 'Salasanassa on oltava 12–128 merkkiä.', '/register.php');
}

$insert = diagnostics_query(localmarket_db(),
    'INSERT INTO users (display_name, email, password_hash, created_at)
     VALUES (?, ?, ?, CURRENT_TIMESTAMP) ON CONFLICT (email) DO NOTHING',
    [$name, $email, $hash]);
if ($insert->rowCount() === 0) {
    account_error(409, 'Sähköpostiosoite on jo käytössä.', '/register.php');
}
header('Location: /login.php', true, 303);
