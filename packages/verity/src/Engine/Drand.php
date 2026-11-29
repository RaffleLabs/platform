<?php

namespace RaffleLabs\Verity\Engine;

use GMP;

/**
 * drand "quicknet" beacon check (mirrored in resources/js/drand.js).
 *
 * A quicknet round is a BLS signature (scheme bls-unchained-g1-rfc9380) on
 * SHA-256(round as 8-byte big-endian), made by the League of Entropy network.
 * The round's randomness is SHA-256(signature). Checking the signature against
 * the network's public key means we never trust the relay that served it.
 *
 * Signatures are on G1, the public key on G2. Valid iff e(sig, g2) = e(H(m), pk),
 * checked as e(sig, -g2) · e(H(m), pk) = 1 with one final exponentiation.
 * Needs ext-gmp. Speed is not a goal (well under a second per round).
 */
final class Drand
{
    public const CHAIN_HASH = '52db9ba70e0cc0f6eaf7803dd07447a1f5477735fd3f661792ba94600c84e971';

    public const PUBLIC_KEY = '83cf0f2896adee7eb8b5f01fcad3912212c437e0073e911fb90022d3e760183c8c4b450b6a0a6c3ac6a5776a2d1064510d1fec758c921cc22b0e17e63aaf4bcb5ed66304de9cf809bd274ca73bab4af5a6e9c76a4bc09e76eae8991ef5ece45a';

    public const GENESIS_TIME = 1692803367;

    public const PERIOD = 3;

    public const DST = 'BLS_SIG_BLS12381G1_XMD:SHA-256_SSWU_RO_NUL_';

    private const P_HEX = '1a0111ea397fe69a4b1ba7b6434bacd764774b84f38512bf6730d2a0f6b0f6241eabfffeb153ffffb9feffffffffaaab';

    private const R_HEX = '73eda753299d7d483339d80809a1d80553bda402fffe5bfeffffffff00000001';

    private const X_ABS = '0xd201000000010000';  // |x|, the BLS12-381 parameter (x is negative)

    private const H_EFF = '0xd201000000010001';  // G1 cofactor clearing (RFC 9380 §8.8.1)

    private const G2_GEN = [
        ['024aa2b2f08f0a91260805272dc51051c6e47ad4fa403b02b4510b647ae3d1770bac0326a805bbefd48056c8c121bdb8', '13e02b6052719f607dacd3a088274f65596bd0d09920b61ab5da61bbdc7f5049334cf11213945d57e5ac7d055d042b7e'],
        ['0ce5d527727d6e118cc9cdc6da2e351aadfd9baa8cbdd3a76d429a695160d12c923ac9cc3baca289e193548608b82801', '0606c4a02ea734cc32acd2b02bc28b99cb3e287e85a763af267492ab572e99ab3f370d275cec1da1aaa9075ff05f79be'],
    ];

    private const SSWU_A = '144698a3b8e9433d693a02c96d4982b0ea985383ee66a8d8e8981aefd881ac98936f8da0e0f97f5cf428082d584c1d';

    private const SSWU_B = '12e2908d11688030018b12e8753eee3b2016c1f0f24f4070a0b9c14fcef35ef55a23215a316ceaa5d1cc48e98e172be0';

