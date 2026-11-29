<?php

// Byte-identity check helper: the raw stream of src/Engine/HmacDrbg.php (the PHP
// engine), as repeated generate($chunk) calls, printed as the SHA-256 of the
// first $bytes bytes (or written raw with --out). Compared with drbg_stream.exe
// by scripts/verity-evidence.sh (stage parity).
//
//   php php-drbg-stream.php <entropy hex> <nonce hex> <personalisation text> <chunk> <bytes> [--out file]

require __DIR__.'/../../vendor/autoload.php';

use RaffleLabs\Verity\Engine\HmacDrbg;

[$entropy, $nonce, $pers, $chunk, $bytes] = [hex2bin($argv[1]), hex2bin($argv[2]), $argv[3], (int) $argv[4], (int) $argv[5]];
$out = null;
if (($argv[6] ?? null) === '--out') {
    $out = fopen($argv[7], 'wb');
}

$drbg = new HmacDrbg($entropy, $nonce, $pers);
$ctx = hash_init('sha256');
$buffer = '';
for ($done = 0; $done < $bytes; $done += $n) {
    $n = min($chunk, $bytes - $done);
    // A short last request would be a different Generate call from the C side's
    // full one followed by truncation, so callers pass multiples of $chunk.
    $buffer .= $drbg->generate($n);
    if (strlen($buffer) >= 1 << 20) {
        hash_update($ctx, $buffer);
        $out && fwrite($out, $buffer);
        $buffer = '';
    }
}
hash_update($ctx, $buffer);
$out && fwrite($out, $buffer) && fclose($out);
echo hash_final($ctx), "\n";
