<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;

/**
 * Configurazione per-utente di una GitHub App installata in una org.
 *
 * La chiave privata resta disponibile solo in memoria durante la richiesta:
 * UserIntegrationManager si occupa della cifratura prima della persistenza.
 */
final class GitHubAppConfig
{
    private function __construct(
        private readonly bool $enabled,
        private readonly string $appId,
        private readonly string $installationId,
        private readonly string $privateKeyPem
    ) {
    }

    /**
     * @param array<string,mixed> $raw
     */
    public static function fromArray(array $raw): ?self
    {
        $appId = trim((string)($raw['app_id'] ?? ''));
        $installationId = trim((string)($raw['installation_id'] ?? ''));
        $privateKeyPem = self::normalizePem((string)($raw['private_key_pem'] ?? ''));
        $enabled = filter_var($raw['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($appId === '' && $installationId === '' && $privateKeyPem === '' && !$enabled) {
            return null;
        }

        if ($appId === '' || $installationId === '' || $privateKeyPem === '') {
            throw new InvalidArgumentException('Configurazione GitHub App incompleta.');
        }
        if (!ctype_digit($appId) || (int)$appId <= 0) {
            throw new InvalidArgumentException('App ID GitHub non valido.');
        }
        if (!ctype_digit($installationId) || (int)$installationId <= 0) {
            throw new InvalidArgumentException('Installation ID GitHub non valido.');
        }
        if (!str_contains($privateKeyPem, 'PRIVATE KEY')) {
            throw new InvalidArgumentException('La chiave privata GitHub App non è una PEM valida.');
        }

        $privateKey = openssl_pkey_get_private($privateKeyPem);
        if ($privateKey === false) {
            throw new InvalidArgumentException('La chiave privata GitHub App non può essere letta.');
        }
        $details = openssl_pkey_get_details($privateKey);
        if (!is_array($details) || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_RSA) {
            throw new InvalidArgumentException('La chiave privata GitHub App deve essere RSA.');
        }

        return new self($enabled, $appId, $installationId, $privateKeyPem);
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function appId(): string
    {
        return $this->appId;
    }

    public function installationId(): string
    {
        return $this->installationId;
    }

    public function privateKeyPem(): string
    {
        return $this->privateKeyPem;
    }

    /**
     * Dati sicuri da usare per stato UI o diagnostica.
     * @return array{enabled:bool,app_id:string,installation_id:string,private_key_configured:bool}
     */
    public function redacted(): array
    {
        return [
            'enabled' => $this->enabled,
            'app_id' => $this->appId,
            'installation_id' => $this->installationId,
            'private_key_configured' => $this->privateKeyPem !== '',
        ];
    }

    private static function normalizePem(string $pem): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $pem));
    }
}
