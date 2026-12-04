<?php

declare(strict_types=1);

$file = dirname(__DIR__, 2) . '/public/user_integrations.php';
$source = file_get_contents($file);
$failures = [];
if ($source === false) {
    fwrite(STDERR, "FAIL: impossibile leggere public/user_integrations.php\n");
    exit(1);
}

foreach ([
    "getConfig('github_app')" => 'provider GitHub App non letto separatamente',
    "saveConfig('github_app'" => 'provider GitHub App non salvato separatamente',
    'github_app_id' => 'campo App ID assente',
    'github_app_installation_id' => 'campo Installation ID assente',
    'github_app_private_key_pem' => 'campo chiave privata assente',
    'github_app_enabled' => 'controllo attivazione App assente',
    'listInstallationRepositories' => 'test installazione App assente',
    'csrf_token' => 'form App senza CSRF',
    'GitHub App per gestione assignment' => 'sezione UI GitHub App assente',
] as $needle => $message) {
    if (!str_contains($source, $needle)) {
        $failures[] = $message;
    }
}

if (preg_match('/name="github_app_private_key_pem"[^>]*\bvalue\s*=/is', $source)) {
    $failures[] = 'la textarea PEM ripopola la chiave privata nell’HTML';
}
if (!str_contains($source, '$submittedGithubAppKey !== \'\'')) {
    $failures[] = 'il campo chiave vuoto non preserva la configurazione esistente';
}
$githubAppSection = strpos($source, '} elseif ($section === \'github_app\')');
$githubAppTest = $githubAppSection === false ? false : strpos($source, 'if ($action === \'test\')', $githubAppSection);
$githubAppSave = $githubAppSection === false ? false : strpos($source, "saveConfig('github_app'", $githubAppSection);
if ($githubAppTest === false || $githubAppSave === false || $githubAppSave < $githubAppTest) {
    $failures[] = 'il test remoto deve riuscire prima di attivare la configurazione App';
}
if (preg_match('/\$successMessage\s*=.*(?:private_key_pem|installation.?token|JWT)/i', $source)) {
    $failures[] = 'messaggio UI contiene un segreto o un token';
}
if (preg_match('/error_log\s*\(.*(?:private_key_pem|installation.?token|JWT)/i', $source)) {
    $failures[] = 'log UI contiene un segreto o un token';
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: UI GitHub App separata e senza PEM nell’HTML verificata.\n");
