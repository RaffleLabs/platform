"""VERITY-HUNT-1 (spec section 18): the prize behind each number on a hunt board. Written from the spec text."""

import hashlib

from .drbg import HmacDrbg
from .sampler import first_k

SPEC = "VERITY-HUNT-1"


def hunt_map(seed_hex: str, ref: str, size: int) -> list[int]:
    """Index j-1 => the prize (1 .. N) behind number j."""
    if not (isinstance(seed_hex, str) and len(seed_hex) == 64 and all(c in "0123456789abcdef" for c in seed_hex)):
        raise ValueError("a hunt seed must be 64 lowercase hex characters")
    if not isinstance(size, int) or not 1 <= size <= 10000:
        raise ValueError("a hunt board has 1 to 10,000 numbers")
    nonce = hashlib.sha256(f"{SPEC}|nonce|{ref}".encode()).digest()
    drbg = HmacDrbg(bytes.fromhex(seed_hex), nonce, f"{SPEC}|{ref}".encode())
    return [value + 1 for value, _ in first_k(drbg, size, size)]


def prizes_hash(ref: str, symbol: str, prizes) -> str:
    """prizes: [(name, value_pence)] in list order."""
    lines = "\n".join(f"{i + 1}|{v}|{n}" for i, (n, v) in enumerate(prizes))
    return hashlib.sha256(f"{SPEC}|prizes|{ref}|{symbol}|{len(prizes)}\n{lines}".encode("utf-8")).hexdigest()


def commitment(seed_hex: str) -> str:
    return hashlib.sha256(seed_hex.encode()).hexdigest()
