<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Database\DatabaseAdapterInterface;
use InvalidArgumentException;

/**
 * Storico degli username GitHub scelti da un docente.
 *
 * Lo storico è solo un aiuto alla compilazione: non rappresenta né revoca
 * l'accesso ai repository già creati.
 */
final class GitHubCollaboratorRepository
{
    private const TABLE = 'GITHUB_COLLABORATORS';

    public function __construct(
        private readonly DatabaseAdapterInterface $db,
        private readonly string $userId
    ) {
        if (trim($this->userId) === '') {
            throw new InvalidArgumentException('Utente proprietario dello storico mancante.');
        }
    }

    /** @return list<array<string,mixed>> */
    public function listForUser(): array
    {
        $rows = $this->db->findWhere(self::TABLE, ['id_utente' => $this->userId]);
        usort($rows, static function (array $left, array $right): int {
            $dateCompare = strcmp(
                (string)($right['ultima_utilizzazione'] ?? ''),
                (string)($left['ultima_utilizzazione'] ?? '')
            );
            if ($dateCompare !== 0) {
                return $dateCompare;
            }
            return strcasecmp((string)($left['username'] ?? ''), (string)($right['username'] ?? ''));
        });

        return array_values(array_map(
            static fn(array $row): array => [
                'id_collaboratore' => (string)($row['id_collaboratore'] ?? ''),
                'username' => (string)($row['username'] ?? ''),
                'data_creazione' => (string)($row['data_creazione'] ?? ''),
                'ultima_utilizzazione' => (string)($row['ultima_utilizzazione'] ?? ''),
                'id_utente' => (string)($row['id_utente'] ?? ''),
            ],
            $rows
        ));
    }

    /** @return array<string,mixed> */
    public function remember(string $username): array
    {
        $normalized = self::normalizeUsername($username);
        if ($normalized === null) {
            throw new InvalidArgumentException('Username GitHub collaboratore non valido.');
        }

        $now = date('Y-m-d H:i:s');
        foreach ($this->db->findWhere(self::TABLE, ['id_utente' => $this->userId]) as $row) {
            $stored = self::normalizeUsername((string)($row['username'] ?? ''));
            if ($stored !== $normalized) {
                continue;
            }
            $id = (string)($row['id_collaboratore'] ?? '');
            if ($id === '') {
                continue;
            }
            $this->db->updateRow(self::TABLE, 'id_collaboratore', $id, [
                'username' => $normalized,
                'ultima_utilizzazione' => $now,
            ]);
            return [
                'id_collaboratore' => $id,
                'username' => $normalized,
                'data_creazione' => (string)($row['data_creazione'] ?? $now),
                'ultima_utilizzazione' => $now,
                'id_utente' => $this->userId,
            ];
        }

        $record = [
            'id_collaboratore' => 'GHCOL_' . bin2hex(random_bytes(10)),
            'username' => $normalized,
            'data_creazione' => $now,
            'ultima_utilizzazione' => $now,
            'id_utente' => $this->userId,
        ];
        $this->db->insertRow(self::TABLE, $record);
        return $record;
    }

    public function forget(string $username): bool
    {
        $normalized = self::normalizeUsername($username);
        if ($normalized === null) {
            return false;
        }
        foreach ($this->db->findWhere(self::TABLE, ['id_utente' => $this->userId]) as $row) {
            if (self::normalizeUsername((string)($row['username'] ?? '')) !== $normalized) {
                continue;
            }
            $id = (string)($row['id_collaboratore'] ?? '');
            return $id !== '' && $this->db->deleteRow(self::TABLE, $id, 'id_collaboratore');
        }
        return false;
    }

    public static function normalizeUsername(string $username): ?string
    {
        $normalized = GitHubAssignmentEditorService::normalizeUsername($username);
        return $normalized === null ? null : strtolower($normalized);
    }

    /** @return list<string> */
    public static function normalizeList(mixed $raw): array
    {
        $values = is_array($raw) ? $raw : ($raw === null ? [] : [$raw]);
        $normalized = [];
        foreach ($values as $value) {
            $username = self::normalizeUsername((string)$value);
            if ($username === null) {
                throw new InvalidArgumentException('Uno degli username GitHub collaboratori non è valido.');
            }
            if (!in_array($username, $normalized, true)) {
                $normalized[] = $username;
            }
        }
        return $normalized;
    }
}
