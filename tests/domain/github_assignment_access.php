<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', $root);
}

require $root . '/src/Core/GitHubAssignmentAccessService.php';

use App\Core\GitHubAssignmentAccessService;

$failures = [];
$config = [
    'manager_login' => 'Prof-Manager',
    'manager_id' => '12345',
    'collaborators' => ['CoDocente_1', 'co-docente-2'],
    'collaborator_ids' => ['67890'],
    'collaborator_id_map' => ['co-docente_1' => '67890'],
    'org' => 'uda-org',
    'repo_prefix' => 'classe-2026-verifica',
];

if (GitHubAssignmentAccessService::resolveRole('prof-manager', $config, '12345') !== GitHubAssignmentAccessService::ROLE_MANAGER) {
    $failures[] = 'il gestore dell\'assignment non è stato riconosciuto';
}
if (GitHubAssignmentAccessService::resolveRole('nuovo-login-manager', $config, '12345') !== GitHubAssignmentAccessService::ROLE_MANAGER) {
    $failures[] = 'il gestore non è stato riconosciuto dal suo ID GitHub stabile';
}
if (GitHubAssignmentAccessService::resolveRole('Co-Docente_1', $config, '67890') !== GitHubAssignmentAccessService::ROLE_COLLABORATOR) {
    $failures[] = 'il co-docente non è stato riconosciuto';
}
$legacyCaseMapConfig = [
    'collaborators' => ['Co-Docente_1'],
    'collaborator_id_map' => ['  Co-Docente_1  ' => '67890'],
];
if (GitHubAssignmentAccessService::resolveRole('co-docente_1', $legacyCaseMapConfig, '67890') !== GitHubAssignmentAccessService::ROLE_COLLABORATOR) {
    $failures[] = 'la mappa legacy login/ID del co-docente non è stata normalizzata';
}
if (GitHubAssignmentAccessService::resolveRole('login-cambiato', $legacyCaseMapConfig, '67890') !== GitHubAssignmentAccessService::ROLE_COLLABORATOR) {
    $failures[] = 'il co-docente non è stato riconosciuto dal suo ID presente nella mappa legacy';
}
if (GitHubAssignmentAccessService::resolveRole('nuovo-login-codocente', $config, '67890') !== GitHubAssignmentAccessService::ROLE_COLLABORATOR) {
    $failures[] = 'il co-docente non è stato riconosciuto dal suo ID GitHub stabile';
}
if (GitHubAssignmentAccessService::resolveRole('CO-DOCENTE_1', $config, '99999') !== null) {
    $failures[] = 'un ID GitHub diverso non deve essere autorizzato dal solo login del co-docente';
}
if (GitHubAssignmentAccessService::resolveRole('co-docente-2', $config) !== null) {
    $failures[] = 'un co-docente senza identità stabile non deve ricadere sul login in un assignment nuovo';
}
if (GitHubAssignmentAccessService::resolveRole('co-docente-legacy', [
    'collaborators' => ['co-docente-legacy'],
]) !== GitHubAssignmentAccessService::ROLE_COLLABORATOR) {
    $failures[] = 'la compatibilità con i collaboratori degli assignment legacy è stata rimossa';
}
if (GitHubAssignmentAccessService::resolveRole('utente-estraneo', $config) !== null) {
    $failures[] = 'un account GitHub estraneo è stato autorizzato';
}
if (GitHubAssignmentAccessService::resolveRole('', $config) !== null) {
    $failures[] = 'un login vuoto è stato autorizzato';
}

$acceptedStudentLink = [
    'github_username' => 'mariorossi-crypto',
    'student_repository_url' => 'https://github.com/uda-org/test-stud-123456',
];
if (!method_exists(GitHubAssignmentAccessService::class, 'matchesAcceptedStudent')) {
    $failures[] = 'manca il riconoscimento esplicito dello studente GitHub già accettato';
} else {
    if (!GitHubAssignmentAccessService::matchesAcceptedStudent($acceptedStudentLink, 'MarioRossi-Crypto')) {
        $failures[] = 'lo studente GitHub già accettato non è stato riconosciuto';
    }
    if (GitHubAssignmentAccessService::matchesAcceptedStudent($acceptedStudentLink, 'altro-account')) {
        $failures[] = 'un account GitHub diverso è stato riconosciuto come studente accettato';
    }
    if (GitHubAssignmentAccessService::matchesAcceptedStudent(['github_username' => ''], 'mariorossi-crypto')) {
        $failures[] = 'un mapping studente senza username GitHub è stato riconosciuto';
    }
}

$teacherUrl = GitHubAssignmentAccessService::teacherRepositoriesUrl($config);
if ($teacherUrl !== 'https://github.com/search?q=org%3Auda-org+classe-2026-verifica+in%3Aname&type=repositories') {
    $failures[] = 'URL docente GitHub non coerente con org e prefisso';
}
$teacherUrlWithRepositories = GitHubAssignmentAccessService::teacherRepositoriesUrl($config, [
    'https://github.com/uda-org/classe-2026-verifica-stud-123456',
    'https://github.com/uda-org/classe-2026-verifica-stud-654321',
]);
if ($teacherUrlWithRepositories !== $teacherUrl) {
    $failures[] = 'URL docente GitHub non coerente con repository compatibili col prefisso';
}
$unreliablePrefixUrl = GitHubAssignmentAccessService::teacherRepositoriesUrl($config, [
    'https://github.com/uda-org/gruppo-blu-team-1-123456',
]);
if ($unreliablePrefixUrl !== 'https://github.com/orgs/uda-org/repositories?type=all') {
    $failures[] = 'il filtro docente non deve omettere repository con naming variabile';
}
$foreignOwnerUrl = GitHubAssignmentAccessService::teacherRepositoriesUrl($config, [
    'https://github.com/other-owner/classe-2026-verifica-stud-123456',
]);
if ($foreignOwnerUrl !== 'https://github.com/repos') {
    $failures[] = 'il link docente non deve omettere repository legacy fuori organizzazione';
}
if (GitHubAssignmentAccessService::teacherRepositoriesUrl(['org' => 'org con spazi', 'repo_prefix' => 'valid']) !== null) {
    $failures[] = 'URL docente costruito da una org non valida';
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: autorizzazione docente/co-docente assignment verificata.\n");
