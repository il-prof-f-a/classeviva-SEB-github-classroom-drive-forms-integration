<?php

declare(strict_types=1);

$file = dirname(__DIR__, 2) . '/public/user_integrations.php';
$source = file_get_contents($file);
$failures = [];
if ($source === false) {
    fwrite(STDERR, "FAIL: impossibile leggere user_integrations.php\n");
    exit(1);
}

if (!str_contains($source, 'Scopes richiesti: read:user, read:org, repo, project')) {
    $failures[] = 'la guida OAuth GitHub non dichiara lo scope project richiesto da ProjectV2';
}
if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: guida scope OAuth GitHub per ProjectV2 verificata.\n");