    /** 11-isogeny E' → E (RFC 9380 Appendix E.2): x num, x den, y num, y den; lowest degree first. */
    private const ISO = [
        ['11a05f2b1e833340b809101dd99815856b303e88a2d7005ff2627b56cdb4e2c85610c2d5f2e62d6eaeac1662734649b7', '17294ed3e943ab2f0588bab22147a81c7c17e75b2f6a8417f565e33c70d1e86b4838f2a6f318c356e834eef1b3cb83bb', 'd54005db97678ec1d1048c5d10a9a1bce032473295983e56878e501ec68e25c958c3e3d2a09729fe0179f9dac9edcb0', '1778e7166fcc6db74e0609d307e55412d7f5e4656a8dbf25f1b33289f1b330835336e25ce3107193c5b388641d9b6861', 'e99726a3199f4436642b4b3e4118e5499db995a1257fb3f086eeb65982fac18985a286f301e77c451154ce9ac8895d9', '1630c3250d7313ff01d1201bf7a74ab5db3cb17dd952799b9ed3ab9097e68f90a0870d2dcae73d19cd13c1c66f652983', 'd6ed6553fe44d296a3726c38ae652bfb11586264f0f8ce19008e218f9c86b2a8da25128c1052ecaddd7f225a139ed84', '17b81e7701abdbe2e8743884d1117e53356de5ab275b4db1a682c62ef0f2753339b7c8f8c8f475af9ccb5618e3f0c88e', '80d3cf1f9a78fc47b90b33563be990dc43b756ce79f5574a2c596c928c5d1de4fa295f296b74e956d71986a8497e317', '169b1f8e1bcfa7c42e0c37515d138f22dd2ecb803a0c5c99676314baf4bb1b7fa3190b2edc0327797f241067be390c9e', '10321da079ce07e272d8ec09d2565b0dfa7dccdde6787f96d50af36003b14866f69b771f8c285decca67df3f1605fb7b', '6e08c248e260e70bd1e962381edee3d31d79d7e22c837bc23c0bf1bc24c6b68c24b1b80b64d391fa9c8ba2e8ba2d229'],
        ['8ca8d548cff19ae18b2e62f4bd3fa6f01d5ef4ba35b48ba9c9588617fc8ac62b558d681be343df8993cf9fa40d21b1c', '12561a5deb559c4348b4711298e536367041e8ca0cf0800c0126c2588c48bf5713daa8846cb026e9e5c8276ec82b3bff', 'b2962fe57a3225e8137e629bff2991f6f89416f5a718cd1fca64e00b11aceacd6a3d0967c94fedcfcc239ba5cb83e19', '3425581a58ae2fec83aafef7c40eb545b08243f16b1655154cca8abc28d6fd04976d5243eecf5c4130de8938dc62cd8', '13a8e162022914a80a6f1d5f43e7a07dffdfc759a12062bb8d6b44e833b306da9bd29ba81f35781d539d395b3532a21e', 'e7355f8e4e667b955390f7f0506c6e9395735e9ce9cad4d0a43bcef24b8982f7400d24bc4228f11c02df9a29f6304a5', '772caacf16936190f3e0c63e0596721570f5799af53a1894e2e073062aede9cea73b3538f0de06cec2574496ee84a3a', '14a7ac2a9d64a8b230b3f5b074cf01996e7f63c21bca68a81996e1cdf9822c580fa5b9489d11e2d311f7d99bbdcc5a5e', 'a10ecf6ada54f825e920b3dafc7a3cce07f8d1d7161366b74100da67f39883503826692abba43704776ec3a79a1d641', '95fc13ab9e92ad4476d6e3eb3a56680f682b4ee96f7d03776df533978f31c1593174e4b4b7865002d6384d168ecdd0a', '1'],
        ['90d97c81ba24ee0259d1f094980dcfa11ad138e48a869522b52af6c956543d3cd0c7aee9b3ba3c2be9845719707bb33', '134996a104ee5811d51036d776fb46831223e96c254f383d0f906343eb67ad34d6c56711962fa8bfe097e75a2e41c696', 'cc786baa966e66f4a384c86a3b49942552e2d658a31ce2c344be4b91400da7d26d521628b00523b8dfe240c72de1f6', '1f86376e8981c217898751ad8746757d42aa7b90eeb791c09e4a3ec03251cf9de405aba9ec61deca6355c77b0e5f4cb', '8cc03fdefe0ff135caf4fe2a21529c4195536fbe3ce50b879833fd221351adc2ee7f8dc099040a841b6daecf2e8fedb', '16603fca40634b6a2211e11db8f0a6a074a7d0d4afadb7bd76505c3d3ad5544e203f6326c95a807299b23ab13633a5f0', '4ab0b9bcfac1bbcb2c977d027796b3ce75bb8ca2be184cb5231413c4d634f3747a87ac2460f415ec961f8855fe9d6f2', '987c8d5333ab86fde9926bd2ca6c674170a05bfe3bdd81ffd038da6c26c842642f64550fedfe935a15e4ca31870fb29', '9fc4018bd96684be88c9e221e4da1bb8f3abd16679dc26c1e8b6e6a1f20cabe69d65201c78607a360370e577bdba587', 'e1bba7a1186bdb5223abde7ada14a23c42a0ca7915af6fe06985e7ed1e4d43b9b3f7055dd4eba6f2bafaaebca731c30', '19713e47937cd1be0dfd0b8f1d43fb93cd2fcbcb6caf493fd1183e416389e61031bf3a5cce3fbafce813711ad011c132', '18b46a908f36f6deb918c143fed2edcc523559b8aaf0c2462e6bfe7f911f643249d9cdf41b44d606ce07c8a4d0074d8e', 'b182cac101b9399d155096004f53f447aa7b12a3426b08ec02710e807b4633f06c851c1919211f20d4c04f00b971ef8', '245a394ad1eca9b72fc00ae7be315dc757b3b080d4c158013e6632d3c40659cc6cf90ad1c232a6442d9d3f5db980133', '5c129645e44cf1102a159f748c4a3fc5e673d81d7e86568d9ab0f5d396a7ce46ba1049b6579afb7866b1e715475224b', '15e6be4e990f03ce4ea50b3b42df2eb5cb181d8f84965a3957add4fa95af01b2b665027efec01c7704b456be69c8b604'],
        ['16112c4c3a9c98b252181140fad0eae9601a6de578980be6eec3232b5be72e7a07f3688ef60c206d01479253b03663c1', '1962d75c2381201e1a0cbd6c43c348b885c84ff731c4d59ca4a10356f453e01f78a4260763529e3532f6102c2e49a03d', '58df3306640da276faaae7d6e8eb15778c4855551ae7f310c35a5dd279cd2eca6757cd636f96f891e2538b53dbf67f2', '16b7d288798e5395f20d23bf89edb4d1d115c5dbddbcd30e123da489e726af41727364f2c28297ada8d26d98445f5416', 'be0e079545f43e4b00cc912f8228ddcc6d19c9f0f69bbb0542eda0fc9dec916a20b15dc0fd2ededda39142311a5001d', '8d9e5297186db2d9fb266eaac783182b70152c65550d881c5ecd87b6f0f5a6449f38db9dfa9cce202c6477faaf9b7ac', '166007c08a99db2fc3ba8734ace9824b5eecfdfa8d0cf8ef5dd365bc400a0051d5fa9c01a58b1fb93d1a1399126a775c', '16a3ef08be3ea7ea03bcddfabba6ff6ee5a4375efa1f4fd7feb34fd206357132b920f5b00801dee460ee415a15812ed9', '1866c8ed336c61231a1be54fd1d74cc4f9fb0ce4c6af5920abc5750c4bf39b4852cfe2f7bb9248836b233d9d55535d4a', '167a55cda70a6e1cea820597d94a84903216f763e13d87bb5308592e7ea7d4fbc7385ea3d529b35e346ef48bb8913f55', '4d2f259eea405bd48f010a01ad2911d9c6dd039bb61a6290e591b36e636a5c871a5c29f4f83060400f8b49cba8f6aa8', 'accbb67481d033ff5852c1e48c50c477f94ff8aefce42d28c0f9a88cea7913516f968986f7ebbea9684b529e2561092', 'ad6b9514c767fe3c3613144b45f1496543346d98adf02267d5ceef9a00d9b8693000763e3b90ac11e99b138573345cc', '2660400eb2e4f3b628bdd0d53cd76f2bf565b94e72927c1cb748df27942480e420517bd8714cc80d1fadc1326ed06f7', 'e0fa1d816ddc03e6b24255e0d7819c171c40f65e273b853324efcd6356caa205ca2f570f13497804415473a1d634b8f', '1'],
    ];

