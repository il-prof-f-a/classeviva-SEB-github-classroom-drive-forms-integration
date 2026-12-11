<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/vendor/autoload.php';

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', $root);
}

use App\Core\GitHubAppConfig;
use App\Integration\GitHubAppTokenProvider;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

$failures = [];
$privateKey = '';
$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
if ($key === false || !openssl_pkey_export($key, $privateKey)) {
    fwrite(STDERR, "FAIL: impossibile generare una chiave RSA temporanea per il test\n");
    exit(1);
}
$details = openssl_pkey_get_details($key);
$publicKey = is_array($details) ? (string)($details['key'] ?? '') : '';
$now = time();
$installationToken = 'installation-token-only-in-memory';
$captured = [];
$transport = static function (string $method, string $url, array $headers, ?string $body) use (&$captured, $installationToken): array {
    $captured = compact('method', 'url', 'headers', 'body');
    return [
        'status' => 201,
        'body' => json_encode([
            'token' => $installationToken,
            'expires_at' => '2026-12-04T10:00:00Z',
            'permissions' => ['contents' => 'read'],
        ], JSON_THROW_ON_ERROR),
    ];
};

$config = GitHubAppConfig::fromArray([
    'enabled' => true,
    'app_id' => '123456',
    'installation_id' => '987654',
    'private_key_pem' => $privateKey,
]);
$provider = new GitHubAppTokenProvider($transport, static fn(): int => $now);
$result = $provider->createInstallationToken($config);

if (($result['token'] ?? '') !== $installationToken) {
    $failures[] = 'token installation non restituito';
}
if (($captured['method'] ?? '') !== 'POST' || ($captured['url'] ?? '') !== 'https://api.github.com/app/installations/987654/access_tokens') {
    $failures[] = 'endpoint o metodo token App errato';
}
$organizationCalls = [];
$organizationInstallationId = 987654;
$organizationProvider = new GitHubAppTokenProvider(
    static function (string $method, string $url, array $headers, ?string $body) use (&$organizationCalls, &$organizationInstallationId, $transport): array {
        $organizationCalls[] = $method . ' ' . $url;
        if ($method === 'GET') {
            return ['status' => 200, 'body' => json_encode(['id' => $organizationInstallationId], JSON_THROW_ON_ERROR)];
        }
        return $transport($method, $url, $headers, $body);
    },
    static fn(): int => $now
);
$orgLookup = 'GET https://api.github.com/orgs/test-org/installation';
$tokenRequest = 'POST https://api.github.com/app/installations/987654/access_tokens';
if ($organizationProvider->createInstallationToken($config, 'test-org')['token'] !== $installationToken
    || $organizationCalls !== [$orgLookup, $tokenRequest]) {
    $failures[] = 'il provider deve verificare l’organizzazione prima di richiedere il token';
}
$organizationCalls = [];
$organizationInstallationId = 111222;
try {
    $organizationProvider->createInstallationToken($config, 'test-org');
    $failures[] = 'il provider ha accettato un’installazione diversa da quella configurata';
} catch (RuntimeException) {
    if ($organizationCalls !== [$orgLookup]) {
        $failures[] = 'installazione diversa: non deve partire la richiesta del token';
    }
}
$authorization = (string)($captured['headers']['Authorization'] ?? '');
if (!str_starts_with($authorization, 'Bearer ')) {
    $failures[] = 'header Authorization mancante';
} else {
    $jwt = substr($authorization, 7);
    try {
        $claims = (array)JWT::decode($jwt, new Key($publicKey, 'RS256'));
        if (($claims['iss'] ?? '') !== '123456') {
            $failures[] = 'claim iss errato';
        }
        if ((int)($claims['iat'] ?? 0) !== $now - 60) {
            $failures[] = 'claim iat senza margine di clock';
        }
        if ((int)($claims['exp'] ?? 0) > $now + 540) {
            $failures[] = 'JWT oltre la durata massima prevista';
        }
    } catch (Throwable $e) {
        $failures[] = 'JWT non verificabile con la chiave pubblica: ' . $e->getMessage();
    }
}

$failingTransport = static fn(string $method, string $url, array $headers, ?string $body): array => [
    'status' => 201,
    'body' => json_encode(['message' => 'invalid installation'], JSON_THROW_ON_ERROR),
];
$failingProvider = new GitHubAppTokenProvider($failingTransport, static fn(): int => $now);
try {
    $failingProvider->createInstallationToken($config);
    $failures[] = 'risposta senza token accettata';
} catch (Throwable $e) {
    if (str_contains($e->getMessage(), $privateKey) || str_contains($e->getMessage(), $installationToken)) {
        $failures[] = 'errore provider contiene un segreto';
    }
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: GitHub App JWT e scambio installation token verificati senza rete.\n");
