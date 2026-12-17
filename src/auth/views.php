<?php
declare(strict_types=1);

function account_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function account_header(string $title): void
{
    ?>
<!doctype html>
<html lang="fi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= account_escape($title) ?> | LocalMarket</title>
    <link rel="stylesheet" href="/assets/accounts.css">
    <link rel="icon" href="data:,">
</head>
<body>
<header>
    <svg aria-hidden="true" width="38" height="38" viewBox="0 0 40 40" fill="none">
        <path d="M6 17v18h28V17M23 35V23h6v12M11 23h7v6h-7z" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round"/>
        <path d="M6 5h28l4 10a6 6 0 0 1-12 0 6 6 0 0 1-12 0 6 6 0 0 1-12 0z" fill="#ffb05b" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round"/>
    </svg>
    LocalMarket
</header>
<main>
    <a class="back" href="/index.php">← Kaikki ilmoitukset</a>
    <h1><?= account_escape($title) ?></h1>
    <?php
}

function account_footer(): void
{
    ?>
</main>
</body>
</html>
    <?php
}

function account_error(int $status, string $message, string $retry): never
{
    http_response_code($status);
    account_header('Tarkista tiedot');
    ?>
    <p role="alert"><?= account_escape($message) ?></p>
    <a href="<?= account_escape($retry) ?>">Palaa lomakkeelle</a>
    <?php
    account_footer();
    exit;
}

function account_form(bool $register): void
{
    $token = auth_csrf_token($_SESSION);
    session_write_close();
    $title = $register ? 'Luo tili' : 'Kirjaudu sisään';
    account_header($title);
    ?>
    <form method="post" action="/actions/<?= $register ? 'register' : 'login' ?>.php">
        <input type="hidden" name="csrf_token" value="<?= $token ?>">
        <?php if ($register): ?>
            <label for="display_name">Näyttönimi</label>
            <input id="display_name" name="display_name" autocomplete="nickname" required>
        <?php endif ?>
        <label for="email">Sähköposti</label>
        <input type="email" id="email" name="email" autocomplete="username" maxlength="254" required>
        <label for="password">Salasana</label>
        <input type="password" id="password" name="password" required
            autocomplete="<?= $register ? 'new-password' : 'current-password' ?>"
            <?= $register ? 'aria-describedby="password-hint"' : '' ?>>
        <?php if ($register): ?>
            <small id="password-hint">Käytä 12–128 merkkiä.</small>
        <?php endif ?>
        <button type="submit"><?= $title ?></button>
    </form>
    <?php if ($register): ?>
        <p class="switch">Onko sinulla jo tili? <a href="/login.php">Kirjaudu sisään</a></p>
    <?php elseif (getenv('LOCALMARKET_REGISTRATION') !== 'closed'): ?>
        <p class="switch">Uusi käyttäjä? <a href="/register.php">Luo tili</a></p>
    <?php endif ?>
    <?php
    account_footer();
}
