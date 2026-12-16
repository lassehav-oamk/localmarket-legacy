<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/auth/accounts.php';
account_start('/profile.php');

$id = auth_user_id();
$token = auth_csrf_token($_SESSION);
session_write_close();
$user = $id === null ? null : diagnostics_query(localmarket_db(),
    'SELECT display_name, email FROM users WHERE id = ?', [$id])->fetch();

if (!$user) {
    http_response_code(401);
    account_header('Kirjaudu sisään');
    echo '<p>Kirjaudu sisään nähdäksesi omat tietosi.</p><a href="/login.php">Kirjaudu sisään</a>';
    account_footer();
    exit;
}

account_header('Oma profiili');
?>
<dl>
    <dt>Näyttönimi</dt>
    <dd><?= account_escape($user['display_name']) ?></dd>
    <dt>Sähköposti</dt>
    <dd><?= account_escape($user['email']) ?></dd>
</dl>
<nav class="profile-links" aria-label="Omat sivut">
    <a href="/my-listings.php">Omat ilmoitukset</a>
    <a href="/favorites.php">Suosikit</a>
    <a href="/recommendations.php">Suositukset</a>
</nav>
<form method="post" action="/actions/logout.php">
    <input type="hidden" name="csrf_token" value="<?= $token ?>">
    <button type="submit">Kirjaudu ulos</button>
</form>
<?php account_footer(); ?>
