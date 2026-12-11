<?php
declare(strict_types=1);

/** Connect to the local database using the web server's operating-system identity. */
function localmarket_db(): PDO
{
    // libpq can take connection and session settings from the environment.
    // Refuse ambiguous configuration instead of silently accepting overrides.
    $environment = getenv();
    if (!is_array($environment)) {
        throw new RuntimeException('Unable to verify database environment');
    }
    foreach ($environment as $name => $value) {
        if (is_string($name) && str_starts_with(strtoupper($name), 'PG')) {
            throw new RuntimeException('Unexpected PostgreSQL environment configuration');
        }
    }

    return new PDO(
        'pgsql:host=/var/run/postgresql;port=5432;dbname=localmarket',
        'www-data',
        null,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_PERSISTENT => false,
        ]
    );
}
