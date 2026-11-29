<?php

/*
 * The "code hash" of a PHP file: SHA-256 over its token stream with comments and whitespace removed
 * and the engine namespace written as one fixed name. Two files with the same code hash run the same
 * code, whatever their comments say. Used to prove src/Engine/ is the engine of the reviewed upstream
 * tag (tests/Unit/EngineProvenanceTest.php pins the upstream code hashes; SOURCE-MANIFEST.txt lists them).
 *
 *   php tools/provenance/code-hash.php <file.php> [...]     prints "{code hash}  {file}" per file
 */

function verity_code_hash(string $source): string
{
    $out = [];
    foreach (token_get_all($source) as $t) {
        if (is_array($t)) {
            if (in_array($t[0], [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE], true)) {
                continue;
            }
            $text = $t[1];
        } else {
            $text = $t;
        }
        $out[] = $text;
    }
    $code = implode(' ', $out);
    // The only intended difference: the namespace the engine lives in.
    $code = str_replace(['namespace App\Verity ;', 'namespace RaffleLabs\Verity\Engine ;'], 'namespace VERITY_ENGINE ;', $code);

    return hash('sha256', $code);
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === realpath(__FILE__)) {
    foreach (array_slice($argv, 1) as $f) {
        echo verity_code_hash((string) file_get_contents($f)).'  '.basename($f)."\n";
    }
}
