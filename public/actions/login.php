<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth/accounts.php';
account_start('/actions/login.php');
account_require_post('/login.php');

$email = account_email('/login.php');
$password = account_field('password', '/login.php');
$id = account_check_login($email, $password);
if ($id === null) {
    account_error(401, 'Sähköpostiosoite tai salasana on väärä.', '/login.php');
}
auth_sign_in($id);
header('Location: /profile.php', true, 303);