    private static ?GMP $p = null;

    private static GMP $r;

    private static GMP $half;

    /** w⁻¹ and w⁻³ in Fp12: the untwist E'(Fp2) → E(Fp12) is (x, y) ↦ (x·w⁻², y·w⁻³). */
    private static array $w1;

    private static array $w3;

    public static function available(): bool
    {
        return extension_loaded('gmp');
    }

    /** Unix time at which a quicknet round is published. */
    public static function roundTime(int $round): int
    {
        return self::GENESIS_TIME + ($round - 1) * self::PERIOD;
    }

    /** The first round published at or after this Unix time. */
    public static function roundAt(int $time): int
    {
        return max(1, (int) ceil(($time - self::GENESIS_TIME) / self::PERIOD) + 1);
    }

    /** The message a quicknet round signs: SHA-256 of the round number as 8 bytes, big-endian. */
    public static function roundMessage(int $round): string
    {
        return hash('sha256', pack('J', $round), true);
    }

    /**
     * Full check of one quicknet round as served by any relay: the signature is
     * valid for that round under the quicknet key, and randomness = SHA-256(signature).
     *
     * @return array{valid:bool, reason:?string}
     */
    public static function verifyRound(int $round, string $randomness, string $signature, string $publicKey = self::PUBLIC_KEY): array
    {
        if ($round < 1) {
            return ['valid' => false, 'reason' => 'Bad round number.'];
        }
        if (! preg_match('/^[0-9a-f]{96}$/', $signature)) {
            return ['valid' => false, 'reason' => 'Bad signature encoding.'];
        }
        if (! hash_equals(hash('sha256', hex2bin($signature)), $randomness)) {
            return ['valid' => false, 'reason' => 'Randomness is not the hash of the signature.'];
        }
        if (! self::verifyG1Signature($signature, self::roundMessage($round), $publicKey)) {
            return ['valid' => false, 'reason' => 'Signature does not verify against the drand quicknet key.'];
        }

        return ['valid' => true, 'reason' => null];
    }

