<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$acceptSource = file_get_contents($root . '/public/accept_assignment.php') ?: '';
$createSource = file_get_contents($root . '/public/github_assignment_create.php') ?: '';
$udaTestsSource = file_get_contents($root . '/public/uda_tests.php') ?: '';
$failures = [];

foreach ([
    'GitHubAssignmentAccessService::resolveRole' => 'il punto di ingresso non risolve il ruolo GitHub',
    'GitHubAssignmentAccessService::teacherRepositoriesUrl' => 'il punto di ingresso non costruisce il link docente sicuro',
    'if ($error === null) {' => 'il flusso studente non è protetto dalla diramazione del ruolo docente',
] as $needle => $message) {
    if (!str_contains($acceptSource, $needle)) {
        $failures[] = $message;
    }
}

$rolePosition = strpos($acceptSource, 'GitHubAssignmentAccessService::resolveRole');
$emailPosition = strpos($acceptSource, '$emails = $github->getUserEmails();');
if ($rolePosition === false || $emailPosition === false || $rolePosition >= $emailPosition) {
    $failures[] = 'il ruolo docente viene verificato dopo la lettura delle email studente';
}
if (!str_contains($createSource, "'manager_login' => \$githubManagerLogin")) {
    $failures[] = 'il login del gestore non viene salvato nella configurazione assignment';
}
foreach ([
    "'manager_id' => \$githubManagerId" => 'l\'ID stabile del gestore non viene salvato',
    "'collaborator_ids' => \$collaboratorIds" => 'gli ID stabili dei co-docenti non vengono salvati',
    "'collaborator_id_map' => \$collaboratorIdMap" => 'la mappa login/ID dei co-docenti non viene salvata',
] as $needle => $message) {
    if (!str_contains($createSource, $needle)) {
        $failures[] = $message;
    }
}
if (!str_contains($acceptSource, 'teacherRepositoriesUrl($cfg, $repositoryUrls)')) {
    $failures[] = 'il link docente non usa la ricerca GitHub dell’organizzazione';
}
if (!str_contains($udaTestsSource, 'teacherRepositoriesUrl(')) {
    $failures[] = 'la lista test UDA non rigenera il link docente dall’organizzazione e dal prefisso';
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: integrazione accesso docente/co-docente assignment verificata.\n");
