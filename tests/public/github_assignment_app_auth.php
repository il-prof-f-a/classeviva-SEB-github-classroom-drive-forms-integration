<?php

declare(strict_types=1);

$file = dirname(__DIR__, 2) . '/public/github_assignment_create.php';
$source = file_get_contents($file);
$failures = [];
if ($source === false) {
    fwrite(STDERR, "FAIL: impossibile leggere github_assignment_create.php\n");
    exit(1);
}

foreach ([
    'use App\\Core\\GitHubAuthorizationService;' => 'servizio autorizzazione App non importato',
    'use App\\Integration\\GitHubAppTokenProvider;' => 'provider token App non importato',
    '$githubManagement = $github;' => 'client gestione con fallback OAuth assente',
    '->configureAppTokenWithFallback(' => 'client gestione senza fallback OAuth centralizzato',
    'runReadWithAppFallback' => 'catalogo ProjectV2 iniziale senza fallback App/OAuth centralizzato',
    '$github->getUser()' => 'OAuth non usato per identità docente',
    '$github->listOrganizations()' => 'OAuth non usato per lista organizzazioni',
    'new GitHubProjectService($github)' => 'Project V2 non mantiene l’identità OAuth',
    '$githubManagement->getRepository' => 'metadati template non spostati sul client gestione',
    '$githubManagement->createRepositoryFromTemplate' => 'creazione repository non spostata sul client gestione',
    '$githubManagement->addCollaborator' => 'aggiunta collaboratori non spostata sul client gestione',
    '$githubManagement->deleteRepository' => 'cleanup repository non spostato sul client gestione',
    "'teacher_auth_mode' => \$teacherAuthMode" => 'modalità autenticazione assignment non persistita',
    "'teacher_token' => \$oauthFallbackToken !== ''" => 'token OAuth docente non persistito come fallback App',
    'EncryptionHelper::encrypt($oauthFallbackToken)' => 'fallback OAuth docente non cifrato prima della persistenza',
] as $needle => $message) {
    if (!str_contains($source, $needle)) {
        $failures[] = $message;
    }
}

if (substr_count($source, '$githubManagement = new GitHubIntegration($config);') !== 1) {
    $failures[] = 'client gestione App non separato dal client OAuth';
}
if (!str_contains($source, "if (!empty(\$config['github_app'] ?? []))")) {
    $failures[] = 'assenza config App non distinta da App configurata';
}
if (!preg_match('/if\s*\(!\$githubAppConfigured\)\s*\{\s*\$githubManagement\s*=\s*\$github;\s*\}/', $source)) {
    $failures[] = 'App disabilitata senza fallback al client OAuth';
}
$preflightPosition = strpos($source, '->configureAppTokenWithFallback(');
$generatePosition = strpos($source, '$githubManagement->createRepositoryFromTemplate');
if ($preflightPosition === false || $generatePosition === false || $preflightPosition >= $generatePosition
    || !str_contains($source, '$client->getBranch($tOwner, $tRepo, $branch)')
    || !str_contains($source, "\$permissions['contents']")
    || !str_contains($source, "\$permissions['administration']")) {
    $failures[] = 'permessi e lettura branch della GitHub App devono essere verificati prima di generare';
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: creazione assignment con OAuth identità e GitHub App mutazioni verificata.\n");
