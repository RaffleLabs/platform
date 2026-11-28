"""Redraw protocol R2 (spec section 5.6): the eligible list and its hash, the round rules of the
schedule, and the fresh HMAC_DRBG stream of the redraw.

Written from the spec text only (sections 3, 4.3, 5.1, 5.3 and 5.6).
"""

import hashlib
import math
from fractions import Fraction

from . import drand
from .drbg import HmacDrbg
from .entries import (InputError, canonical_entries, entries_lines, require_hex64, require_ref,
                      sha256_hex, unhex)
from .sampler import MAX_N, below

PROTOCOL = "R2"
CLOSE_DELAY = 60   # VERITY_DRAND_CLOSE_DELAY (spec 4.2, 5.6.1 step 3)
AHEAD = 9          # VERITY_DRAND_AHEAD (spec 4.3, 5.6.1 step 3)
MAX_REDRAWS = 3    # VERITY_MAX_REDRAWS default (spec 5.6)
UINT32_MAX = 2 ** 32 - 1


def _check_n(n) -> int:
    # Redraws are numbered 1, 2, ... (spec 5.6) and n is written as uint32_be(n) (5.6.2).
    if not isinstance(n, int) or isinstance(n, bool) or n < 1 or n > UINT32_MAX:
        raise InputError(f"redraw number n must be an integer in 1..2^32-1, got {n!r}")
    return n


def _tickets(won) -> set[int]:
    out = set()
    for t in won:
        if not isinstance(t, int) or isinstance(t, bool) or t < 1:
            raise InputError(f"a won ticket must be an integer >= 1, got {t!r}")
        out.add(t)
    return out


def eligible(entries, won) -> list[tuple[int, str]]:
    """R = E without the entries whose ticket is in W, in ticket order (spec 5.6.1 step 2)."""
    w = _tickets(won)
    return [(t, o) for t, o in canonical_entries(entries) if t not in w]


def eligible_hash(ref: str, n: int, eligible_list) -> str:
    """hex(SHA-256("VERITY-R2|eligible|" || ref || "|" || n || "\\n" || lines))."""
    require_ref(ref)
    _check_n(n)
    canon = canonical_entries(eligible_list)
    head = f"VERITY-R2|eligible|{ref}|{n}\n".encode("ascii")
    return sha256_hex(head + entries_lines(canon).encode("ascii"))


def redraw_inputs(draw_seed: str, ref: str, n: int, forfeit_hash: str, elig_hash: str,
                  beacon_randomness: str) -> tuple[bytes, bytes, bytes]:
    """(entropy_input, nonce, personalization_string) of spec 5.6.2."""
    require_hex64("draw_seed", draw_seed)
    require_hex64("forfeit_hash", forfeit_hash)
    require_hex64("eligible_hash", elig_hash)
    require_hex64("beacon_randomness", beacon_randomness)
    require_ref(ref)
    _check_n(n)
    entropy = (unhex(draw_seed) + b"redraw" + n.to_bytes(4, "big") + unhex(forfeit_hash)
               + unhex(elig_hash) + unhex(beacon_randomness))
    assert len(entropy) == 138
    nonce = hashlib.sha256(f"VERITY-R2|redraw-nonce|{ref}|{n}".encode("ascii")).digest()
    pers = f"VERITY-R2|redraw|{ref}|{n}".encode("ascii")
    return entropy, nonce, pers


def redraw(draw_seed: str, ref: str, n: int, forfeit_hash: str, entries, won,
           beacon_randomness: str) -> dict:
    """Run one R2 redraw. entries: the frozen list E; won: the set W (forfeited ticket included)."""
    r = eligible(entries, won)
    m = len(r)
    if m < 1:
        raise InputError("no eligible entries (M = 0): no redraw is scheduled (spec 5.6.1)")
    if m > MAX_N:
        raise InputError("more than 2^48 eligible entries")
    eh = eligible_hash(ref, n, r)
    entropy, nonce, pers = redraw_inputs(draw_seed, ref, n, forfeit_hash, eh, beacon_randomness)
    seed = sha256_hex(entropy + nonce + pers)
    index, counter = below(HmacDrbg(entropy, nonce, pers), m)
    ticket, owner = r[index]
    return {"eligible_count": m, "eligible_hash": eh, "redraw_seed": seed, "index": index,
            "counter": counter, "ticket": ticket, "owner": owner}


def _exact(x) -> Fraction:
    if isinstance(x, Fraction):
        return x
    if isinstance(x, bool) or not isinstance(x, (int, float, str)):
        raise InputError(f"not a number: {x!r}")
    return Fraction(str(x)) if not isinstance(x, int) else Fraction(x)


def plan_round(scheduled_at: int, close_delay: int = CLOSE_DELAY, ahead: int = AHEAD,
               latest_round: int | None = None, seconds_since_latest=0, ms_since_latest=None) -> dict:
    """The round of a schedule (spec 5.6.1 step 3, with the REV-1 raise of 4.3).

    s is ms_since_latest / 1000 when given (the published form: whole milliseconds), otherwise
    seconds_since_latest, which may be fractional. The ceiling is taken exactly.
    """
    if ms_since_latest is not None:
        if not isinstance(ms_since_latest, int) or isinstance(ms_since_latest, bool) or ms_since_latest < 0:
            raise InputError(f"ms_since_latest must be an integer >= 0, got {ms_since_latest!r}")
        seconds_since_latest = Fraction(ms_since_latest, 1000)
    for name, val in (("scheduled_at", scheduled_at), ("close_delay", close_delay), ("ahead", ahead)):
        if not isinstance(val, int) or isinstance(val, bool):
            raise InputError(f"{name} must be an integer number of seconds, got {val!r}")
    planned = drand.round_at(scheduled_at + close_delay)
    earliest = drand.round_at(scheduled_at + ahead)
    if latest_round is not None:
        if not isinstance(latest_round, int) or isinstance(latest_round, bool) or latest_round < 1:
            raise InputError(f"drand_latest_round must be an integer >= 1, got {latest_round!r}")
        s = _exact(seconds_since_latest if seconds_since_latest is not None else 0)
        if s < 0:
            raise InputError("seconds_since_latest can't be negative")
        earliest = max(earliest, latest_round + 1 + math.ceil((ahead + s) / drand.PERIOD))
    if planned >= earliest:
        return {"beacon_planned_round": planned, "beacon_round": planned, "beacon_late": False,
                "earliest": earliest}
    return {"beacon_planned_round": planned, "beacon_round": earliest, "beacon_late": True,
            "earliest": earliest}


def imprint(ref: str, n: int, seq: int, event_hash: str, elig_hash: str, beacon_round: int) -> str:
    """The RFC 3161 imprint of a schedule record (spec 5.6.1 step 5)."""
    return sha256_hex(f"VERITY-redraw|{ref}|{n}|{seq}|{event_hash}|{elig_hash}|{beacon_round}".encode("ascii"))


__all__ = ["eligible", "eligible_hash", "redraw_inputs", "redraw", "plan_round", "imprint"]
