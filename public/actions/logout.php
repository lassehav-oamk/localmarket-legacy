<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth/accounts.php';
account_start('/actions/logout.php');
account_require_post('/profile.php');

if (auth_user_id() === null) {
    account_error(401, 'Et ole kirjautunut sisään.', '/login.php');
}
auth_sign_out();
header('Location: /login.php', true, 303);
