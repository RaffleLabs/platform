"""VERITY-1 main draw and instant-win table (spec section 8)."""

from .entries import (InputError, canonical_entries, commitment, entries_hash, require_hex64,
                      require_ref)
from .engine_v2 import _check_k, _check_max_tickets, expand_slots, table_hash
from .sampler import v1_hmac_hex, v1_sample

SPEC = "VERITY-1"


def draw_seed(server_seed: str, ref: str, ent_hash: str, beacon_randomness: str) -> str:
    require_hex64("server_seed", server_seed)
    require_hex64("entries_hash", ent_hash)
    require_hex64("beacon_randomness", beacon_randomness)
    require_ref(ref)
    return v1_hmac_hex(server_seed, f"{SPEC}|draw|{ref}|{ent_hash}|{beacon_randomness}")


def draw(server_seed: str, ref: str, entries, beacon_randomness: str, winner_count: int) -> dict:
    canon = canonical_entries(entries)
    _check_k(winner_count, len(canon))
    ent_hash = entries_hash(SPEC, ref, canon)
    seed = draw_seed(server_seed, ref, ent_hash, beacon_randomness)
    pool = list(canon)
    winners = []
    for p in range(1, winner_count + 1):
        value, counter = v1_sample(seed, f"pick|{p}", len(pool))
        ticket, owner = pool.pop(value)
        # index: position in the shrinking pool (test-vectors.json format.draw)
        winners.append({"position": p, "ticket": ticket, "owner": owner,
                        "index": value, "counter": counter})
    return {"spec": SPEC, "competition_ref": ref, "commitment": commitment(server_seed),
            "entries_hash": ent_hash, "entry_count": len(canon), "beacon": beacon_randomness,
            "draw_seed": seed, "winners": winners}


def instant_table(server_seed: str, ref: str, max_tickets: int, prizes) -> dict:
    require_hex64("server_seed", server_seed)
    require_ref(ref)
    slots = expand_slots(prizes)
    _check_max_tickets(max_tickets, len(slots))
    key = v1_hmac_hex(server_seed, f"{SPEC}|instant|{ref}")
    used = set()
    rows = []
    for s, prize in enumerate(slots, start=1):
        a = 0
        while True:
            value, _ = v1_sample(key, f"slot|{s}|{a}", max_tickets)
            ticket = 1 + value
            if ticket not in used:
                break
            a += 1
        used.add(ticket)
        rows.append((ticket, prize, s))
    rows.sort(key=lambda r: r[0])
    return {"table": rows, "instant_table_hash": table_hash(SPEC, ref, rows)}


__all__ = ["draw", "draw_seed", "instant_table", "InputError"]
