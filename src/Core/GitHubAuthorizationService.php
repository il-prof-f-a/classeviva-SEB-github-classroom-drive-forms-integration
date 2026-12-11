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
     * @param (callable(GitHubIntegration, array<string,mixed>):void)|null $preflight
     */
    public function configureAppToken(
        GitHubIntegration $github,
        array $appConfig,
        ?callable $preflight = null,
        ?string $organization = null
    ): bool {
        $config = GitHubAppConfig::fromArray($appConfig);
        if ($config === null || !$config->isEnabled()) {
            return false;
        }

        $tokenData = $this->tokenProvider->createInstallationToken($config, $organization);
        $token = trim((string)($tokenData['token'] ?? ''));
        if ($token === '') {
            throw new \RuntimeException('GitHub App non ha restituito un token di installazione.');
        }
        $github->setAccessToken($token);
        if ($preflight !== null) {
            $preflight($github, $tokenData['permissions']);
        }
        return true;
    }

    /**
     * Prova la GitHub App e, se il preflight fallisce, ripristina il token
     * OAuth docente già disponibile per la richiesta corrente.
     *
     * Il token di fallback non viene mai persistito da questo metodo.
     *
     * @param array<string,mixed> $appConfig
     * @param (callable(GitHubIntegration, array<string,mixed>):void)|null $preflight Controllo di sola lettura
     */
    public function configureAppTokenWithFallback(
        GitHubIntegration $github,
        array $appConfig,
        ?string $fallbackToken,
        ?callable $preflight = null,
        ?string $organization = null
    ): bool {
        $fallbackToken = trim((string)$fallbackToken);
        try {
            if ($this->configureAppToken($github, $appConfig, $preflight, $organization)) {
                return true;
            }
        } catch (\Throwable $appException) {
            if ($fallbackToken === '') {
                throw $appException;
            }
        }

        if ($fallbackToken !== '') {
            $github->setAccessToken($fallbackToken);
        }
        return false;
    }

    /**
     * Esegue una lettura con App-first e un solo fallback OAuth.
     *
     * Il retry è intenzionalmente limitato alle operazioni passate dal
     * chiamante come letture: non deve essere usato per mutazioni che possono
     * aver prodotto effetti prima di restituire un errore o un timeout.
     *
     * @template TResult
     * @param array<string,mixed> $appConfig
     * @param callable(GitHubIntegration):TResult $operation
     * @return TResult
     */
    public function runReadWithAppFallback(
        GitHubIntegration $github,
        array $appConfig,
        ?string $fallbackToken,
        callable $operation
    ): mixed {
        $fallbackToken = trim((string)$fallbackToken);
        $appException = null;

        try {
            if ($this->configureAppToken($github, $appConfig)) {
                try {
                    return $operation($github);
                } catch (\Throwable $readException) {
                    if ($fallbackToken === '') {
                        throw $readException;
                    }
                    $appException = $readException;
                }
            }
        } catch (\Throwable $setupException) {
            $appException = $setupException;
        }

        if ($fallbackToken !== '') {
            $github->setAccessToken($fallbackToken);
            return $operation($github);
        }

        if ($appException !== null) {
            throw $appException;
        }
        throw new \RuntimeException('Nessuna autorizzazione GitHub disponibile.');
    }
}
