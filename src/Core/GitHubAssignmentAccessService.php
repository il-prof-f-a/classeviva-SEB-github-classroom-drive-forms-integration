<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Risolve l'accesso GitHub al link pubblico di un assignment.
 *
 * Il servizio è volutamente privo di dipendenze esterne: l'identità GitHub
 * autenticata viene confrontata con i dati già salvati nella configurazione
 * dell'assignment. Gli account non riconosciuti restano nel flusso studente.
 */
final class GitHubAssignmentAccessService
{
    public const ROLE_MANAGER = 'manager';
    public const ROLE_COLLABORATOR = 'collaborator';

    /**
     * Verifica se il login GitHub è già registrato sulla riga accettata dello
     * studente. Un mapping persistito è più specifico del ruolo generale
     * dell'assignment: se lo stesso account compare accidentalmente anche tra
     * i responsabili, il link studenti deve comunque aprire la sua repository.
     *
     * @param array<string,mixed> $studentLink
     */
    public static function matchesAcceptedStudent(array $studentLink, string $githubLogin): bool
    {
        $storedLogin = self::normalizeLogin((string)($studentLink['github_username'] ?? ''));
        $login = self::normalizeLogin($githubLogin);
        return $storedLogin !== '' && $login !== '' && hash_equals($storedLogin, $login);
    }

    /**
     * @param array<string,mixed> $assignmentConfig
     */
    public static function resolveRole(string $githubLogin, array $assignmentConfig, ?string $githubUserId = null): ?string
    {
        $login = self::normalizeLogin($githubLogin);
        $userId = trim((string)$githubUserId);
        if ($login === '' && $userId === '') {
            return null;
        }

        $managerId = trim((string)($assignmentConfig['manager_id'] ?? ''));
        if ($userId !== '' && $managerId !== '' && hash_equals($managerId, $userId)) {
            return self::ROLE_MANAGER;
        }

        $managerLogin = self::normalizeLogin(
            (string)($assignmentConfig['manager_login'] ?? $assignmentConfig['teacher_login'] ?? '')
        );
        // Se è disponibile l'ID stabile, non ricadiamo sul login: GitHub
        // consente di riutilizzare uno username dopo una sua modifica.
        if ($managerId === '' && $managerLogin !== '' && $managerLogin === $login) {
            return self::ROLE_MANAGER;
        }

        $collaboratorIdMap = $assignmentConfig['collaborator_id_map'] ?? [];
        $normalizedCollaboratorIdMap = [];
        $ambiguousCollaboratorLogins = [];
        if (is_array($collaboratorIdMap)) {
            foreach ($collaboratorIdMap as $storedLogin => $storedId) {
                $normalizedStoredLogin = self::normalizeLogin((string)$storedLogin);
                $normalizedStoredId = trim((string)$storedId);
                if ($normalizedStoredLogin === '' || $normalizedStoredId === '') {
                    continue;
                }
                if (isset($normalizedCollaboratorIdMap[$normalizedStoredLogin])
                    && $normalizedCollaboratorIdMap[$normalizedStoredLogin] !== $normalizedStoredId) {
                    // Due chiavi legacy che differiscono solo per maiuscole o
                    // spazi non devono autorizzare in modo ambiguo.
                    $ambiguousCollaboratorLogins[$normalizedStoredLogin] = true;
                    continue;
                }
                $normalizedCollaboratorIdMap[$normalizedStoredLogin] = $normalizedStoredId;
            }
        }
        if ($login !== '' && isset($ambiguousCollaboratorLogins[$login])) {
            return null;
        }
        if ($login !== '' && array_key_exists($login, $normalizedCollaboratorIdMap)) {
            $storedId = $normalizedCollaboratorIdMap[$login];
            if ($storedId !== '' && $userId !== '' && hash_equals($storedId, $userId)) {
                return self::ROLE_COLLABORATOR;
            }
            // Un login già associato a un ID non può autenticarsi con un
            // account diverso, anche se lo username è rimasto uguale.
            return null;
        }
        // Se lo username è cambiato, l'ID stabile nella mappa resta
        // sufficiente per riconoscere il co-docente. Questo è il caso
        // principale per cui la mappa è stata introdotta.
        if ($userId !== '') {
            foreach ($normalizedCollaboratorIdMap as $storedId) {
                if ($storedId !== '' && hash_equals($storedId, $userId)) {
                    return self::ROLE_COLLABORATOR;
                }
            }
        }

        $collaboratorIds = $assignmentConfig['collaborator_ids'] ?? [];
        if ($userId !== '' && is_array($collaboratorIds)) {
            foreach ($collaboratorIds as $collaboratorId) {
                $storedId = trim((string)$collaboratorId);
                if ($storedId !== '' && hash_equals($storedId, $userId)) {
                    return self::ROLE_COLLABORATOR;
                }
            }
        }

        $collaborators = $assignmentConfig['collaborators'] ?? [];
        if (!is_array($collaborators)) {
            return null;
        }
        // I login restano compatibili solo con assignment legacy che non
        // hanno ancora identità stabili. I nuovi assignment falliscono in
        // creazione se GitHub non riesce a risolvere tutti i co-docenti, così
        // non si autorizza mai un account diverso dal solo username salvato.
        if ($managerId !== '' || $collaboratorIds !== [] || $normalizedCollaboratorIdMap !== []) {
            return null;
        }
        foreach ($collaborators as $collaborator) {
            if (self::normalizeLogin((string)$collaborator) === $login) {
                return self::ROLE_COLLABORATOR;
            }
        }

        return null;
    }

