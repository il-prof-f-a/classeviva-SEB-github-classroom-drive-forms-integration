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

$tokenOf = static function (GitHubIntegration $github): string {
    $reflection = new ReflectionClass($github);
    $property = $reflection->getProperty('accessToken');
    $property->setAccessible(true);
    return (string)$property->getValue($github);
};

$appProvider = new GitHubAppTokenProvider(
    static fn(string $method, string $url, array $headers, ?string $body): array => [
        'status' => 201,
        'body' => json_encode([
            'token' => 'app-token',
            'permissions' => ['contents' => 'read', 'administration' => 'write'],
        ], JSON_THROW_ON_ERROR),
    ],
    static fn(): int => 1700000000
);
$service = new GitHubAuthorizationService($appProvider);

if (!method_exists($service, 'configureAppTokenWithFallback') || !method_exists($service, 'runReadWithAppFallback')) {
    fwrite(STDERR, "FAIL: fallback centrale non implementato\n");
    exit(1);
}

$appGateway = new GitHubIntegration([]);
if ($service->configureAppTokenWithFallback($appGateway, $config, 'oauth-token') !== true
    || $tokenOf($appGateway) !== 'app-token') {
    $failures[] = 'configurazione App valida non deve usare OAuth';
}

$preflightCalls = 0;
$preflight = static function (GitHubIntegration $gateway, array $permissions) use (&$preflightCalls, $tokenOf): void {
    $preflightCalls++;
    if ($tokenOf($gateway) !== 'app-token' || ($permissions['contents'] ?? '') !== 'read') {
        throw new LogicException('Il controllo non riceve il token App e i suoi permessi.');
    }
};
$preflightGateway = new GitHubIntegration([]);
if ($service->configureAppTokenWithFallback($preflightGateway, $config, 'oauth-token', $preflight) !== true
    || $preflightCalls !== 1 || $tokenOf($preflightGateway) !== 'app-token') {
    $failures[] = 'il controllo riuscito deve precedere la scelta del token App';
}

$deniedGateway = new GitHubIntegration([]);
$denyTemplateRead = static function (GitHubIntegration $gateway, array $permissions) use ($preflight): void {
    $preflight($gateway, $permissions);
    throw new RuntimeException('GitHub rifiuta la lettura del branch del template');
};
if ($service->configureAppTokenWithFallback($deniedGateway, $config, 'oauth-token', $denyTemplateRead) !== false
    || $preflightCalls !== 2 || $tokenOf($deniedGateway) !== 'oauth-token') {
    $failures[] = 'il controllo App fallito deve selezionare OAuth prima di qualsiasi mutazione';
}

$invalidGateway = new GitHubIntegration([]);
if ($service->configureAppTokenWithFallback($invalidGateway, ['enabled' => true], 'oauth-token') !== false
    || $tokenOf($invalidGateway) !== 'oauth-token') {
    $failures[] = 'configurazione App invalida non usa il fallback OAuth';
}

$failingProvider = new GitHubAppTokenProvider(
    static fn(string $method, string $url, array $headers, ?string $body): array => [
        'status' => 401,
        'body' => json_encode(['message' => 'invalid installation'], JSON_THROW_ON_ERROR),
    ],
    static fn(): int => 1700000000
);
$failedGateway = new GitHubIntegration([]);
if ((new GitHubAuthorizationService($failingProvider))->configureAppTokenWithFallback($failedGateway, $config, 'oauth-token') !== false
    || $tokenOf($failedGateway) !== 'oauth-token') {
    $failures[] = 'errore installation token non usa il fallback OAuth';
}

$readGateway = new GitHubIntegration([]);
$attempts = 0;
$readResult = $service->runReadWithAppFallback(
    $readGateway,
    $config,
    'oauth-token',
    static function (GitHubIntegration $gateway) use (&$attempts, $tokenOf): string {
        $attempts++;
        if ($attempts === 1) {
            if ($tokenOf($gateway) !== 'app-token') {
                throw new RuntimeException('la prima lettura non usa App');
            }
            throw new RuntimeException('GitHub GraphQL error: Resource not accessible by integration');
        }
        return $tokenOf($gateway);
    }
);
if ($attempts !== 2 || $readResult !== 'oauth-token') {
    $failures[] = 'errore di lettura App non ritentato con OAuth';
}

$bothMissingGateway = new GitHubIntegration([]);
try {
    $service->runReadWithAppFallback(
        $bothMissingGateway,
        [],
        null,
        static fn(GitHubIntegration $gateway): string => 'unexpected'
    );
    $failures[] = 'assenza App e OAuth non deve risultare riuscita';
} catch (Throwable $e) {
    if (str_contains($e->getMessage(), 'app-token') || str_contains($e->getMessage(), 'oauth-token')) {
        $failures[] = 'errore fallback contiene un token';
    }
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: fallback GitHub App -> OAuth verificato.\n");