    public static function verifyG1Signature(string $signatureHex, string $message, string $publicKeyHex): bool
    {
        self::init();
        $sig = self::decodeG1($signatureHex);
        $pk = self::decodeG2($publicKeyHex);
        if (! $sig || ! $pk) {
            return false;
        }
        if (self::g1Mul($sig, self::$r) !== null) {
            return false; // not in the prime-order subgroup
        }
        $h = self::hashToG1($message);
        $gen = self::g2Gen();
        $negGen = [$gen[0], self::f2neg($gen[1])];

        return self::pairingProductIsOne([[$sig, $negGen], [$h, $pk]]);
    }

    // ---- setup

    private static function init(): void
    {
        if (self::$p !== null) {
            return;
        }
        if (! self::available()) {
            throw new VerityException('Checking drand signatures needs the PHP gmp extension.');
        }
        self::$p = gmp_init(self::P_HEX, 16);
        self::$r = gmp_init(self::R_HEX, 16);
        self::$half = (self::$p - 1) / 2;
        $w = [self::f6zero(), self::f6one()];
        self::$w1 = self::f12inv($w);
        self::$w3 = self::f12mul(self::f12mul(self::$w1, self::$w1), self::$w1);
    }

    private static function g2Gen(): array
    {
        $g = self::G2_GEN;

        return [[gmp_init($g[0][0], 16), gmp_init($g[0][1], 16)], [gmp_init($g[1][0], 16), gmp_init($g[1][1], 16)]];
    }

    // ---- Fp

    private static function md(GMP|int $a): GMP
    {
        return gmp_mod($a, self::$p); // always non-negative
    }

    private static function finv(GMP $a): GMP
    {
        $i = gmp_invert(self::md($a), self::$p);
        if ($i === false) {
            throw new VerityException('Inverse of zero.');
        }

        return $i;
    }

    private static function isSquare(GMP $a): bool
    {
        $a = self::md($a);

        return gmp_cmp($a, 0) === 0 || gmp_cmp(gmp_powm($a, self::$half, self::$p), 1) === 0;
    }

    private static function fsqrt(GMP $a): ?GMP
    {
        $a = self::md($a);
        $y = gmp_powm($a, (self::$p + 1) / 4, self::$p);

        return gmp_cmp(self::md($y * $y), $a) === 0 ? $y : null;
    }

    // ---- Fp2 = Fp[u]/(u² + 1), as [c0, c1]

    private static function f2(GMP|int $a, GMP|int $b): array
    {
        return [self::md($a), self::md($b)];
    }