    /**
     * Costruisce il link GitHub già mostrato come link docente nella lista test.
     * Restituisce null se la configurazione non è sufficientemente valida.
     *
     * GitHub non applica in modo affidabile l'operatore OR tra più qualificatori
     * `repo:` nella ricerca delle repository. Usiamo quindi il qualificatore
     * `org:` insieme al prefisso comune dell'assignment: tutte le repository
     * create dal batch condividono quel prefisso e il link non espone nomi
     * personali provenienti dalle singole repository.
     *
     * @param array<string,mixed> $assignmentConfig
     * @param list<string> $repositoryUrls
     */
    public static function teacherRepositoriesUrl(array $assignmentConfig, array $repositoryUrls = []): ?string
    {
        $org = trim((string)($assignmentConfig['org'] ?? ''));
        $prefix = trim((string)($assignmentConfig['repo_prefix'] ?? ''));
        if (!self::isSafeSlug($org, 100)) {
            return null;
        }

        // Per i pattern che variano completamente il nome (ad esempio il
        // solo {team} o il solo {studente}) il prefisso condiviso salvato in
        // configurazione non identifica le repository create. In quel caso
        // è preferibile aprire l'elenco dell'organizzazione piuttosto che
        // mostrare un filtro incompleto.
        $repositoryDataProvided = false;
        $prefixMatchesAllRepositories = true;
        $hasForeignRepositoryOwner = false;
        foreach ($repositoryUrls as $repositoryUrl) {
            if (!is_string($repositoryUrl) || trim($repositoryUrl) === '') {
                continue;
            }
            $repositoryDataProvided = true;
            $matches = [];
            if (preg_match(
                '#^https://github[.]com/([A-Za-z0-9_.-]{1,100})/([A-Za-z0-9_.-]{1,100})(?:[.]git)?/?$#i',
                trim($repositoryUrl),
                $matches
            ) !== 1) {
                $prefixMatchesAllRepositories = false;
                continue;
            }
            $repositoryOwner = (string)$matches[1];
            $repositoryName = (string)$matches[2];
            if (strcasecmp($repositoryOwner, $org) !== 0) {
                $hasForeignRepositoryOwner = true;
            }
            if (strcasecmp($repositoryOwner, $org) !== 0
                || $prefix === ''
                || !str_starts_with(strtolower($repositoryName), strtolower($prefix))) {
                $prefixMatchesAllRepositories = false;
            }
        }

        if ($repositoryDataProvided && !$prefixMatchesAllRepositories) {
            if ($hasForeignRepositoryOwner) {
                // Una repository legacy può essere stata spostata fuori
                // dall'org dell'assignment. Il dashboard GitHub dell'utente
                // autenticato include anche le repository personali o esterne
                // alle quali il docente/co-docente ha accesso.
                return 'https://github.com/repos';
            }
            return 'https://github.com/orgs/' . rawurlencode($org) . '/repositories?type=all';
        }

        if (!self::isSafeSlug($prefix, 100)) {
            return 'https://github.com/orgs/' . rawurlencode($org) . '/repositories?type=all';
        }

        return 'https://github.com/search?q='
            . urlencode("org:{$org} {$prefix} in:name")
            . '&type=repositories';
    }

    private static function normalizeLogin(string $login): string
    {
        $login = trim($login);
        if ($login === '' || !self::isSafeSlug($login, 39)) {
            return '';
        }
        return strtolower($login);
    }

    private static function isSafeSlug(string $value, int $maxLength): bool
    {
        return $value !== ''
            && strlen($value) <= $maxLength
            && preg_match('/^[A-Za-z0-9_.-]+$/', $value) === 1;
    }
}
