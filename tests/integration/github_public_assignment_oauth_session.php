<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/vendor/autoload.php';

use App\Integration\GitHubIntegration;

if (!function_exists('app_url')) {
    function app_url(string $path = ''): string
    {
        return 'http://localhost:8080/' . ltrim($path, '/');
    }
}

$failures = [];
$check = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$check(
    defined(GitHubIntegration::class . '::PUBLIC_ASSIGNMENT_SESSION_KEY'),
    'manca una chiave di sessione dedicata al link pubblico assignment'
);

if (defined(GitHubIntegration::class . '::PUBLIC_ASSIGNMENT_SESSION_KEY')) {
    $_SESSION = ['github_access_token' => 'portal-token'];
    $publicKey = GitHubIntegration::PUBLIC_ASSIGNMENT_SESSION_KEY;
    $github = new GitHubIntegration([
        'github' => [
            'client_id' => 'test-client',
            'client_secret' => 'test-secret',
        ],
    ]);
    $github->saveTokenToSession('public-token', $publicKey);
    $check(
        ($_SESSION['github_access_token'] ?? '') === 'portal-token'
            && ($_SESSION[$publicKey] ?? '') === 'public-token',
        'il token pubblico sovrascrive o confonde il token del portale'
    );
    $github->logout($publicKey);
    $check(
        !isset($_SESSION[$publicKey]) && ($_SESSION['github_access_token'] ?? '') === 'portal-token',
        'il logout pubblico elimina anche il token GitHub del portale'
    );
}

$integration = file_get_contents($root . '/src/Integration/GitHubIntegration.php') ?: '';
$accept = file_get_contents($root . '/public/accept_assignment.php') ?: '';
$callback = file_get_contents($root . '/public/github_callback.php') ?: '';

$check(
    str_contains($integration, 'function loadTokenFromSession(string $sessionKey')
        && str_contains($integration, 'function logout(string $sessionKey'),
    'GitHubIntegration non supporta il caricamento/logout di una sessione nominata'
);
$check(
    str_contains($accept, 'loadTokenFromSession(GitHubIntegration::PUBLIC_ASSIGNMENT_SESSION_KEY)')
        && str_contains($accept, 'GitHubIntegration::PUBLIC_ASSIGNMENT_SESSION_KEY'),
    'accept_assignment usa ancora il token OAuth generico del portale'
);
$check(
    str_contains($accept, 'oauth=complete')
        && str_contains($accept, 'logout(GitHubIntegration::PUBLIC_ASSIGNMENT_SESSION_KEY)'),
    'il link pubblico non forza una nuova identità OAuth quando inizia un nuovo accesso'
);
$check(
    str_contains($accept, "if ((\$_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !\$oauthResume")
        && str_contains($accept, "Csrf::assertValid(\$_SESSION, \$_POST['csrf_token'] ?? null)"),
    'il reset OAuth deve valere soltanto per una nuova apertura GET e preservare il POST protetto di accettazione'
);
$check(
    str_contains($callback, 'PUBLIC_ASSIGNMENT_SESSION_KEY')
        && str_contains($callback, 'github_public_assignment_oauth_state')
        && str_contains($callback, "\$_SESSION['github_user']"),
    'il callback non separa il flusso pubblico dal profilo OAuth del portale'
);

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: sessione OAuth pubblica separata dal portale verificata.\n");
