<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/vendor/autoload.php';

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', $root);
}
if (!function_exists('app_url')) {
    function app_url(string $path = ''): string
    {
        return 'http://localhost/' . ltrim($path, '/');
    }
}

use App\Core\GitHubAppConfig;
use App\Core\GitHubAuthorizationService;
use App\Integration\GitHubAppTokenProvider;
use App\Integration\GitHubIntegration;

$failures = [];
$privateKey = '';
$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
if ($key === false || !openssl_pkey_export($key, $privateKey)) {
    fwrite(STDERR, "FAIL: impossibile generare una chiave RSA temporanea per il test\n");
    exit(1);
}
$config = [
    'enabled' => true,
    'app_id' => '123456',
    'installation_id' => '987654',
    'private_key_pem' => $privateKey,
];
$provider = new GitHubAppTokenProvider(
    static fn(string $method, string $url, array $headers, ?string $body): array => [
        'status' => 201,
        'body' => json_encode(['token' => 'request-scoped-token'], JSON_THROW_ON_ERROR),
    ],
    static fn(): int => 1700000000
);
$service = new GitHubAuthorizationService($provider);
$github = new GitHubIntegration([]);

if (!$service->hasAppConfiguration($config)) {
    $failures[] = 'config App completa non riconosciuta';
}
if ($service->configureAppToken($github, $config) !== true || !$github->isAuthenticated()) {
    $failures[] = 'token App non applicato al gateway';
}
if ($service->hasAppConfiguration([])) {
    $failures[] = 'config assente riconosciuta come attiva';
}
$githubMissing = new GitHubIntegration([]);
if ($service->configureAppToken($githubMissing, []) !== false || $githubMissing->isAuthenticated()) {
    $failures[] = 'config assente deve lasciare il gateway non autenticato';
}

try {
    $service->configureAppToken($github, ['enabled' => true, 'app_id' => 'not-valid']);
    $failures[] = 'config incompleta accettata';
} catch (Throwable $e) {
    if (str_contains($e->getMessage(), $privateKey)) {
        $failures[] = 'errore config contiene la chiave privata';
    }
}

$failingService = new GitHubAuthorizationService(new GitHubAppTokenProvider(
    static fn(string $method, string $url, array $headers, ?string $body): array => [
        'status' => 401,
        'body' => json_encode(['message' => 'bad credentials'], JSON_THROW_ON_ERROR),
    ],
    static fn(): int => 1700000000
));
$failedGithub = new GitHubIntegration([]);
try {
    $failingService->configureAppToken($failedGithub, $config);
    $failures[] = 'errore token App ignorato';
} catch (Throwable $e) {
    if ($failedGithub->isAuthenticated()) {
        $failures[] = 'gateway autenticato dopo errore token';
    }
    if (isset($_SESSION['github_access_token'])) {
        $failures[] = 'token App scritto in sessione';
    }
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: selezione GitHub App request-scoped e fallback assenza config verificati.\n");
