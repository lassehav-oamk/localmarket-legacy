<?php
declare(strict_types=1);

/** Call once at the start of a page with its fixed route. */
function diagnostics_start(string $endpoint): void
{
    if (getenv('LOCALMARKET_DIAGNOSTICS', true) !== '1') {
        return;
    }

    global $diagnostics;
    $diagnostics = [
        'correlation_id' => bin2hex(random_bytes(16)),
        'endpoint' => $endpoint,
        'query_count' => 0,
        'db_elapsed_ms' => 0.0,
        'rows' => 0,
        'response_bytes' => 0,
    ];

    // Count body bytes in chunks, without retaining a copy of the response.
    ob_start(static function (string $body, int $phase) use (&$diagnostics): string {
        if (!($phase & PHP_OUTPUT_HANDLER_CLEAN) && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') {
            $diagnostics['response_bytes'] += strlen($body);
        }
        if ($phase & PHP_OUTPUT_HANDLER_FINAL) {
            file_put_contents('/var/log/localmarket/diagnostics.jsonl',
                diagnostics_format_event($diagnostics), FILE_APPEND | LOCK_EX);
        }
        return $body;
    }, 8192);
}

/** Record aggregate database work only, never the SQL or its parameters. */
function diagnostics_query(PDO $db, string $sql, array $params = []): PDOStatement
{
    global $diagnostics;
    $start = hrtime(true);
    $statement = $db->prepare($sql);
    $statement->execute($params);
    if (isset($diagnostics)) {
        $diagnostics['query_count']++;
        $diagnostics['db_elapsed_ms'] += (hrtime(true) - $start) / 1e6;
        $diagnostics['rows'] += $statement->rowCount();
    }
    return $statement;
}

/** Format a restricted diagnostic event as a single JSON line. */
function diagnostics_format_event(array $fields): string
{
    $counts = ['query_count', 'rows', 'candidate_count', 'response_bytes'];
    $timings = ['db_elapsed_ms', 'compute_elapsed_ms', 'image_elapsed_ms'];
    $endpoints = [
        '/health.php', '/index.php', '/listing.php', '/login.php', '/register.php',
        '/profile.php', '/my-listings.php', '/edit-listing.php', '/favorites.php', '/recommendations.php',
        '/ajax/search.php', '/ajax/recommendations.php', '/ajax/favorites.php',
        '/actions/login.php', '/actions/register.php', '/actions/logout.php',
        '/actions/save-listing.php', '/actions/change-status.php', '/actions/favorite.php',
        '/actions/upload-image.php', '/image.php',
    ];
    $event = [];

    foreach ($fields as $key => $value) {
        if ($key === 'correlation_id') {
            if (!is_string($value) || preg_match('/\A[0-9a-f]{32}\z/D', $value) !== 1) {
                throw new InvalidArgumentException('Invalid correlation ID');
            }
        } elseif ($key === 'endpoint') {
            if (!is_string($value) || !in_array($value, $endpoints, true)) {
                throw new InvalidArgumentException('Invalid endpoint');
            }
        } elseif (in_array($key, $counts, true)) {
            if (!is_int($value) || $value < 0) {
                throw new InvalidArgumentException('Invalid count');
            }
        } elseif (in_array($key, $timings, true)) {
            if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value) || $value < 0) {
                throw new InvalidArgumentException('Invalid timing');
            }
        } else {
            continue;
        }
        $event[$key] = $value;
    }

    try {
        return json_encode((object) $event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    } catch (JsonException $exception) {
        throw new InvalidArgumentException('Invalid diagnostic event encoding', 0, $exception);
    }
}
