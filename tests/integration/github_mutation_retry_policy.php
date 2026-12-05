<?php

declare(strict_types=1);

$file = dirname(__DIR__, 2) . '/src/Integration/GitHubIntegration.php';
$source = file_get_contents($file);
$failures = [];
if ($source === false) {
    fwrite(STDERR, "FAIL: impossibile leggere GitHubIntegration.php\n");
    exit(1);
}

if (!str_contains($source, "\$maxAttempts = strtoupper((string)\$method) === 'GET' ? 3 : 1;")) {
    $failures[] = 'le mutazioni GitHub non sono limitate a una sola richiesta';
}
if (preg_match('/\$maxAttempts\s*=\s*3\s*;/', $source)) {
    $failures[] = 'apiRequest mantiene un retry indiscriminato anche per le mutazioni';
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: retry GitHub limitato alle letture sicure verificato.\n");
