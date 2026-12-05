<?php

declare(strict_types=1);

$file = dirname(__DIR__, 2) . '/public/github_assignments.php';
$source = file_get_contents($file);
$failures = [];
if ($source === false) {
    fwrite(STDERR, "FAIL: impossibile leggere github_assignments.php\n");
    exit(1);
}

if (!str_contains($source, "if (!\$managementAuthenticated || \$org === '' || \$prefix === '')")) {
    $failures[] = 'la cancellazione non è fail-closed quando GitHub non è verificabile';
}
if (!str_contains($source, 'Impossibile eliminare le repository GitHub dell’assignment.')) {
    $failures[] = 'manca l’errore che impedisce la cancellazione locale dopo un errore remoto';
}
if (str_contains($source, 'la cancellazione delle righe procede comunque')) {
    $failures[] = 'la cancellazione locale procede ancora dopo un errore di cleanup remoto';
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: cleanup assignment GitHub fail-closed verificato.\n");
