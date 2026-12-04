<?php

declare(strict_types=1);

namespace App\Core;

use App\Integration\GitHubAppTokenProvider;
use App\Integration\GitHubIntegration;

/**
 * Seleziona l'autorizzazione GitHub per la richiesta corrente.
 */
final class GitHubAuthorizationService
{
    public function __construct(private readonly GitHubAppTokenProvider $tokenProvider)
    {
    }

    /**
     * @param array<string,mixed> $appConfig
     */
    public function hasAppConfiguration(array $appConfig): bool
    {
        $config = GitHubAppConfig::fromArray($appConfig);
        return $config !== null && $config->isEnabled();
    }

    /**
     * Applica un installation token solo all'istanza corrente.
     *
     * Restituisce false soltanto quando la configurazione è assente o
     * disabilitata; una configurazione presente ma invalida/fallita genera
     * un'eccezione e non attiva fallback impliciti.
     *
     * @param array<string,mixed> $appConfig
     */
    public function configureAppToken(GitHubIntegration $github, array $appConfig): bool
    {
        $config = GitHubAppConfig::fromArray($appConfig);
        if ($config === null || !$config->isEnabled()) {
            return false;
        }

        $tokenData = $this->tokenProvider->createInstallationToken($config);
        $token = trim((string)($tokenData['token'] ?? ''));
        if ($token === '') {
            throw new \RuntimeException('GitHub App non ha restituito un token di installazione.');
        }
        $github->setAccessToken($token);
        return true;
    }
}
