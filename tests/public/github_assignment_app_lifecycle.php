<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$accept = file_get_contents($root . '/public/accept_assignment.php');
$edit = file_get_contents($root . '/public/github_assignment_edit.php');
$assignments = file_get_contents($root . '/public/github_assignments.php');
$failures = [];
if ($accept === false || $edit === false || $assignments === false) {
    fwrite(STDERR, "FAIL: impossibile leggere una pagina del ciclo di vita assignment\n");
    exit(1);
}

foreach ([
    "getConfig('github_app')" => 'accept assignment non legge la config App del proprietario',
    'use App\\Core\\GitHubAuthorizationService;' => 'accept assignment non importa il servizio App',
    'use App\\Integration\\GitHubAppTokenProvider;' => 'accept assignment non importa il provider App',
    'if ($teacherAuthMode === \'github_app\')' => 'accept assignment non distingue assignment App da legacy',
    'configureAppTokenWithFallback($teacher' => 'accept assignment senza fallback al token OAuth docente',
    '$teacher->addOrgMember' => 'membership org non passa dal client docente',
    '$teacher->addCollaborator' => 'collaborator studente non passa dal client docente',
] as $needle => $message) {
    if (!str_contains($accept, $needle)) {
        $failures[] = $message;
    }
}
if (str_contains($accept, '$github->addOrgMember') || str_contains($accept, '$github->addCollaborator')) {
    $failures[] = 'token OAuth studente usato per una mutazione GitHub';
}

foreach ([
    'function github_assignment_edit_gateway' => 'editor senza gateway App-aware',
    'configureAppTokenWithFallback($githubApi' => 'editor senza fallback al token OAuth docente',
    'github_assignment_edit_token' => 'fallback token storico editor rimosso',
] as $needle => $message) {
    if (!str_contains($edit, $needle)) {
        $failures[] = $message;
    }
}

foreach ([
    'use App\\Core\\GitHubAuthorizationService;' => 'pagina assignment senza servizio App',
    'use App\\Integration\\GitHubAppTokenProvider;' => 'pagina assignment senza provider App',
    'configureAppTokenWithFallback($githubManagement' => 'delete assignment senza fallback OAuth docente',
    '$githubManagement->listOrgRepositories' => 'elenco repository delete non usa client App',
    '$githubManagement->deleteRepository' => 'delete repository non usa client App',
] as $needle => $message) {
    if (!str_contains($assignments, $needle)) {
        $failures[] = $message;
    }
}
if (!preg_match('/if\s*\(!\$githubAppConfigured\)\s*\{\s*\$githubManagement\s*=\s*\$github;\s*\}/', $assignments)) {
    $failures[] = 'pagina assignment senza fallback OAuth quando App disabilitata';
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: ciclo di vita assignment con GitHub App e fallback legacy verificato.\n");
