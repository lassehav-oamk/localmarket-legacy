<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/diagnostics/diagnostics.php';
diagnostics_start('/health.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo '{"ok":true}';
