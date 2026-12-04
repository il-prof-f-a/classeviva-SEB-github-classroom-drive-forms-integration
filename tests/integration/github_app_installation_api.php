<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$integration = file_get_contents($root . '/src/Integration/GitHubIntegration.php') ?: '';
$bootstrap = file_get_contents($root . '/bootstrap.php') ?: '';
$failures = [];

foreach ([
    'public function listInstallationRepositories' => 'manca il controllo read-only dell’installazione App',
    "'/installation/repositories'" => 'il controllo installazione non usa l’endpoint GitHub previsto',
    "getConfig('github_app')" => 'bootstrap non carica il provider GitHub App',
    "\$config['github_app']" => 'bootstrap non espone in memoria la config App per l’utente corrente',
    "foreach (['client_id', 'client_secret'] as \$key)" => 'bootstrap non mantiene isolata la config OAuth',
] as $needle => $message) {
    $haystack = str_contains($needle, 'github_app') || str_contains($needle, 'client_id') ? $bootstrap : $integration;
    if (!str_contains($haystack, $needle)) {
        $failures[] = $message;
    }
}

foreach (['accessToken', 'private_key_pem', 'Authorization: Bearer'] as $forbidden) {
    if (str_contains($integration, 'listInstallationRepositories')
        && str_contains($integration, 'listInstallationRepositories')
        && str_contains(substr($integration, strpos($integration, 'listInstallationRepositories')), 'return $this->accessToken')) {
        $failures[] = 'il metodo installazione restituisce il token';
        break;
    }
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: gateway installazione App e bootstrap per-utente verificati.\n");
