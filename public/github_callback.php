<?php
/**
 * GitHub OAuth Callback
 * Gestisce il callback dopo l'autorizzazione OAuth di GitHub
 */

require_once '../bootstrap.php';

use App\Integration\GitHubIntegration;
use App\Core\Security\PublicError;
use App\Core\Security\LocalReturnUrl;

// Verifica state per sicurezza CSRF
$state = trim((string)($_GET['state'] ?? ''));
$publicSessionState = trim((string)($_SESSION['github_public_assignment_oauth_state'] ?? ''));
$sessionState = trim((string)($_SESSION['github_oauth_state'] ?? ''));
$isPublicAssignment = $publicSessionState !== '' && hash_equals($publicSessionState, $state);

if (!$isPublicAssignment && ($sessionState === '' || !hash_equals($sessionState, $state))) {
    die("Errore: State non valido. Possibile attacco CSRF.");
}

// Ottieni il code
$code = $_GET['code'] ?? null;

if (!$code) {
    $error = $_GET['error'] ?? 'unknown';
    $errorDescription = $_GET['error_description'] ?? 'Autenticazione annullata o fallita';
    error_log('GitHub OAuth rifiutato: ' . (string)$error . ' - ' . (string)$errorDescription);
    http_response_code(400);
    die('Autenticazione GitHub annullata o non riuscita.');
}

try {
    if ($isPublicAssignment) {
        // Il link pubblico usa le credenziali OAuth del docente che ha creato
        // l'assignment, senza riutilizzare la configurazione/token del portale.
        if (!empty($_SESSION['github_public_assignment_client_id'] ?? null)) {
            $config['github']['client_id'] = (string)$_SESSION['github_public_assignment_client_id'];
            $config['github']['client_secret'] = (string)($_SESSION['github_public_assignment_client_secret'] ?? '');
        }
    } elseif (empty($config['github']['client_id'] ?? null) && !empty($_SESSION['github_student_client_id'] ?? null)) {
        // Compatibilità con il vecchio flusso pubblico già avviato prima della
        // separazione della sessione assignment.
        $config['github']['client_id'] = (string)($_SESSION['github_student_client_id'] ?? '');
        $config['github']['client_secret'] = (string)($_SESSION['github_student_client_secret'] ?? '');
    }

    // Inizializza GitHub Integration
    $github = new GitHubIntegration($config);

    // Scambia code per token
    $accessToken = $github->exchangeCodeForToken($code);

    // Il token pubblico non deve mai sostituire quello OAuth del portale.
    $github->saveTokenToSession(
        $accessToken,
        $isPublicAssignment
            ? GitHubIntegration::PUBLIC_ASSIGNMENT_SESSION_KEY
            : GitHubIntegration::DEFAULT_SESSION_KEY
    );

    // Ottieni informazioni utente per conferma
    $github->setAccessToken($accessToken);
    $user = $github->getUser();

    $githubUser = [
        'login' => $user['login'],
        'name' => $user['name'],
        'avatar_url' => $user['avatar_url'],
        'email' => $user['email']
    ];
    if ($isPublicAssignment) {
        $_SESSION['github_public_assignment_user'] = $githubUser;
    } else {
        $_SESSION['github_user'] = $githubUser;
    }

    // Redirect alla pagina di origine (se nota) per miglior UX
    if ($isPublicAssignment) {
        $returnTo = $_SESSION['github_public_assignment_return_to'] ?? null;
        unset(
            $_SESSION['github_public_assignment_oauth_state'],
            $_SESSION['github_public_assignment_return_to'],
            $_SESSION['github_public_assignment_client_id'],
            $_SESSION['github_public_assignment_client_secret']
        );
    } else {
        $returnTo = $_SESSION['github_oauth_return_to'] ?? null;
        unset($_SESSION['github_oauth_return_to']);
    }

    $allowedScripts = array_map('basename', glob(__DIR__ . '/*.php') ?: []);
    $safeReturnTo = LocalReturnUrl::normalize(
        is_string($returnTo) ? $returnTo : null,
        $allowedScripts,
        (string)($_SERVER['HTTP_HOST'] ?? '')
    );

    if ($safeReturnTo) {
        header('Location: ' . $safeReturnTo);
    } else {
        header('Location: github_classroom_mapping.php?auth=success');
    }
    exit;

} catch (Exception $e) {
    http_response_code(500);
    die(htmlspecialchars(PublicError::message($e, 'github oauth callback')));
}