    private static function f2add(array $a, array $b): array
    {
        return self::f2($a[0] + $b[0], $a[1] + $b[1]);
    }

    private static function f2sub(array $a, array $b): array
    {
        return self::f2($a[0] - $b[0], $a[1] - $b[1]);
    }

    private static function f2neg(array $a): array
    {
        return self::f2(-$a[0], -$a[1]);
    }

    private static function f2mul(array $a, array $b): array
    {
        return self::f2($a[0] * $b[0] - $a[1] * $b[1], $a[0] * $b[1] + $a[1] * $b[0]);
    }

    private static function f2muls(array $a, GMP|int $s): array
    {
        return self::f2($a[0] * $s, $a[1] * $s);
    }

    private static function f2sqr(array $a): array
    {
        return self::f2mul($a, $a);
    }

    private static function f2inv(array $a): array
    {
        $t = self::finv($a[0] * $a[0] + $a[1] * $a[1]);

        return self::f2($a[0] * $t, -$a[1] * $t);
    }

    /** × ξ = 1 + u */
    private static function f2mulXi(array $a): array
    {
        return self::f2($a[0] - $a[1], $a[0] + $a[1]);
    }

    private static function f2eq(array $a, array $b): bool
    {
        return gmp_cmp($a[0], $b[0]) === 0 && gmp_cmp($a[1], $b[1]) === 0;
    }

    private static function f2isZero(array $a): bool
    {
        return gmp_cmp($a[0], 0) === 0 && gmp_cmp($a[1], 0) === 0;
    }

    private static function f2sqrt(array $a): ?array
    {
        if (gmp_cmp($a[1], 0) === 0) {
            $s = self::fsqrt($a[0]);
            if ($s !== null) {
                $x = self::f2($s, 0);
            } else {
                $t = self::fsqrt(self::md(-$a[0]));
                $x = $t === null ? null : self::f2(0, $t);
            }
        } else {
            $alpha = self::fsqrt($a[0] * $a[0] + $a[1] * $a[1]);
            if ($alpha === null) {
                return null;
            }
            $half = self::finv(gmp_init(2));
            $delta = self::md(($a[0] + $alpha) * $half);
            if (! self::isSquare($delta)) {
                $delta = self::md(($a[0] - $alpha) * $half);
            }
            $x0 = self::fsqrt($delta);
            if ($x0 === null || gmp_cmp($x0, 0) === 0) {
                return null;
            }
            $x = self::f2($x0, $a[1] * self::finv(2 * $x0));
        }

        return $x && self::f2eq(self::f2sqr($x), $a) ? $x : null;
    }

    // ---- Fp6 = Fp2[v]/(v³ − ξ), as [c0, c1, c2]

    private static function f6zero(): array
    {
        return [self::f2(0, 0), self::f2(0, 0), self::f2(0, 0)];
    }

    private static function f6one(): array
    {
        return [self::f2(1, 0), self::f2(0, 0), self::f2(0, 0)];
    }

    private static function f6add(array $a, array $b): array
    {
        return [self::f2add($a[0], $b[0]), self::f2add($a[1], $b[1]), self::f2add($a[2], $b[2])];
    }

    private static function f6sub(array $a, array $b): array
    {
        return [self::f2sub($a[0], $b[0]), self::f2sub($a[1], $b[1]), self::f2sub($a[2], $b[2])];
    }

    private static function f6neg(array $a): array
    {
        return [self::f2neg($a[0]), self::f2neg($a[1]), self::f2neg($a[2])];
    }

    private static function f6mul(array $a, array $b): array
    {
        return [
            self::f2add(self::f2mul($a[0], $b[0]), self::f2mulXi(self::f2add(self::f2mul($a[1], $b[2]), self::f2mul($a[2], $b[1])))),
            self::f2add(self::f2add(self::f2mul($a[0], $b[1]), self::f2mul($a[1], $b[0])), self::f2mulXi(self::f2mul($a[2], $b[2]))),
            self::f2add(self::f2add(self::f2mul($a[0], $b[2]), self::f2mul($a[1], $b[1])), self::f2mul($a[2], $b[0])),
        ];
    }

