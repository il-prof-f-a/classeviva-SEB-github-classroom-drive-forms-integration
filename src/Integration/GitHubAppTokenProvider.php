<?php

declare(strict_types=1);

namespace App\Integration;

use App\Core\GitHubAppConfig;
use Firebase\JWT\JWT;
use RuntimeException;
use Throwable;

/**
 * Genera un token temporaneo per una GitHub App installation.
 * Il trasporto è iniettabile così i test non devono chiamare GitHub.
 */
final class GitHubAppTokenProvider
{
    /** @var callable(string,string,array<string,string>,?string):array{status:int,body:string} */
    private $transport;

    /** @var callable():int */
    private $clock;

    /**
     * @param callable(string,string,array<string,string>,?string):array{status:int,body:string}|null $transport
     * @param callable():int|null $clock
     */
    public function __construct(?callable $transport = null, ?callable $clock = null)
    {
        $this->transport = $transport ?? [$this, 'sendHttpRequest'];
        $this->clock = $clock ?? static fn(): int => time();
    }

    /**
     * @return array{token:string,expires_at:string,permissions:array<string,mixed>}
     */
    public function createInstallationToken(GitHubAppConfig $config, ?string $organization = null): array
    {
        if (!$config->isEnabled()) {
            throw new RuntimeException('GitHub App disabilitata.');
        }

        $now = (int)($this->clock)();
        try {
            $jwt = JWT::encode([
                'iat' => $now - 60,
                'exp' => $now + 540,
                'iss' => $config->appId(),
            ], $config->privateKeyPem(), 'RS256');
        } catch (Throwable $e) {
            throw new RuntimeException('Impossibile firmare il JWT della GitHub App.', 0, $e);
        }

        $headers = [
            'Authorization' => 'Bearer ' . $jwt,
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
            'User-Agent' => 'Sistema-UDA-PHP',
        ];
        if ($organization !== null) {
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9-]{0,38}$/D', $organization) !== 1) {
                throw new RuntimeException('Organizzazione GitHub non valida.');
            }
            $organizationUrl = 'https://api.github.com/orgs/' . rawurlencode($organization) . '/installation';
            $installation = ($this->transport)('GET', $organizationUrl, $headers, null);
            $installationData = json_decode((string)($installation['body'] ?? ''), true);
            if ((int)($installation['status'] ?? 0) !== 200
                || (string)($installationData['id'] ?? '') !== $config->installationId()
                || !empty($installationData['suspended_at'])) {
                throw new RuntimeException('La GitHub App configurata non è attiva nell’organizzazione selezionata.');
            }
        }

        $url = 'https://api.github.com/app/installations/'
            . rawurlencode($config->installationId())
            . '/access_tokens';
        $response = ($this->transport)('POST', $url, $headers, null);

        $status = (int)($response['status'] ?? 0);
        $payload = json_decode((string)($response['body'] ?? ''), true);
        if ($status < 200 || $status >= 300) {
            $message = is_array($payload) ? trim((string)($payload['message'] ?? '')) : '';
            throw new RuntimeException('GitHub App token non ottenibile: ' . ($message !== '' ? $message : 'risposta HTTP non valida.'));
        }
        if (!is_array($payload)) {
            throw new RuntimeException('Risposta GitHub App non valida.');
        }

        $token = trim((string)($payload['token'] ?? ''));
        if ($token === '') {
            throw new RuntimeException('Risposta GitHub App priva del token di installazione.');
        }

        return [
            'token' => $token,
            'expires_at' => trim((string)($payload['expires_at'] ?? '')),
            'permissions' => is_array($payload['permissions'] ?? null) ? $payload['permissions'] : [],
        ];
    }

    /**
     * @param array<string,string> $headers
     * @return array{status:int,body:string}
     */
    private function sendHttpRequest(string $method, string $url, array $headers, ?string $body): array
    {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException('Impossibile inizializzare la richiesta GitHub App.');
        }
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => array_map(
                static fn(string $name, string $value): string => $name . ': ' . $value,
                array_keys($headers),
                array_values($headers)
            ),
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }

        $responseBody = curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $curlError = curl_error($handle);
        curl_close($handle);
        if ($responseBody === false || $curlError !== '') {
            throw new RuntimeException('Richiesta GitHub App non completata.');
        }

        return ['status' => $status, 'body' => (string)$responseBody];
    }
}
