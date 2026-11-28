"""VERITY-3 (spec part C, sections 13 to 15): VERITY-2's main draw and instant-win table under the
label VERITY-3, over an entry list in which every entry carries its origin (carried entries, D2)."""

import hashlib

from .drbg import HmacDrbg
from .engine_v2 import _check_k, _check_max_tickets, expand_slots
from .entries import (InputError, canonical_entries_v3, commitment, entries_hash, require_hex64,
                      sha256_hex, unhex)
from .sampler import Shuffle

SPEC = "VERITY-3"


def draw_inputs(server_seed: str, ref: str, beacon_randomness: str, ent_hash: str):
    require_hex64("server_seed", server_seed)
    require_hex64("beacon_randomness", beacon_randomness)
    require_hex64("entries_hash", ent_hash)
    entropy = unhex(server_seed)
    nonce = unhex(beacon_randomness) + unhex(ent_hash)
    pers = f"{SPEC}|main|{ref}".encode("ascii")
    return entropy, nonce, pers


def draw(server_seed: str, ref: str, entries, beacon_randomness: str, winner_count: int) -> dict:
    canon = canonical_entries_v3(ref, entries)
    _check_k(winner_count, len(canon))
    ent_hash = entries_hash(SPEC, ref, canon)
    entropy, nonce, pers = draw_inputs(server_seed, ref, beacon_randomness, ent_hash)
    draw_seed = sha256_hex(entropy + nonce + pers)
    shuffle = Shuffle(HmacDrbg(entropy, nonce, pers), len(canon))
    winners = []
    for position in range(1, winner_count + 1):
        index, counter = shuffle.step()
        ticket, owner, origin, frm = canon[index]
        winners.append({"position": position, "ticket": ticket, "owner": owner, "origin": origin,
                        "from": frm, "index": index, "counter": counter})
    return {"spec": SPEC, "competition_ref": ref, "commitment": commitment(server_seed),
            "entries_hash": ent_hash, "entry_count": len(canon), "beacon": beacon_randomness,
            "draw_seed": draw_seed, "winners": winners}


def table_hash(spec: str, ref: str, rows, max_tickets=None) -> str:
    """rows: (ticket, prize_key, slot); max_tickets is in the hash, as in VERITY-2 (spec 15)."""
    if not isinstance(max_tickets, int):
        raise InputError("the VERITY-3 table hash needs max_tickets")
    lines = "\n".join(f"{t}|{p}" for t, p, _ in sorted(rows, key=lambda r: r[0]))
    return sha256_hex(f"{SPEC}|instant-table|{ref}|{max_tickets}\n".encode("ascii") + lines.encode("utf-8"))


def instant_table(server_seed: str, ref: str, max_tickets: int, prizes) -> dict:
    require_hex64("server_seed", server_seed)
    canonical_entries_v3(ref, [])  # checks the ref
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
