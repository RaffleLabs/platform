"""Common pieces: hex rules, commitment, owner tag, canonical entry list (spec sections 2 and 3)."""

import hashlib
import re

SPECS = ("VERITY-1", "VERITY-2", "VERITY-3")

OWN = "-"  # VERITY-3 (spec 13.1): the `from` of an entry bought in the draw itself

_HEX_LOWER = re.compile(r"(?:[0-9a-f]{2})*")
_HEX64 = re.compile(r"[0-9a-f]{64}")
_OWNER = re.compile(r"[0-9a-f]{1,64}")
_REF = re.compile(r"[A-Za-z0-9-]+")
_REF3 = re.compile(r"[A-Za-z0-9-]{1,64}")
_FROM3 = re.compile(r"([A-Za-z0-9-]{1,64}):([1-9][0-9]{0,14})")


class InputError(ValueError):
    """The input breaks a rule of the spec; the implementation must refuse it."""


def sha256_hex(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def unhex(h: str) -> bytes:
    """Spec conventions: even length, lowercase."""
    if not isinstance(h, str) or _HEX_LOWER.fullmatch(h) is None:
        raise InputError(f"not even-length lowercase hex: {h!r:.80}")
    return bytes.fromhex(h)


def require_hex64(name: str, h) -> str:
    if not isinstance(h, str) or _HEX64.fullmatch(h) is None:
        raise InputError(f"{name} must be 64 lowercase hex characters, got {h!r:.80}")
    return h


def require_ref(ref) -> str:
    if not isinstance(ref, str) or _REF.fullmatch(ref) is None:
        raise InputError(f"competition ref must be ASCII letters, digits and '-', got {ref!r}")
    return ref


def require_spec(spec) -> str:
    if spec is None:
        return "VERITY-1"  # spec preamble: a missing value means VERITY-1
    if spec not in SPECS:
        raise InputError(f"unknown spec {spec!r}")
    return spec


def commitment(server_seed_hex: str) -> str:
    """SHA-256 of the 64-character hex *string* (spec 2)."""
    require_hex64("server_seed", server_seed_hex)
    return sha256_hex(server_seed_hex.encode("ascii"))


def owner_tag(order_reference: str) -> str:
    return sha256_hex(("owner|" + order_reference).encode("utf-8"))[:12]


def canonical_entries(entries) -> list[tuple[int, str]]:
    """Validate and sort. entries: iterable of {ticket, owner} dicts or (ticket, owner) pairs."""
    out = []
    seen = set()
    for e in entries:
        if isinstance(e, dict):
            ticket, owner = e.get("ticket"), e.get("owner")
        else:
            ticket, owner = e
        if not isinstance(ticket, int) or isinstance(ticket, bool) or ticket < 1:
            raise InputError(f"ticket must be an integer >= 1, got {ticket!r}")
        if not isinstance(owner, str) or _OWNER.fullmatch(owner) is None:
            raise InputError(f"owner must be 1-64 lowercase hex characters, got {owner!r}")
        if ticket in seen:
            raise InputError(f"ticket {ticket} repeats")
        seen.add(ticket)
        out.append((ticket, owner))
    out.sort(key=lambda t: t[0])
    return out


def entries_lines(canonical: list[tuple[int, str]]) -> str:
    return "\n".join(f"{t}|{o}" for t, o in canonical)


def canonical_entries_v3(ref: str, entries) -> list[tuple[int, str, str, str]]:
    """VERITY-3 (spec 13.1): (ticket, owner, origin, from), sorted by ticket. A dict without origin/from,
    or a (ticket, owner) pair, is an entry bought in this draw: origin = ref, from = "-"."""
    if not isinstance(ref, str) or _REF3.fullmatch(ref) is None:
        raise InputError(f"competition ref must be 1-64 ASCII letters, digits and '-', got {ref!r}")
    out = []
    seen = set()
    for e in entries:
        if isinstance(e, dict):
            ticket, owner = e.get("ticket"), e.get("owner")
            origin, frm = e.get("origin"), e.get("from")
        elif len(e) == 4:
            ticket, owner, origin, frm = e
        else:
            (ticket, owner), origin, frm = e, None, None
        origin = ref if origin is None else origin
        frm = OWN if frm is None else frm
        if not isinstance(ticket, int) or isinstance(ticket, bool) or ticket < 1:
            raise InputError(f"ticket must be an integer >= 1, got {ticket!r}")
        if not isinstance(owner, str) or _OWNER.fullmatch(owner) is None:
            raise InputError(f"owner must be 1-64 lowercase hex characters, got {owner!r}")
        if not isinstance(origin, str) or _REF3.fullmatch(origin) is None:
            raise InputError(f"ticket {ticket}: origin must be a competition ref, got {origin!r}")
        if not isinstance(frm, str):
            raise InputError(f"ticket {ticket}: from must be a string")
        if frm == OWN:
            if origin != ref:
                raise InputError(f"ticket {ticket}: an entry bought here must have origin {ref}, not {origin}")
        else:
            m = _FROM3.fullmatch(frm)
            if m is None:
                raise InputError(f"ticket {ticket}: from must be '-' or REF:TICKET, got {frm!r}")
            if m.group(1) == ref or origin == ref:
                raise InputError(f"ticket {ticket}: a carried entry comes from, and was bought in, another draw")
        if ticket in seen:
            raise InputError(f"ticket {ticket} repeats")
        seen.add(ticket)
        out.append((ticket, owner, origin, frm))
    out.sort(key=lambda t: t[0])
    return out


def entries_hash(spec: str, ref: str, entries) -> str:
    spec = require_spec(spec)
    require_ref(ref)
    if spec == "VERITY-3":
        lines = "\n".join(f"{t}|{o}|{g}|{f}" for t, o, g, f in canonical_entries_v3(ref, entries))
        return sha256_hex(f"{spec}|entries|{ref}\n".encode("ascii") + lines.encode("ascii"))
    canon = canonical_entries(entries)
    return sha256_hex(f"{spec}|entries|{ref}\n".encode("ascii") + entries_lines(canon).encode("ascii"))


def carry_problem(prev_ref: str, prev, next_ref: str, nxt) -> str | None:
    """VERITY-3 carry-over (spec 13.4): the entries of `nxt` whose from is "{prev_ref}:{t}" are exactly
    the whole of `prev`'s list, one per ticket t, with the same owner and origin. None = they are."""
    want = {t: (o, g) for t, o, g, _ in canonical_entries_v3(prev_ref, prev)}
    got = {}
    for _, o, g, f in canonical_entries_v3(next_ref, nxt):
        if not f.startswith(prev_ref + ":"):
            continue
        t = int(f[len(prev_ref) + 1:])
        if t in got:
            return f"{prev_ref} ticket {t} is carried twice"
        if t not in want:
            return f"{prev_ref} has no ticket {t} to carry"
        if want[t] != (o, g):
            return f"{prev_ref} ticket {t} was carried with another owner or origin"
        got[t] = True
    missing = len(want) - len(got)
    return f"{missing} of {prev_ref}'s {len(want)} entries were not carried" if missing else None


def generate_entries(gen: dict) -> list[tuple[int, str]]:
    """The test-vector entries_generator (test-vectors.json format.entries_generator)."""
    count, start, step, mod = gen["count"], gen["ticket_start"], gen["ticket_step"], gen["owner_mod"]
    tags = [owner_tag(f"ORD-{j}") for j in range(min(mod, count))]
    return [(start + i * step, tags[i % mod]) for i in range(count)]
