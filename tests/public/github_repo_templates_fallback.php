<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$page = file_get_contents($root . '/public/github_repo_templates.php') ?: '';
$ajax = file_get_contents($root . '/public/ajax_github_project_templates.php') ?: '';
$failures = [];

foreach ([$page => 'pagina', $ajax => 'endpoint AJAX'] as $source => $label) {
    foreach ([
        'use App\\Core\\GitHubAuthorizationService;' => 'servizio autorizzazione centrale assente',
        'use App\\Integration\\GitHubAppTokenProvider;' => 'provider GitHub App assente',
        'runReadWithAppFallback' => 'fallback App -> OAuth assente',
        "\$_SESSION['github_access_token']" => 'token OAuth docente non acquisito come fallback',
        'listOrganizationProjectTemplates' => 'catalogo ProjectV2 non invocato',
    ] as $needle => $message) {
        if (!str_contains($source, $needle)) {
            $failures[] = "{$label}: {$message}";
        }
    }
}

if (!str_contains($page, 'GITHUB_REPO_TEMPLATES')) {
    $failures[] = 'la pagina ha perso il catalogo repository template dal DB';
}
if (substr_count($page, 'runReadWithAppFallback') > 1 || substr_count($ajax, 'runReadWithAppFallback') > 1) {
    $failures[] = 'il fallback ProjectV2 viene orchestrato più di una volta nella stessa pagina';
}
if (preg_match('/error_log\s*\(.*(?:access_token|private_key|installation.?token)/i', $page . $ajax)) {
    $failures[] = 'il fallback potrebbe scrivere token nei log';
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: catalogo ProjectV2 App-first con fallback OAuth verificato.\n");
