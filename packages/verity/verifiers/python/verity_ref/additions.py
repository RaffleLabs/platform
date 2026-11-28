"""VERITY-ADD-1 (spec section 17): instant prizes added to a live competition. Written from the spec text."""

import hashlib

from .drbg import HmacDrbg
from .sampler import first_k

SPEC = "VERITY-ADD-1"


def list_hash(numbers) -> str:
    return hashlib.sha256("\n".join(str(n) for n in sorted(numbers)).encode()).hexdigest()


def candidates(max_tickets: int, excluded) -> list[int]:
    taken = set(excluded)
    return [t for t in range(1, max_tickets + 1) if t not in taken]


def table(randomness_hex: str, ref: str, number: int, max_tickets: int, excluded, window, prizes) -> list[tuple[int, str, int]]:
    """(ticket, prize key, slot) in slot order. prizes: [(key, quantity)] in slot order."""
    if not (isinstance(randomness_hex, str) and len(randomness_hex) == 64 and all(c in "0123456789abcdef" for c in randomness_hex)):
        raise ValueError("the beacon randomness must be 64 lowercase hex characters")
    slots = [key for key, q in prizes for _ in range(q)]
    cand = candidates(max_tickets, excluded)
    in_window = set(window)
    if in_window & set(excluded):
        raise ValueError("a window number is also an excluded number")
    n = len(cand)
    if not slots or len(slots) + sum(1 for c in cand if c in in_window) > n:
        raise ValueError("not enough unsold ticket numbers for these prizes")
    nonce = hashlib.sha256(f"{SPEC}|nonce|{ref}|{number}".encode()).digest()
    drbg = HmacDrbg(bytes.fromhex(randomness_hex), nonce, f"{SPEC}|{ref}|{number}".encode())
    out = []
    for value, _ in first_k(drbg, n, min(n, len(slots) + len(window))):
        ticket = cand[value]
        if ticket in in_window:
            continue
        out.append((ticket, slots[len(out)], len(out) + 1))
        if len(out) == len(slots):
            break
    return out


def table_hash(ref: str, number: int, max_tickets: int, rows) -> str:
    lines = "\n".join(f"{t}|{p}" for t, p in sorted((r[0], r[1]) for r in rows))
    return hashlib.sha256(f"{SPEC}|addition-table|{ref}|{number}|{max_tickets}\n{lines}".encode()).hexdigest()
