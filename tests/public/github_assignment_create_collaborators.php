<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$source = file_get_contents($root . '/public/github_assignment_create.php') ?: '';
$repositorySource = file_get_contents($root . '/src/Core/GitHubCollaboratorRepository.php') ?: '';
$sourceWithRepository = $source . "\n" . $repositorySource;
$needles = [
    'GitHubCollaboratorRepository',
    'GITHUB_COLLABORATORS',
    'collaborators_json',
    'delete_collaborator_history',
    'collaborator-history',
    'addCollaborator',
    "'collaborators' => \$collaborators",
    "'collaborator_permission' => 'push'",
];
$failures = [];
foreach ($needles as $needle) {
    if (!str_contains($sourceWithRepository, $needle)) {
        $failures[] = "manca {$needle}";
    }
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: flusso collaboratori assignment GitHub presente.\n");
