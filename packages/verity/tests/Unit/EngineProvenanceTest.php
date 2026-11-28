<?php

namespace RaffleLabs\Verity\Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../tools/provenance/code-hash.php';

/**
 * src/Engine/ is the engine of the reviewed upstream release, code for code. Each file's "code hash"
 * (tools/provenance/code-hash.php: its tokens without comments or whitespace, the namespace normalised)
 * is pinned here to the value computed from the upstream tag Verityv3 (commit 746fb3f4a09a…). Only
 * comments and the namespace were changed when the engine was extracted, so any change to executable
 * code fails this test. VERITY-1 and VERITY-2 are frozen for good; a change to VERITY-3's outputs is a
 * new spec version (VERITY-4), never an edit here.
 */
class EngineProvenanceTest extends TestCase
{
    public const UPSTREAM_TAG = 'Verityv3';

    public const UPSTREAM_COMMIT = '746fb3f4a09ae1219721d1c589fb4e48e916a4ac';

    public const CODE_SHA256 = [
        'AuditChain.php' => '9145e7693b05cd058c49a6090c23995505164e65a4c1bbb4125b26c2a2e81540',
        'Drand.php' => '5a90355f5d5a94b9f4620b133766f3c1456c3ff60486f10eb65b71364d4b6094',
        'DrawEngine.php' => '81d24360fe7901a8ff4d9fc91164ad5dfa135ffb384ce9f19201af096573fa3d',
        'EntrySnapshot.php' => '429000cbffdc2993f0f8ed622961327d6c7b6de9f61e4e34248d1c13c71c0f73',
        'HmacDrbg.php' => '0d909703ca42409cb71eb1ab1eb9f018c0e7e164a82667e555704b6ee8f68000',
        'InstantWinAllocator.php' => '3462a2f1db9b059358f487e8e1d11c17cff7934041b0a5ddf7475eecf59111b4',
        'Picker.php' => 'fbda95dc3e940469b1c3e41bf6929f4ca54861ac117f699c58a9739541862cce',
        'RedrawR2.php' => 'c1fb08573981e8beaa948db47d351f53ee538e2588540a31bb40a705c334b3c5',
        'Sampler.php' => '2512e9577f7038974440ae13a48c2c91dbbe083bc4437de1cdc2596730bcbc81',
        'Specs.php' => '41979d3d8e207cf08b7601644b472fc00629285c16a2310139e850fab9a49e06',
        'Verity.php' => 'b48988543986eda17a22cdfc426ac7bc0fdd13a972a21eec9e3cc3ae578f7022',
        'VerityException.php' => '2d0817e9235e5a0d935344b8056f3281d8457826baecf19daa65fa2529f496e8',
        'VerityThree.php' => 'c4ea76b56ed2fc8c32c0be383ebde61af1f4d0cac649a692196afd950cd751c8',
        'VerityTwo.php' => '6b60c859db577859ddbfa96e4045bc021a4164ab429f40d447fca3c51123547a',
    ];

    public function test_the_engine_is_code_identical_to_the_upstream_release(): void
    {
        $files = array_map('basename', glob(__DIR__.'/../../src/Engine/*.php') ?: []);
        sort($files);
        $pinned = array_keys(self::CODE_SHA256);
        sort($pinned);
        $this->assertSame($pinned, $files, 'src/Engine/ has exactly the upstream engine files');
        foreach (self::CODE_SHA256 as $file => $sha) {
            $this->assertSame($sha, verity_code_hash((string) file_get_contents(__DIR__.'/../../src/Engine/'.$file)), "src/Engine/{$file}: code differs from ".self::UPSTREAM_TAG);
        }
    }

    public function test_the_frozen_vectors_cover_exactly_verity_1_and_2(): void
    {
        $doc = json_decode((string) file_get_contents(__DIR__.'/../../docs/verity/test-vectors.json'), true);
        $specs = array_values(array_unique(array_filter(array_map(fn ($c) => $c['spec'] ?? null, $doc['cases']))));
        sort($specs);
        $this->assertSame(['VERITY-1', 'VERITY-2'], $specs);
    }

    public function test_the_vector_files_are_the_upstream_files(): void
    {
        // SHA-256 of the files at the upstream tag: shared by the PHP, browser and Python suites, never edited.
        $this->assertSame(self::VECTORS['test-vectors.json'], hash_file('sha256', __DIR__.'/../../docs/verity/test-vectors.json'));
        $this->assertSame(self::VECTORS['test-vectors-v3.json'], hash_file('sha256', __DIR__.'/../../docs/verity/test-vectors-v3.json'));
        $this->assertSame(self::VECTORS['cavp-hmac-drbg-sha256.json'], hash_file('sha256', __DIR__.'/../Fixtures/cavp-hmac-drbg-sha256.json'));
    }

    public const VECTORS = [
        'test-vectors.json' => '7e1ccfa3652ec7edc0c7dfd866fa393d7d6f06e66e35020684db2234b81474fc',
        'test-vectors-v3.json' => 'c7e92603ec96c05e2c43255936558a6c9c417b2838001db100d538107351bcee',
        'cavp-hmac-drbg-sha256.json' => '464dabe04e2f8718662f4a98578d1b6ee41134afa07d8c6b729f1bbd446c9d35',
    ];
}
