<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$htaccess = is_file($root . '/public/.htaccess')
    ? (file_get_contents($root . '/public/.htaccess') ?: '')
    : '';
$failures = [];

if ($htaccess === '') {
    $failures[] = 'public/.htaccess assente o vuoto';
}
if (!str_contains($htaccess, '(?!manifest\\.json$)')) {
    $failures[] = 'la regola JSON non consente esplicitamente il manifest pubblico';
}
if (!str_contains($htaccess, '.*\\.(bak|db|sqlite|yaml|yml|json)')) {
    $failures[] = 'la protezione dei JSON applicativi non è più presente';
}

if ($failures !== []) {
    fwrite(STDERR, 'FAIL: ' . implode('; ', $failures) . "\n");
    exit(1);
}
fwrite(STDOUT, "PASS: manifest PWA pubblico e JSON applicativi protetti\n");