    private static function f6mulF2(array $a, array $s): array
    {
        return [self::f2mul($a[0], $s), self::f2mul($a[1], $s), self::f2mul($a[2], $s)];
    }

    /** × v */
    private static function f6mulV(array $a): array
    {
        return [self::f2mulXi($a[2]), $a[0], $a[1]];
    }

    private static function f6inv(array $a): array
    {
        [$a0, $a1, $a2] = $a;
        $c0 = self::f2sub(self::f2sqr($a0), self::f2mulXi(self::f2mul($a1, $a2)));
        $c1 = self::f2sub(self::f2mulXi(self::f2sqr($a2)), self::f2mul($a0, $a1));
        $c2 = self::f2sub(self::f2sqr($a1), self::f2mul($a0, $a2));
        $t = self::f2inv(self::f2add(self::f2mul($a0, $c0), self::f2mulXi(self::f2add(self::f2mul($a2, $c1), self::f2mul($a1, $c2)))));

        return [self::f2mul($c0, $t), self::f2mul($c1, $t), self::f2mul($c2, $t)];
    }

    // ---- Fp12 = Fp6[w]/(w² − v), as [c0, c1]

    private static function f12one(): array
    {
        return [self::f6one(), self::f6zero()];
    }

    private static function f12mul(array $a, array $b): array
    {
        return [
            self::f6add(self::f6mul($a[0], $b[0]), self::f6mulV(self::f6mul($a[1], $b[1]))),
            self::f6add(self::f6mul($a[0], $b[1]), self::f6mul($a[1], $b[0])),
        ];
    }

    private static function f12inv(array $a): array
    {
        $t = self::f6inv(self::f6sub(self::f6mul($a[0], $a[0]), self::f6mulV(self::f6mul($a[1], $a[1]))));

        return [self::f6mul($a[0], $t), self::f6neg(self::f6mul($a[1], $t))];
    }

    private static function f12conj(array $a): array
    {
        return [$a[0], self::f6neg($a[1])];
    }

    private static function f12add(array $a, array $b): array
    {
        return [self::f6add($a[0], $b[0]), self::f6add($a[1], $b[1])];
    }

    private static function f12mulF2(array $a, array $s): array
    {
        return [self::f6mulF2($a[0], $s), self::f6mulF2($a[1], $s)];
    }

    private static function f12pow(array $a, GMP $e): array
    {
        $r = self::f12one();
        $bits = gmp_strval($e, 2);
        for ($i = 0, $n = strlen($bits); $i < $n; $i++) {
            $r = self::f12mul($r, $r);
            if ($bits[$i] === '1') {
                $r = self::f12mul($r, $a);
            }
        }

        return $r;
    }

    private static function f12isOne(array $a): bool
    {
        $one = self::f12one();
        for ($i = 0; $i < 2; $i++) {
            for ($j = 0; $j < 3; $j++) {
                if (! self::f2eq($a[$i][$j], $one[$i][$j])) {
                    return false;
                }
            }
        }

        return true;
    }

    // ---- Curves. G1: y² = x³ + 4 over Fp. G2 (twist): y² = x³ + 4(1 + u) over Fp2. Affine; null = infinity.

    private static function g1Add(?array $p, ?array $q): ?array
    {
        if ($p === null) {
            return $q;
        }
        if ($q === null) {
            return $p;
        }
        if (gmp_cmp($p[0], $q[0]) === 0) {
            if (gmp_cmp(self::md($p[1] + $q[1]), 0) === 0) {
                return null;
            }
            $l = self::md(3 * $p[0] * $p[0] * self::finv(2 * $p[1]));
        } else {
            $l = self::md(($q[1] - $p[1]) * self::finv($q[0] - $p[0]));
        }
        $x = self::md($l * $l - $p[0] - $q[0]);

        return [$x, self::md($l * ($p[0] - $x) - $p[1])];
    }

    private static function g1Mul(array $p, GMP $k): ?array
    {
        $r = null;
        $bits = gmp_strval($k, 2);
        for ($i = 0, $n = strlen($bits); $i < $n; $i++) {
            $r = self::g1Add($r, $r);
            if ($bits[$i] === '1') {
                $r = self::g1Add($r, $p);
            }
        }

        return $r;
    }

