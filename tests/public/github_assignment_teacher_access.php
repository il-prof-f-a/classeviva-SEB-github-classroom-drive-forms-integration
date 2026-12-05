<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$acceptSource = file_get_contents($root . '/public/accept_assignment.php') ?: '';
$createSource = file_get_contents($root . '/public/github_assignment_create.php') ?: '';
$udaTestsSource = file_get_contents($root . '/public/uda_tests.php') ?: '';
$failures = [];

if (!str_contains($acceptSource, '$emails = $github->getUserEmails();')) {
    $failures[] = 'il flusso studente non legge le email GitHub';
}
foreach ([
    'use App\\Core\\GitHubAssignmentAccessService;' => 'il router non importa il resolver dei ruoli GitHub',
    "\$githubUserId = trim((string)(\$user['id'] ?? ''));" => 'il router non legge l\'ID stabile dell\'utente GitHub',
    'GitHubAssignmentAccessService::resolveRole' => 'il link studenti non risolve il ruolo docente/codocente',
    'GitHubAssignmentAccessService::ROLE_MANAGER' => 'manca il ramo del docente assegnatario',
    'GitHubAssignmentAccessService::ROLE_COLLABORATOR' => 'manca il ramo del codocente',
    'GitHubAssignmentAccessService::teacherRepositoriesUrl' => 'il router non usa il generatore URL docente comune',
    '$assignmentRole' => 'il router non conserva il ruolo dell\'utente GitHub',
] as $needle => $message) {
    if (!str_contains($acceptSource, $needle)) {
        $failures[] = $message;
    }
}
$rolePosition = strpos($acceptSource, 'GitHubAssignmentAccessService::resolveRole');
$studentEmailPosition = strpos($acceptSource, '$emails = $github->getUserEmails();');
if ($rolePosition === false || $studentEmailPosition === false || $rolePosition > $studentEmailPosition) {
    $failures[] = 'il controllo docente/codocente deve precedere il matching studente';
}
if (!str_contains($acceptSource, "if (\$slug !== '') {")) {
    $failures[] = 'il flusso generico dell\'assignment non è presente';
}
if (!str_contains($acceptSource, "header('Location: ' . \$repoUrl);")) {
    $failures[] = 'il flusso studente non redirige alla repository';
}
if (str_contains($acceptSource, '$portalUserId')
    || str_contains($acceptSource, 'hash_equals($ownerId, $portalUserId)')) {
    $failures[] = 'la sessione del portale può elevare uno studente al ruolo docente';
}
if (str_contains($acceptSource, "isset(\$_COOKIE['github_student_login'])")) {
    $failures[] = 'un cookie non autenticato può bypassare il riconoscimento docente/co-docente';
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
if (!str_contains($udaTestsSource, 'teacherRepositoriesUrl(')) {
    $failures[] = 'la lista test UDA non rigenera il link docente dall’organizzazione e dal prefisso';
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: link studenti separato dal redirect docente verificato.\n");
