<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/vendor/autoload.php';

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', $root);
}

use App\Core\GitHubAppConfig;

$failures = [];
$privateKey = '';
$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
if ($key === false || !openssl_pkey_export($key, $privateKey)) {
    fwrite(STDERR, "FAIL: impossibile generare una chiave RSA temporanea per il test\n");
    exit(1);
}

$config = GitHubAppConfig::fromArray([
    'enabled' => true,
    'app_id' => '123456',
    'installation_id' => '987654',
    'private_key_pem' => $privateKey,
]);
if ($config === null || !$config->isEnabled()) {
    $failures[] = 'configurazione App valida non riconosciuta';
}
if ($config !== null && ($config->appId() !== '123456' || $config->installationId() !== '987654')) {
    $failures[] = 'identificativi App normalizzati in modo errato';
}
if ($config !== null && str_contains(implode('|', array_map('strval', $config->redacted())), $privateKey)) {
    $failures[] = 'chiave privata presente nella configurazione redatta';
}
if (GitHubAppConfig::fromArray([]) !== null) {
    $failures[] = 'configurazione vuota deve risultare assente';
}

try {
    GitHubAppConfig::fromArray([
        'enabled' => true,
        'app_id' => 'not-numeric',
        'installation_id' => '987654',
        'private_key_pem' => $privateKey,
    ]);
    $failures[] = 'App ID non numerico accettato';
} catch (Throwable $e) {
    if (str_contains($e->getMessage(), $privateKey)) {
        $failures[] = 'errore di validazione contenente la chiave privata';
    }
}

try {
    GitHubAppConfig::fromArray([
        'enabled' => true,
        'app_id' => '123456',
        'installation_id' => '987654',
        'private_key_pem' => 'not-a-private-key',
    ]);
    $failures[] = 'chiave PEM non valida accettata';
} catch (Throwable $e) {
    if (str_contains($e->getMessage(), 'not-a-private-key')) {
        $failures[] = 'errore di validazione contenente il valore della chiave';
    }
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: GitHubAppConfig valida, normalizzata e redatta.\n");
