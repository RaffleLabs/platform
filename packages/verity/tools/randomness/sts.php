<?php

/*
 * Runs the NIST SP 800-22 battery on part of a binary file.
 *   php tools/randomness/sts.php <file> <bits per sequence> <first sequence> <count> > out.json
 * Output: {"<test>": {"<variant>": [p, p, ...]}} — one p-value per sequence, in order.
 * Used in parallel by `php artisan verity:randomness-report`.
 */

require_once __DIR__.'/Nist.php';

use RaffleLabs\Verity\Tools\Randomness\Nist;

[, $file, $bits, $first, $count] = $argv;
$bits = (int) $bits;
$bytes = intdiv($bits, 8);
$fh = fopen($file, 'rb');
$out = [];
for ($s = (int) $first; $s < (int) $first + (int) $count; $s++) {
    fseek($fh, $s * $bytes);
    $raw = fread($fh, $bytes);
    $e = '';
    foreach (unpack('C*', $raw) as $byte) {
        $e .= str_pad(decbin($byte), 8, '0', STR_PAD_LEFT);
    }
    foreach (Nist::battery() as $test => $run) {
        foreach ($run($e) as $variant => $p) {
            $out[$test][(string) $variant][] = $p;
        }
    }
    fwrite(STDERR, '.');
}
echo json_encode($out);
