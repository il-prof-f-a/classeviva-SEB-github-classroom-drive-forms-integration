<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', $root);
}
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $path = $root . '/src/'
        . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

use App\Core\Database\DatabaseFactory;
use App\Core\Database\SchemaMigrationRunner;
use App\Core\GitHubCollaboratorRepository;

$relativeDb = 'storage/temp/github-collaborators-' . bin2hex(random_bytes(6)) . '.db';
$absoluteDb = $root . '/' . $relativeDb;
$failures = [];

try {
    $adapter = DatabaseFactory::create([
        'database' => ['type' => 'sqlite', 'sqlite' => ['file' => $relativeDb]],
    ]);
    (new SchemaMigrationRunner($adapter))->migrate();

    $teacherA = new GitHubCollaboratorRepository($adapter, 'USR_A');
    $teacherB = new GitHubCollaboratorRepository($adapter, 'USR_B');

    $saved = $teacherA->remember('  CoDocente_1  ');
    if (($saved['username'] ?? '') !== 'codocente_1') {
        $failures[] = 'username collaboratore non normalizzato';
    }
    if ($teacherA->remember('codocente_1')['id_collaboratore'] !== ($saved['id_collaboratore'] ?? '')) {
        $failures[] = 'lo stesso collaboratore è stato duplicato nello storico';
    }
    $teacherA->remember('altro-docente');

    $history = $teacherA->listForUser();
    if (count($history) !== 2) {
        $failures[] = 'storico collaboratori incompleto';
    }
    if ($teacherB->listForUser() !== []) {
        $failures[] = 'storico collaboratori visibile a un altro utente';
    }
    if (!$teacherA->forget('codocente_1') || count($teacherA->listForUser()) !== 1) {
        $failures[] = 'rimozione dallo storico fallita';
    }
    if ($teacherB->forget('altro-docente')) {
        $failures[] = 'un utente ha rimosso lo storico di un altro utente';
    }
    try {
        $teacherA->remember('nome con spazi');
        $failures[] = 'username GitHub non valido accettato';
    } catch (InvalidArgumentException) {
        // expected
    }
} catch (Throwable $exception) {
    $failures[] = 'errore inatteso: ' . $exception->getMessage();
} finally {
    @unlink($absoluteDb);
    @unlink($absoluteDb . '-wal');
    @unlink($absoluteDb . '-shm');
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: storico collaboratori GitHub isolato per docente.\n");