    private static function g2Add(?array $p, ?array $q): ?array
    {
        if ($p === null) {
            return $q;
        }
        if ($q === null) {
            return $p;
        }
        if (self::f2eq($p[0], $q[0])) {
            if (self::f2isZero(self::f2add($p[1], $q[1]))) {
                return null;
            }
            $l = self::f2mul(self::f2muls(self::f2sqr($p[0]), 3), self::f2inv(self::f2muls($p[1], 2)));
        } else {
            $l = self::f2mul(self::f2sub($q[1], $p[1]), self::f2inv(self::f2sub($q[0], $p[0])));
        }
        $x = self::f2sub(self::f2sub(self::f2sqr($l), $p[0]), $q[0]);

        return [$x, self::f2sub(self::f2mul($l, self::f2sub($p[0], $x)), $p[1])];
    }

    // ---- Point decoding (ZCash compressed format)

    private static function decodeG1(string $hex): ?array
    {
        if (! preg_match('/^[0-9a-f]{96}$/', $hex)) {
            return null;
        }
        $b = hex2bin($hex);
        $flags = ord($b[0]);
        if (! ($flags & 0x80) || ($flags & 0x40)) {
            return null; // must be compressed, not infinity
        }
        $sign = ($flags & 0x20) !== 0;
        $b[0] = chr($flags & 0x1F);
        $x = gmp_import($b);
        if (gmp_cmp($x, self::$p) >= 0) {
            return null;
        }
        $y = self::fsqrt($x * $x * $x + 4);
        if ($y === null) {
            return null;
        }
        if ((gmp_cmp($y, self::$half) > 0) !== $sign) {
            $y = self::$p - $y;
        }

        return [$x, $y];
    }

    private static function decodeG2(string $hex): ?array
    {
        if (! preg_match('/^[0-9a-f]{192}$/', $hex)) {
            return null;
        }
        $b = hex2bin($hex);
        $flags = ord($b[0]);
        if (! ($flags & 0x80) || ($flags & 0x40)) {
            return null;
        }
        $sign = ($flags & 0x20) !== 0;
        $b[0] = chr($flags & 0x1F);
        $x1 = gmp_import(substr($b, 0, 48));
        $x0 = gmp_import(substr($b, 48));
        if (gmp_cmp($x0, self::$p) >= 0 || gmp_cmp($x1, self::$p) >= 0) {
            return null;
        }
        $x = [$x0, $x1];
        $y = self::f2sqrt(self::f2add(self::f2mul(self::f2sqr($x), $x), self::f2(4, 4)));
        if ($y === null) {
            return null;
        }
        $big = gmp_cmp($y[1], 0) !== 0 ? gmp_cmp($y[1], self::$half) > 0 : gmp_cmp($y[0], self::$half) > 0;
        if ($big !== $sign) {
            $y = self::f2neg($y);
        }

        return [$x, $y];
    }

    // ---- Hash to G1 (RFC 9380, BLS12381G1_XMD:SHA-256_SSWU_RO_)

    public static function expandMessageXmd(string $msg, string $dst, int $len): string
    {
        $ell = (int) ceil($len / 32);
        $dstPrime = $dst.chr(strlen($dst));
        $b0 = hash('sha256', str_repeat("\0", 64).$msg.pack('n', $len)."\0".$dstPrime, true);
        $out = [hash('sha256', $b0."\x01".$dstPrime, true)];
        for ($i = 2; $i <= $ell; $i++) {
            $out[] = hash('sha256', ($out[$i - 2] ^ $b0).chr($i).$dstPrime, true);
        }

        return substr(implode('', $out), 0, $len);
    }

