"""VERITY-2 main draw (spec section 5) and instant-win table (section 6)."""

import hashlib

from .drbg import HmacDrbg
from .entries import (InputError, canonical_entries, commitment, entries_hash, require_hex64,
                      require_ref, sha256_hex, unhex)
from .sampler import MAX_N, Shuffle

SPEC = "VERITY-2"


def _check_k(k, n):
    if not isinstance(k, int) or isinstance(k, bool) or k < 1:
        raise InputError(f"winner_count must be an integer >= 1, got {k!r}")
    if n < 1:
        raise InputError("no entries: the engine refuses N = 0")
    if k > n:
        raise InputError(f"winner_count {k} is more than the {n} entries")
    if n > MAX_N:
        raise InputError("more than 2^48 entries")


def draw_inputs(server_seed: str, ref: str, beacon_randomness: str, ent_hash: str):
    require_hex64("server_seed", server_seed)
    require_hex64("beacon_randomness", beacon_randomness)
    require_hex64("entries_hash", ent_hash)
    require_ref(ref)
    entropy = unhex(server_seed)
    nonce = unhex(beacon_randomness) + unhex(ent_hash)
    pers = f"{SPEC}|main|{ref}".encode("ascii")
    return entropy, nonce, pers


def draw(server_seed: str, ref: str, entries, beacon_randomness: str, winner_count: int) -> dict:
    canon = canonical_entries(entries)
    _check_k(winner_count, len(canon))
    ent_hash = entries_hash(SPEC, ref, canon)
    entropy, nonce, pers = draw_inputs(server_seed, ref, beacon_randomness, ent_hash)
    draw_seed = sha256_hex(entropy + nonce + pers)
    shuffle = Shuffle(HmacDrbg(entropy, nonce, pers), len(canon))
    winners = []
    for position in range(1, winner_count + 1):
        index, counter = shuffle.step()
        ticket, owner = canon[index]
        winners.append({"position": position, "ticket": ticket, "owner": owner,
                        "index": index, "counter": counter})
    return {"spec": SPEC, "competition_ref": ref, "commitment": commitment(server_seed),
            "entries_hash": ent_hash, "entry_count": len(canon), "beacon": beacon_randomness,
            "draw_seed": draw_seed, "winners": winners}


def expand_slots(prizes) -> list[str]:
    """prizes: ordered list of (key, quantity)."""
    slots = []
    for key, qty in prizes:
        if not isinstance(qty, int) or isinstance(qty, bool) or qty < 0:
            raise InputError(f"prize {key!r}: quantity must be an integer >= 0")
        if not isinstance(key, str) or key == "":
            raise InputError("prize key must be a non-empty string")
        slots.extend([key] * qty)
    return slots


def table_hash(spec: str, ref: str, rows, max_tickets=None) -> str:
    """rows: (ticket, prize_key, slot); sorted by ticket here (spec 6.3). VERITY-2 also hashes max_tickets."""
    lines = "\n".join(f"{t}|{p}" for t, p, _ in sorted(rows, key=lambda r: r[0]))
    head = f"{spec}|instant-table|{ref}|{max_tickets}" if spec == SPEC else f"{spec}|instant-table|{ref}"
    if spec == SPEC and not isinstance(max_tickets, int):
        raise InputError("the VERITY-2 table hash needs max_tickets")
    return sha256_hex(f"{head}\n".encode("ascii") + lines.encode("utf-8"))


def _check_max_tickets(max_tickets, total):
    if not isinstance(max_tickets, int) or isinstance(max_tickets, bool) or max_tickets < 1 or max_tickets > MAX_N:
        raise InputError(f"max_tickets must be an integer in 1..2^48, got {max_tickets!r}")
    if total > max_tickets:
        raise InputError(f"{total} instant prizes is more than max_tickets {max_tickets}")


def instant_table(server_seed: str, ref: str, max_tickets: int, prizes) -> dict:
    require_hex64("server_seed", server_seed)
    require_ref(ref)
    slots = expand_slots(prizes)
    _check_max_tickets(max_tickets, len(slots))
    entropy = unhex(server_seed)
    nonce = hashlib.sha256(f"{SPEC}|instant-nonce|{ref}".encode("ascii")).digest()
    pers = f"{SPEC}|instant|{ref}".encode("ascii")
    rows = []
    if slots:
        shuffle = Shuffle(HmacDrbg(entropy, nonce, pers), max_tickets)
        for s, key in enumerate(slots, start=1):
            value, _ = shuffle.step()
            rows.append((value + 1, key, s))
    rows.sort(key=lambda r: r[0])
    return {"table": rows, "instant_table_hash": table_hash(SPEC, ref, rows, max_tickets)}
