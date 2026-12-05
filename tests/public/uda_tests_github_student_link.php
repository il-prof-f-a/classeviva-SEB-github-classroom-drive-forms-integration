<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$source = file_get_contents($root . '/public/uda_tests.php') ?: '';
$failures = [];

if (!str_contains($source, "app_url('public/accept_assignment.php')")) {
    $failures[] = 'la lista UDA non rigenera il router del link studenti GitHub';
}
if (!str_contains($source, "\$ghCfg['slug']")) {
    $failures[] = 'la lista UDA non usa lo slug salvato dell\'assignment GitHub';
}
if (!str_contains($source, "\$urlStudenti = app_url('public/accept_assignment.php')")) {
    $failures[] = 'il link studenti GitHub può restare quello docente persistito';
}
if (!str_contains($source, 'teacherRepositoriesUrl(')) {
    $failures[] = 'il link docente GitHub non viene mantenuto separato';
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "PASS: link studenti GitHub rigenerato tramite router di ruolo.\n");