    private static function sswu(GMP $u): array
    {
        $a = gmp_init(self::SSWU_A, 16);
        $b = gmp_init(self::SSWU_B, 16);
        $z = gmp_init(11);
        $u2 = self::md($u * $u);
        $den = self::md($z * $z * $u2 * $u2 + $z * $u2);
        $tv1 = gmp_cmp($den, 0) === 0 ? gmp_init(0) : self::finv($den);
        $x1 = gmp_cmp($tv1, 0) === 0 ? self::md($b * self::finv($z * $a)) : self::md(-$b * self::finv($a) * (1 + $tv1));
        $g = fn (GMP $x) => self::md($x * $x * $x + $a * $x + $b);
        $gx1 = $g($x1);
        if (self::isSquare($gx1)) {
            $x = $x1;
            $y = self::fsqrt($gx1);
        } else {
            $x = self::md($z * $u2 * $x1);
            $y = self::fsqrt($g($x));
        }
        if (gmp_intval(gmp_mod($u, 2)) !== gmp_intval(gmp_mod($y, 2))) {
            $y = self::md(-$y);
        }

        return [$x, $y];
    }

    private static function isoMap(array $pt): ?array
    {
        [$x, $y] = $pt;
        $v = [];
        foreach (self::ISO as $k) {
            $acc = gmp_init(0);
            for ($i = count($k) - 1; $i >= 0; $i--) {
                $acc = self::md($acc * $x + gmp_init($k[$i], 16));
            }
            $v[] = $acc;
        }
        [$xn, $xd, $yn, $yd] = $v;
        if (gmp_cmp($xd, 0) === 0 || gmp_cmp($yd, 0) === 0) {
            return null;
        }

        return [self::md($xn * self::finv($xd)), self::md($y * $yn * self::finv($yd))];
    }

    private static function hashToG1(string $msg, string $dst = self::DST): ?array
    {
        $bytes = self::expandMessageXmd($msg, $dst, 128);
        $u0 = gmp_mod(gmp_import(substr($bytes, 0, 64)), self::$p);
        $u1 = gmp_mod(gmp_import(substr($bytes, 64)), self::$p);

        return self::g1Mul(self::g1Add(self::isoMap(self::sswu($u0)), self::isoMap(self::sswu($u1))), gmp_init(self::H_EFF, 16));
    }

    // ---- Pairing check

    /** Line through T (slope $l on the twist) at P, mapped into Fp12: yP − l·xP·w⁻¹ + (l·xT − yT)·w⁻³ */
    private static function line(array $l, array $t, array $p): array
    {
        $v = self::f12add(self::f12mulF2(self::$w1, self::f2muls($l, self::md(-$p[0]))), self::f12mulF2(self::$w3, self::f2sub(self::f2mul($l, $t[0]), $t[1])));
        $v[0][0] = self::f2add($v[0][0], self::f2($p[1], 0));

        return $v;
    }

    /** Product of Miller loops f_{|x|,Q}(P) over the pairs. */
    private static function millerLoop(array $pairs): array
    {
        $f = self::f12one();
        $t = array_map(fn ($pq) => $pq[1], $pairs);
        $bits = gmp_strval(gmp_init(self::X_ABS, 16), 2);
        for ($i = 1, $n = strlen($bits); $i < $n; $i++) {
            $f = self::f12mul($f, $f);
            foreach ($pairs as $j => [$p]) {
                $l = self::f2mul(self::f2muls(self::f2sqr($t[$j][0]), 3), self::f2inv(self::f2muls($t[$j][1], 2)));
                $f = self::f12mul($f, self::line($l, $t[$j], $p));
                $t[$j] = self::g2Add($t[$j], $t[$j]);
            }
            if ($bits[$i] === '1') {
                foreach ($pairs as $j => [$p, $q]) {
                    $l = self::f2mul(self::f2sub($q[1], $t[$j][1]), self::f2inv(self::f2sub($q[0], $t[$j][0])));
                    $f = self::f12mul($f, self::line($l, $t[$j], $p));
                    $t[$j] = self::g2Add($t[$j], $q);
                }
            }
        }

        return $f; // x < 0 would conjugate f; irrelevant when testing a product against 1
    }

    /** e(P1, Q1) · e(P2, Q2) · … = 1 ? */
    private static function pairingProductIsOne(array $pairs): bool
    {
        if (in_array(null, array_merge(...$pairs), true)) {
            return false;
        }
        $f = self::millerLoop($pairs);
        $easy = self::f12mul(self::f12conj($f), self::f12inv($f)); // f^(p⁶ − 1)

        return self::f12isOne(self::f12pow($easy, (gmp_pow(self::$p, 6) + 1) / self::$r));
    }
}
