<?php

declare(strict_types=1);

$file = dirname(__DIR__, 2) . '/src/Integration/GitHubIntegration.php';
$source = file_get_contents($file);
$failures = [];
if ($source === false) {
    fwrite(STDERR, "FAIL: impossibile leggere GitHubIntegration.php\n");
    exit(1);
}

if (!str_contains($source, "'page' => \$page")) {
    $failures[] = 'listOrgRepositories non richiede le pagine successive';
}
if (!str_contains($source, 'count($pageRepositories) < $perPage')) {
    $failures[] = 'listOrgRepositories non interrompe la paginazione al termine dei risultati';
}
if (!str_contains($source, '$repositories = array_merge($repositories, $pageRepositories);')) {
    $failures[] = 'listOrgRepositories non concatena i risultati di tutte le pagine';
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: paginazione repository organizzazione GitHub verificata.\n");
