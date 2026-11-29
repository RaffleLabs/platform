<?php

/*
 * The PHP record verifier: re-runs published verification records with the engine's pure classes only.
 *
 *   php verifiers/php/verify.php <record.json | dir> [--no-bls]
 *
 * A folder: every <ref>.json in it (carried-in records are matched by ref). Exits 1 if any record fails.
 * Prints PASS / FAIL / WARN / SKIP / PENDING per check, like the Python verifier.
 */

use RaffleLabs\Verity\Verifier\RecordVerifier;

foreach ([__DIR__.'/../../vendor/autoload.php', __DIR__.'/../../../../autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;
        break;
    }
}

$args = array_slice((array) ($_SERVER['argv'] ?? []), 1);
$bls = ! in_array('--no-bls', $args, true);
$path = array_values(array_filter($args, fn ($a) => ! str_starts_with($a, '--')))[0] ?? null;
if ($path === null) {
    fwrite(STDERR, "usage: php verifiers/php/verify.php <record.json | dir> [--no-bls]\n");
    exit(2);
}
$files = is_dir($path) ? (glob(rtrim($path, '/\\').'/*.json') ?: []) : [$path];
$records = [];
foreach ($files as $f) {
    $doc = json_decode((string) file_get_contents($f), true);
    $doc = is_array($doc) ? ($doc['data'] ?? $doc) : null;
    if (is_array($doc) && isset($doc['competition'], $doc['verity'])) {
        $records[$doc['competition']['ref']] = [$f, $doc];
    }
}
$failed = 0;
foreach ($records as $ref => [$file, $doc]) {
    $rows = RecordVerifier::verify($doc, $bls, array_map(fn ($r) => $r[1], $records));
    echo "== {$ref} (".basename($file).")\n";
    foreach ($rows as [$status, $check, $detail]) {
        echo str_pad($status, 8).$check.($detail !== '' ? " — {$detail}" : '')."\n";
    }
    $failed += RecordVerifier::failed($rows) ? 1 : 0;
}
echo count($records).' record(s), '.$failed." failed\n";
exit($failed ? 1 : 0);
