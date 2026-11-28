"""drand quicknet (spec section 4): round timing and the BLS signature check.

Scheme bls-unchained-g1-rfc9380: signature in G1 (48 bytes compressed), public key in G2
(96 bytes compressed), message m = SHA-256(uint64_be(round)), hash-to-curve RFC 9380
BLS12381G1_XMD:SHA-256_SSWU_RO_ with the DST below. Check: e(sig, -g2) * e(H(m), pk) == 1,
sig in the prime-order subgroup.

The pairing arithmetic comes from py_ecc (optional dependency). Without it, bls_available()
is False and verify_round() raises BlsUnavailable; the rest of the verifier still runs.
"""

import hashlib

CHAIN_HASH = "52db9ba70e0cc0f6eaf7803dd07447a1f5477735fd3f661792ba94600c84e971"
PUBLIC_KEY = ("83cf0f2896adee7eb8b5f01fcad3912212c437e0073e911fb90022d3e760183c8c4b450b6a0a6c3ac6a5776a2d1064510d"
              "1fec758c921cc22b0e17e63aaf4bcb5ed66304de9cf809bd274ca73bab4af5a6e9c76a4bc09e76eae8991ef5ece45a")
GENESIS = 1692803367
PERIOD = 3
DST = b"BLS_SIG_BLS12381G1_XMD:SHA-256_SSWU_RO_NUL_"


class BlsUnavailable(RuntimeError):
    pass


def round_time(r: int) -> int:
    return GENESIS + (r - 1) * PERIOD


def round_at(t: int) -> int:
    # ceil((t - G) / P) with exact integer arithmetic (also right for t < G)
    return max(1, -((GENESIS - t) // PERIOD) + 1)


def randomness_of(signature_hex: str) -> str:
    return hashlib.sha256(bytes.fromhex(signature_hex)).hexdigest()


def message(r: int) -> bytes:
    return hashlib.sha256(r.to_bytes(8, "big")).digest()


def bls_available() -> bool:
    try:
        import py_ecc.bls.hash_to_curve  # noqa: F401
        import py_ecc.optimized_bls12_381  # noqa: F401
        return True
    except ImportError:
        return False


def verify_round(r: int, signature_hex: str, public_key_hex: str = PUBLIC_KEY) -> bool:
    """True when sig is a valid quicknet signature on round r. Malformed input -> False."""
    if not bls_available():
        raise BlsUnavailable("py_ecc is not installed: BLS check skipped")
    from py_ecc.bls.hash_to_curve import hash_to_G1
    from py_ecc.bls.point_compression import decompress_G1, decompress_G2
    from py_ecc.optimized_bls12_381 import (FQ12, G2, curve_order, final_exponentiate, is_inf,
                                            is_on_curve, multiply, neg, b, b2)
    from py_ecc.optimized_bls12_381.optimized_pairing import miller_loop

    if not isinstance(r, int) or r < 1 or r >= 2 ** 64:
        return False
    try:
        sig_b = bytes.fromhex(signature_hex)
        pk_b = bytes.fromhex(public_key_hex)
        if len(sig_b) != 48 or len(pk_b) != 96:
            return False
        sig = decompress_G1(int.from_bytes(sig_b, "big"))
        pk = decompress_G2((int.from_bytes(pk_b[:48], "big"), int.from_bytes(pk_b[48:], "big")))
    except (ValueError, TypeError):
        return False
    if is_inf(sig) or is_inf(pk) or not is_on_curve(sig, b) or not is_on_curve(pk, b2):
        return False
    # prime-order subgroup checks
    if not is_inf(multiply(sig, curve_order)) or not is_inf(multiply(pk, curve_order)):
        return False
    hm = hash_to_G1(message(r), DST, hashlib.sha256)
    f = miller_loop(neg(G2), sig, False) * miller_loop(pk, hm, False)
    return final_exponentiate(f) == FQ12.one()


def library_version() -> str:
    try:
        from importlib.metadata import version
        return "py_ecc " + version("py_ecc")
    except Exception:  # noqa: BLE001
        return "py_ecc (version unknown)" if bls_available() else "none"


__all__ = ["round_time", "round_at", "verify_round", "randomness_of", "bls_available", "BlsUnavailable"]
