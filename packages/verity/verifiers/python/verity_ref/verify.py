"""The verification procedure of spec section 7 (VERITY-2) and its VERITY-1 equivalent (section 8),
run on a published verification record (`Verity::verification()` on the host site, or
`GET /verity/competitions/{ref}/verification`; its audit events are in its `audit` field).

Each check gives PASS, FAIL, SKIP (not applicable / not possible with the data given), WARN
(something a reviewer should see that the spec doesn't make a failure) or SCHEDULED (an R2 redraw that is
scheduled and hasn't run: neither passed nor failed, spec 5.6.3).
"""

import hashlib
import json
from datetime import datetime, timezone

from . import additions as add1
from . import drand, engine_v1, engine_v2, engine_v3
from . import hunts as hunt1
from . import redraw as r2
from .entries import InputError, SPECS, carry_problem, commitment, entries_hash, owner_tag, sha256_hex

ENGINES = {"VERITY-1": engine_v1, "VERITY-2": engine_v2, "VERITY-3": engine_v3}
GENESIS_PREV = "0" * 64

# Spec 16.2: an external draw. What every verifier says about it.
EXTERNAL_NOTE = ("Verity verified the sealed entry list and that the winning ticket was on it. "
                 "The random selection was made externally on the linked livestream.")


def external_seal(ref: str, entries_hash: str, tool_name: str, tool_url: str) -> str:
    """Spec 16.2: the seal of an external draw's close (the entry fingerprint and the random number tool)."""
    return hashlib.sha256(f"VERITY-EXTERNAL-SEAL|{ref}|{entries_hash}|{tool_name}|{tool_url}".encode("utf-8")).hexdigest()


def external_draw_seed(ref: str, entries_hash: str, ticket: int) -> str:
    """Spec 16.2: the seed an external draw's R2 redraws start from (the sealed list and the winning ticket)."""
    return hashlib.sha256(f"VERITY-EXTERNAL|{ref}|{entries_hash}|{ticket}".encode("utf-8")).hexdigest()


def _https(x) -> bool:
    return isinstance(x, str) and x.lower().startswith("https://")


def _verify_external(rep: "Report", d: dict, ref: str, entries) -> list | None:
    """Spec 16.2 in place of steps 4 and 5: no beacon and no re-run. The random number tool was sealed with the
    entry list at the close; the winning ticket must be on that list; the redraw seed derives from both."""
    v = d["verity"]
    ext = v.get("external") or {}
    tool = ext.get("tool") or {}
    name, url = tool.get("name"), tool.get("url")
    seal = external_seal(ref, v.get("entries_hash"), name, url) if isinstance(name, str) and name and _https(url) else None
    rep.check(seal is not None and seal == ext.get("seal"), "random number tool sealed with the entry list", f"{name} ({url})")
    tickets = d.get("winning_tickets") or []
    on = len(tickets) == 1 and any(e.get("ticket") == tickets[0] for e in entries)
    rep.check(on, "winning ticket is in the sealed entry list", str(tickets))
    live = ext.get("livestream_url")
    rep.check(_https(live), "livestream link recorded", str(live))
    rep.check(bool(tickets) and isinstance(tickets[0], int)
              and external_draw_seed(ref, v.get("entries_hash"), tickets[0]) == v.get("draw_seed"),
              "draw_seed derives from the sealed list and the winning ticket")
    rep.add("WARN", "external draw", EXTERNAL_NOTE + (f" ({live})" if live else ""))
    return list(tickets) if on else None


class Report:
    def __init__(self, title: str):
        self.title = title
        self.rows: list[tuple[str, str, str]] = []

    def add(self, status: str, name: str, detail: str = "") -> None:
        self.rows.append((status, name, detail))

    def check(self, ok: bool, name: str, detail: str = "") -> bool:
        self.add("PASS" if ok else "FAIL", name, detail)
        return ok

    @property
    def pending(self) -> bool:
        return any(s == "SKIP" and n == "status" for s, n, _ in self.rows)

    @property
    def failed(self) -> bool:
        return any(s == "FAIL" for s, _, _ in self.rows)

    @property
    def scheduled(self) -> bool:
        return any(s == "SCHEDULED" for s, _, _ in self.rows)

    def summary(self) -> str:
        counts = {}
        for s, _, _ in self.rows:
            counts[s] = counts.get(s, 0) + 1
        return ", ".join(f"{counts[k]} {k}" for k in ("PASS", "FAIL", "WARN", "SKIP", "SCHEDULED") if k in counts)

    def print(self, out=print) -> None:
        out(f"== {self.title}")
        for s, name, detail in self.rows:
            out(f"  {s:<4}  {name}" + (f": {detail}" if detail else ""))
        verdict = "FAILED" if self.failed else ("not drawn" if self.pending else
                                                ("verified, a redraw is scheduled" if self.scheduled else "verified"))
        out(f"  -> {verdict} ({self.summary()})")


def parse_time(s: str) -> int:
    """ISO-8601 UTC timestamp ('2026-11-06T21:49:21Z' or with an offset) -> Unix seconds."""
    if s.endswith("Z"):
        s = s[:-1] + "+00:00"
    dt = datetime.fromisoformat(s)
    if dt.tzinfo is None:
        dt = dt.replace(tzinfo=timezone.utc)
    return int(dt.timestamp())


def iso_time(t: int) -> str:
    """Unix seconds -> the appendix A form, YYYY-MM-DDTHH:MM:SSZ."""
    return datetime.fromtimestamp(t, timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")


# --- audit chain (spec Appendix A) ------------------------------------------------------------

def canonical_json(value) -> str:
    def walk(v):
        if isinstance(v, float):
            raise InputError("floats are not allowed in audit payloads")
        if isinstance(v, dict):
            return {k: walk(v[k]) for k in sorted(v)}
        if isinstance(v, list):
            return [walk(x) for x in v]
        return v
    return json.dumps(walk(value), separators=(",", ":"), ensure_ascii=False, sort_keys=True)


def event_hash(e: dict) -> str:
    payload = e["payload"]
    if isinstance(payload, str):
        payload = json.loads(payload)
    msg = f"{e['prev_hash']}|{e['seq']}|{e['type']}|{canonical_json(payload)}|{e['occurred_at']}"
    return sha256_hex(msg.encode("utf-8"))


def verify_chain(events: list[dict]) -> tuple[bool, str]:
    """A complete chain (every event from seq 1): each hash and each link."""
    events = sorted(events, key=lambda e: e["seq"])
    prev = GENESIS_PREV
    for i, e in enumerate(events, start=1):
        if e["seq"] != i:
            return False, f"seq {e['seq']} where {i} was expected"
        if e["prev_hash"] != prev:
            return False, f"seq {i}: prev_hash doesn't link"
        if event_hash(e) != e["hash"]:
            return False, f"seq {i}: hash doesn't recompute"
        prev = e["hash"]
    return True, f"{len(events)} events, head {prev}"


def _payload(e):
    p = e["payload"]
    return json.loads(p) if isinstance(p, str) else p


# --- the record ----------------------------------------------------------------------------

def unwrap(doc: dict) -> dict:
    return doc["data"] if isinstance(doc, dict) and "data" in doc and "verity" in doc["data"] else doc


def is_record(doc) -> bool:
    try:
        d = unwrap(doc)
        return "verity" in d and "competition" in d
    except (TypeError, KeyError):
        return False


def _verify_carried(rep: Report, d: dict, ref: str, events) -> Report:
    """Spec 13.3: a draw below its minimum at close is carried over, never drawn (no seed to check)."""
    comp, v = d["competition"], d["verity"]
    to = d.get("carried_to") or {}
    entries = d.get("entries")
    if entries is None or v.get("entries_hash") is None:
        rep.add("FAIL", "carried over", "no frozen entry list or hash")
        return rep
    try:
        rep.check(entries_hash("VERITY-3", ref, entries) == v["entries_hash"], "entries hash of the published (carried) entries",
                  f"{len(entries)} entries")
    except InputError as e:
        rep.add("FAIL", "entries", str(e))
    rep.check(v.get("entries_count") == len(entries), "entries_count matches the list", str(v.get("entries_count")))
    minimum = v.get("min_entries") or to.get("min")
    rep.check(isinstance(minimum, int) and minimum > 0 and len(entries) < minimum, "below its minimum, so not drawn",
              f"{len(entries)} of {minimum}, carried to {to.get('ref')}")
    if v.get("revealed_seed") or d.get("winning_tickets"):
        rep.add("FAIL", "carried over", "a carried draw publishes a seed or winners")
    if events is not None:
        mine = [_payload(e) for e in sorted(events, key=lambda e: e["seq"]) if e.get("type") == "competition.carried"
                and _payload(e).get("competition") == ref]
        p = mine[-1] if mine else {}
        rep.check(bool(mine) and p.get("entries_hash") == v["entries_hash"] and p.get("entries_count") == len(entries)
                  and p.get("carried_to") == to.get("ref") and p.get("min_entries") == minimum,
                  "competition.carried on the audit chain", str(p.get("carried_to")))
    rep.add("SKIP", "end draw", f"carried over to {to.get('ref')}: nothing drawn, the seed is never revealed")
    return rep


def _verify_carried_in(rep: Report, d: dict, ref: str, entries, others) -> None:
    """Spec 13.4: each draw carried into this one is in it exactly, checked against its own record."""
    for p in d.get("carried_in") or []:
        prev = (others or {}).get(p.get("ref"))
        if prev is None:
            rep.add("SKIP", f"carried from {p.get('ref')}", "its record isn't among the records given")
            continue
        prev = unwrap(prev)
        try:
            h = entries_hash("VERITY-3", p["ref"], prev.get("entries") or [])
            why = (f"{p['ref']}'s list doesn't hash to its frozen value" if h != p.get("entries_hash") or h != prev["verity"].get("entries_hash")
                   else carry_problem(p["ref"], prev.get("entries") or [], ref, entries or []))
        except InputError as e:
            why = str(e)
        rep.check(why is None, f"entries carried from {p['ref']}", why or f"all {p.get('entries_count')} in this list once each, owner and origin kept")


def verify_record(doc: dict, events: list[dict] | None = None, chain_note: tuple | None = None,
                  bls: bool = True, strict_beacon: bool = False, others: dict | None = None) -> Report:
    """others: other competitions' records by ref (a VERITY-3 draw's carried-in entries are checked against them)."""
    d = unwrap(doc)
    comp, v = d["competition"], d["verity"]
    if events is None and isinstance(d.get("audit"), list):
        events = d["audit"]  # the record's own audit events (the package embeds them)
    ref = comp.get("ref")
    rep = Report(f"{ref} ({comp.get('slug')}) status={comp.get('status')}")

    # 1. spec
    raw_spec = v.get("spec")
    spec = raw_spec or "VERITY-1"
    if spec not in SPECS:
        rep.add("FAIL", "spec", f"unknown spec {raw_spec!r}")
        return rep
    rep.add("PASS", "spec", f"{spec}" + ("" if raw_spec else " (missing: VERITY-1 by the spec's rule)"))
    eng = ENGINES[spec]
    if comp.get("status") == "void":
        # Section 5.4: a competition with no entries at closing time is void and nothing is drawn.
        rep.check(not d.get("entries") and not comp.get("tickets_sold") and not d.get("winning_tickets"),
                  "void: no entries and no winners", f"tickets_sold={comp.get('tickets_sold')}")
        rep.add("SKIP", "status", "void: nothing drawn, the seed is never revealed")
        return rep
    if comp.get("status") == "carried":
        return _verify_carried(rep, d, ref, events)
    if comp.get("status") != "drawn":
        rep.add("SKIP", "status", "not drawn: nothing to verify yet (seed and table are withheld)")
        return rep

    # drand parameters in the record must be the spec's (never trust the record for them)
    dr = d.get("drand") or {}
    if dr:
        rep.check(dr.get("chain_hash") == drand.CHAIN_HASH and dr.get("public_key") == drand.PUBLIC_KEY
                  and dr.get("genesis_time") == drand.GENESIS and dr.get("period") == drand.PERIOD,
                  "drand parameters are the spec's (chain hash, key, genesis, period)")

    # 2. commitment
    seed = v.get("revealed_seed")
    try:
        ok = commitment(seed) == v.get("commitment")
    except InputError as e:
        ok = False
        rep.add("FAIL", "revealed seed", str(e))
    rep.check(ok, "SHA-256(revealed_seed) == commitment")
    if not ok:
        return rep

    # 3. instant-win table
    prizes = d.get("instant_prizes") or []
    if prizes:
        try:
            pl = [(p.get("prize", p.get("key")), p["quantity"]) for p in prizes]
            t = eng.instant_table(seed, ref, comp["max_tickets"], pl)
            rep.check(t["instant_table_hash"] == v.get("instant_table_hash"), "instant table hash",
                      f"{len(t['table'])} rows, {t['instant_table_hash'][:16]}...")
            published = sorted((r["ticket"], r["prize"]) for r in (d.get("instant_table") or []))
            mine = sorted((tk, pk) for tk, pk, _ in t["table"])
            rep.check(published == mine, "instant table rows equal the published table",
                      f"{len(published)} published")
        except InputError as e:
            rep.add("FAIL", "instant table", str(e))
    else:
        rep.add("SKIP", "instant table", "no instant prizes")
        if v.get("instant_table_hash"):
            rep.add("FAIL", "instant table", "a table hash is published but no instant prizes")

    # 4. entries and the end draw
    entries = d.get("entries")
    k = v.get("winner_count") or 0
    ent_hash = None
    if v.get("entries_hash") is not None:
        try:
            ent_hash = entries_hash(spec, ref, entries or [])
            rep.check(ent_hash == v["entries_hash"], "entries hash of the published entries",
                      f"{len(entries or [])} entries" + ("" if k else " (no end draw; checked anyway)"))
        except InputError as e:
            rep.add("FAIL", "entries", str(e))
        rep.check(v.get("entries_count") == len(entries or []), "entries_count matches the list",
                  str(v.get("entries_count")))
        if v.get("min_entries"):
            rep.check(len(entries or []) >= v["min_entries"], "at least its minimum, so drawn",
                      f"{len(entries or [])} of {v['min_entries']}")
        if spec == "VERITY-3":
            _verify_carried_in(rep, d, ref, entries, others)
    elif k >= 1:
        rep.add("FAIL", "entries hash", "end draw without an entries hash")

    # 4b. instant prizes added after launch (section 17)
    _verify_additions(rep, d, ref, entries or [], events or [], bls)

    # 4c. the hunt board (section 18)
    _verify_hunt(rep, d, ref, events if isinstance(d.get("audit"), list) else None)

    # 4d. allocation mode (section 9) and growing prizes (section 20)
    _verify_allocation(rep, d)
    _verify_prize_formulas(rep, d, events if isinstance(d.get("audit"), list) else None)
    _verify_prize_choice(rep, d, events if isinstance(d.get("audit"), list) else None)
    _verify_boosts(rep, d, events if isinstance(d.get("audit"), list) else None)

    main_tickets = None
    external = v.get("draw_method") == "external"
    if k >= 1 and external:
        main_tickets = _verify_external(rep, d, ref, entries or [])
    elif k >= 1:
        src = v.get("beacon_source")
        sig, rnd = v.get("beacon_signature"), v.get("beacon_randomness")
        if src == "drand-quicknet":
            r = v.get("beacon_round")
            ok = isinstance(sig, str) and isinstance(rnd, str) and len(sig) == 96 and drand.randomness_of(sig) == rnd
            rep.check(ok, "beacon_randomness == SHA-256(signature)")
            if bls and drand.bls_available():
                rep.check(drand.verify_round(r, sig or ""), "drand BLS signature (bls-unchained-g1-rfc9380)",
                          f"round {r}, {drand.library_version()}")
            else:
                rep.add("SKIP", "drand BLS signature", "py_ecc not installed" if bls else "--no-bls")
            closed = parse_time(v["closed_at"])
            rep.check(isinstance(r, int) and drand.round_time(r) > closed, "round_time(beacon_round) > closed_at",
                      f"{drand.round_time(r) if isinstance(r, int) else '?'} > {closed}")
            if v.get("beacon_late"):
                rep.add("WARN", "late round", f"beacon_late: round {r}, planned {v.get('beacon_planned_round')}, "
                        f"closed_at {v['closed_at']}, closes_at {comp.get('closes_at')}, "
                        f"closed_late_seconds {v.get('closed_late_seconds')}")
                # Section 4.3: earliest = round_at(close + 9) (VERITY_DRAND_AHEAD), used only when the
                # planned round is no longer ahead of it.
                earliest = drand.round_at(closed + 9)
                planned = v.get("beacon_planned_round")
                ok = r == earliest and (planned is None or planned < earliest)
                rep.add("PASS" if ok else "WARN", "late round is round_at(closed_at + 9), after the planned one",
                        f"round_at gives {earliest}")
            elif v.get("draw_now"):
                # Spec 16.1, "close & draw now": the first round safely after the close, never a later one:
                # no more than commit_ahead_seconds (+ 30 s for drand's latest round and the relay) after it.
                ahead = max(3, int((d.get("drand") or {}).get("commit_ahead_seconds") or 0))
                rep.check(isinstance(r, int) and drand.round_time(r) <= closed + ahead + 30,
                          "close & draw now used the next round after the close", f"round {r}")
            else:
                rep.check(r == v.get("beacon_planned_round"), "beacon_round == beacon_planned_round", str(r))
            # Section 4.2 (not a section 7 step): the planned round is round_at(closes_at + 60).
            # An audited extension or a different VERITY_DRAND_CLOSE_DELAY changes it, so only a WARN.
            if comp.get("closes_at") and v.get("beacon_planned_round") is not None:
                want = drand.round_at(parse_time(comp["closes_at"]) + 60)
                if want == v["beacon_planned_round"]:
                    rep.add("PASS", "planned round is round_at(closes_at + 60)", str(want))
                else:
                    rep.add("WARN", "planned round is round_at(closes_at + 60)",
                            f"planned {v['beacon_planned_round']}, round_at gives {want} (extended, or another close delay?)")
        else:
            rep.add("FAIL" if strict_beacon else "WARN", "beacon source",
                    f"{src!r} is not drand quicknet: the public randomness can't be checked "
                    "(refused in production by the spec, section 4.4)")
        try:
            res = eng.draw(seed, ref, entries or [], rnd, k)
            rep.check(res["draw_seed"] == v.get("draw_seed"), "draw_seed", res["draw_seed"][:16] + "...")
            tickets = [w["ticket"] for w in res["winners"]]
            rep.check(tickets == d.get("winning_tickets"), f"winning tickets (k={k}), in order", str(tickets))
            main_tickets = tickets
        except InputError as e:
            rep.add("FAIL", "draw", str(e))
        if d.get("forfeits"):
            rep.add("WARN", "forfeits", json.dumps(d["forfeits"])[:200])
    else:
        # Fails closed: a competition launched with end prizes has an end draw, whatever winner_count says.
        launched = next((e.get("payload", {}).get("winner_count") for e in (events or []) if e.get("type") == "competition.published"), 0) or 0
        if comp.get("end_prizes") or launched:
            rep.add("FAIL", "end draw", "launched with end prizes, but the record has no winner count")
        rep.add("SKIP", "end draw", "winner_count is 0")
        if d.get("winning_tickets"):
            rep.add("FAIL", "end draw", "winning tickets published with winner_count 0")

    # Redraws (spec 5.6.3): R1 as position k + 1 of the main draw, R2 by its own stream and round.
    if k >= 1:
        verify_redraws(rep, d, ref, entries or [], k, main_tickets, v.get("draw_seed"), events,
                       bls=bls, strict_beacon=strict_beacon)
    elif d.get("redraws"):
        rep.add("FAIL", "redraws", "redraws published for a competition with no end draw")

    # 5. audit chain
    if events is None:
        rep.add("SKIP", "audit chain", "no audit events given")
        return rep
    if chain_note:
        rep.add(*chain_note)
    mine = [e for e in events if _payload(e).get("competition") == ref]
    bad = [e["seq"] for e in mine if event_hash(e) != e["hash"]]
    rep.check(not bad, "this competition's audit events re-hash", f"{len(mine)} events" + (f", bad {bad[:5]}" if bad else ""))
    by_type = {}
    for e in sorted(mine, key=lambda e: e["seq"]):
        by_type.setdefault(e["type"], []).append(_payload(e))
    pub = by_type.get("competition.published", [None])[0]
    if pub is None:
        rep.add("SKIP" if len(mine) >= 200 else "FAIL", "competition.published",
                "not in the events given (the public API returns the latest 200)" if len(mine) >= 200 else "missing")
    else:
        rep.check(pub.get("commitment") == v.get("commitment"), "commitment at publish")
        rep.check(pub.get("draw_method", "verity") == v.get("draw_method", "verity"), "draw method at publish")
        if "spec" in pub:
            rep.check(pub["spec"] == spec, "spec at publish", pub["spec"])
        elif spec != "VERITY-1":
            rep.add("FAIL", "spec at publish", "a VERITY-2 record with no spec at publish")
        else:
            rep.add("PASS", "spec at publish", "not recorded (pre-VERITY-2 event): VERITY-1")
        if prizes:
            if pub.get("instant_table_hash") is not None:
                rep.check(pub["instant_table_hash"] == v.get("instant_table_hash"), "table hash at publish")
            pp = [(p.get("key"), p.get("quantity")) for p in (pub.get("instant_prizes") or [])]
            if pp:
                rep.check(pp == [(p.get("prize", p.get("key")), p["quantity"]) for p in prizes],
                          "instant prizes (key, quantity, order) at publish")
            if "max_tickets" in pub:
                rep.check(pub["max_tickets"] == comp["max_tickets"], "max_tickets at publish")
    # The planned drand round (spec 4.2): fixed at publish, changed only by an audited extension.
    # The record's planned round must be the latest one on the chain, and an on-time close must use it.
    planned_evs = [_payload(e) for e in sorted(mine, key=lambda e: e["seq"])
                   if e["type"] in ("competition.published", "competition.extended", "competition.updated")
                   and _payload(e).get("beacon_planned_round") is not None]
    if k >= 1 and planned_evs:
        on_chain = planned_evs[-1]["beacon_planned_round"]
        rep.check(on_chain == v.get("beacon_planned_round"), "planned round on the chain",
                  f"chain {on_chain}, record {v.get('beacon_planned_round')}")
        if not v.get("beacon_late") and not v.get("draw_now"):
            rep.check(v.get("beacon_round") == on_chain, "on-time close used the planned round",
                      f"round {v.get('beacon_round')}, planned {on_chain}")
    # Independent timestamps of the close (spec 4.3, threat model G-8): an RFC 3161 time must be
    # before the drand round was published. (The TSA's signature: openssl ts -verify on the token.)
    import datetime as _dt
    wits = [w for w in (d.get("close_witnesses") or []) if w.get("kind") == "rfc3161" and w.get("ok") and w.get("witnessed_at")]
    if wits and k >= 1 and v.get("beacon_source") == "drand-quicknet" and v.get("beacon_round"):
        from .drand import round_time as _round_time
        r_at = _round_time(int(v["beacon_round"]))
        times = [int(_dt.datetime.strptime(w["witnessed_at"], "%Y-%m-%dT%H:%M:%SZ").replace(tzinfo=_dt.timezone.utc).timestamp()) for w in wits]
        rep.check(all(t < r_at for t in times), "close timestamped before the round",
                  f"timestamp {wits[0]['witnessed_at']}, round published {r_at}")
    closed_ev = by_type.get("competition.closed", [None])[-1]
    if closed_ev is None:
        rep.add("FAIL", "competition.closed", "missing")
    else:
        rep.check(closed_ev.get("entries_hash") == v.get("entries_hash")
                  and closed_ev.get("entries_count") == v.get("entries_count"), "entries hash and count at close")
        if k >= 1:
            rep.check(closed_ev.get("beacon_round") == v.get("beacon_round")
                      and bool(closed_ev.get("beacon_late")) == bool(v.get("beacon_late")), "beacon round at close")
        rep.check(bool(closed_ev.get("draw_now")) == bool(v.get("draw_now"))
                  and closed_ev.get("draw_method", "verity") == v.get("draw_method", "verity"), "draw method at close")
        if external:
            ext = v.get("external") or {}
            rep.check(closed_ev.get("external_seal") == ext.get("seal") and closed_ev.get("external_tool") == ext.get("tool"),
                      "random number tool on the close record")
    if k >= 1:
        dc = by_type.get("draw.completed", [None])[0]
        if dc is None:
            rep.add("FAIL", "draw.completed", "missing")
        else:
            rep.check(dc.get("server_seed") == seed and dc.get("draw_seed") == v.get("draw_seed")
                      and dc.get("beacon_randomness") == v.get("beacon_randomness")
                      and dc.get("beacon_signature") == v.get("beacon_signature"),
                      "seed, draw seed and beacon at draw")
            # Section 7 step 5: draw.completed's winning_tickets, then each R1 draw.redrawn's
            # winning_ticket, are the published winners (R2 doesn't change winner_count).
            r1 = [p.get("winning_ticket") for p in by_type.get("draw.redrawn", []) if p.get("protocol") is None]
            rep.check(isinstance(dc.get("winning_tickets"), list)
                      and dc["winning_tickets"] + r1 == d.get("winning_tickets"),
                      "winning tickets at draw" + (f" (+ {len(r1)} R1 redraws)" if r1 else ""))
            if "spec" in dc:
                rep.check(dc["spec"] == spec, "spec at draw")
            if external:
                ext = v.get("external") or {}
                rep.check(dc.get("method") == "external" and dc.get("livestream_url") == ext.get("livestream_url")
                          and dc.get("external_seal") == ext.get("seal") and dc.get("entries_hash") == v.get("entries_hash"),
                          "external result on the audit chain (ticket, livestream link, seal)")
    else:
        fin = (by_type.get("competition.finished") or by_type.get("draw.completed") or [None])[0]
        if fin is None:
            rep.add("FAIL", "seed at the end", "no competition.finished event")
        else:
            rep.check(fin.get("server_seed") == seed, "seed revealed at the end matches")
    paid = by_type.get("order.paid", [])
    # Spec 13.3: a carried order keeps the owner tag of the order it came from (checked by the carry, 13.4).
    wrong = [p.get("order") for p in paid if p.get("order") and p.get("source") != "carried"
             and p.get("owner_tag") not in (None, owner_tag(p["order"]))]
    if paid:
        rep.check(not wrong, "owner tags of order.paid events (section 3 formula)",
                  f"{len(paid)} orders" + (f", wrong {wrong[:3]}" if wrong else ""))
    return rep


# --- redraws (spec 5.6) ------------------------------------------------------------------------

REDRAW_EVENTS = ("draw.winner_forfeited", "draw.redraw_scheduled", "draw.redrawn")
R2_SCHEDULE_FIELDS = {"forfeited_ticket": int, "position": int, "forfeit_seq": int, "forfeit_hash": str,
                      "eligible_count": int, "eligible_hash": str, "scheduled_at": str, "schedule_seq": int,
                      "beacon_source": str, "beacon_late": bool}
R2_ROUND_FIELDS = {"beacon_planned_round": int, "beacon_round": int}  # null with the local demo beacon
R2_DONE_FIELDS = {"beacon_randomness": str, "redraw_seed": str, "index": int, "winning_ticket": int}
# Fields of draw.redraw_scheduled (5.6.1 step 4) and draw.redrawn (5.6.2) that the record repeats.
SCHEDULE_EVENT_FIELDS = ("forfeit_seq", "forfeit_hash", "eligible_count", "eligible_hash", "scheduled_at",
                         "beacon_source", "beacon_planned_round", "beacon_round", "beacon_late",
                         "drand_latest_round", "ms_since_latest")
MIN_CLOSE_DELAY = 60  # 5.6.3 step 3: the published minimum
MIN_AHEAD = 3         # 4.3: VERITY_DRAND_AHEAD, at least 3 seconds
REDRAWN_EVENT_FIELDS = ("beacon_source", "beacon_round", "beacon_randomness", "beacon_signature", "redraw_seed",
                        "eligible_count", "index", "position", "forfeited_ticket", "winning_ticket",
                        "ran_late_seconds")


def _verify_allocation(rep: "Report", d: dict) -> None:
    """Section 9: instant prizes only with random numbers (sequential or chosen ones could be aimed)."""
    mode = (d.get("verity") or {}).get("ticket_allocation") or "random"
    instant = bool(d.get("instant_prizes") or d.get("instant_additions") or d.get("instant_table"))
    if mode not in ("random", "sequential", "chosen"):
        rep.add("FAIL", "ticket allocation", f"unknown mode {mode}")
    elif instant and mode != "random":
        rep.add("FAIL", "ticket allocation", f"{mode} numbers with instant prizes: the numbers must be random")


def prize_value(formula: dict, entries: int, price_pence: int) -> int:
    """Section 20 (VERITY-PRIZE-1): min(cap, base + floor(entries * price * bp / 10000))."""
    value = formula["base_pence"] + (max(0, entries) * max(0, price_pence) * formula["per_entry_bp"]) // 10000
    cap = formula.get("cap_pence")
    return value if cap is None else min(cap, value)


def _formula_ok(f) -> bool:
    def whole(x):
        return isinstance(x, int) and not isinstance(x, bool)
    if not isinstance(f, dict) or not whole(f.get("base_pence")) or not whole(f.get("per_entry_bp")):
        return False
    cap = f.get("cap_pence")
    return f["base_pence"] >= 0 and 1 <= f["per_entry_bp"] <= 10000 and (cap is None or (whole(cap) and cap >= f["base_pence"]))


def _verify_prize_formulas(rep: "Report", d: dict, events) -> None:
    c, v = d.get("competition") or {}, d.get("verity") or {}
    prizes = [p for p in (c.get("end_prizes") or []) if isinstance(p.get("formula"), dict)]
    evs = events or []
    published = next((e.get("payload") or {} for e in evs if e.get("type") == "competition.published"), None)
    closes = [e.get("payload") or {} for e in evs if e.get("type") == "competition.closed"]
    closed = closes[-1] if closes else None
    if not prizes:
        if closed is not None and closed.get("prize_values"):
            rep.add("FAIL", "growing prizes", "the close fixed prize values but the record has no formula")
        return
    if not all(_formula_ok(p["formula"]) for p in prizes):
        rep.add("FAIL", "growing prizes", "a prize formula is malformed")
        return
    is_closed = v.get("entries_count") is not None and v.get("entries_hash") is not None
    n, price = int(v.get("entries_count") or 0), int(c.get("ticket_price_pence") or 0)
    expected = [{"position": int(p.get("position", 0)),
                 "value_pence": prize_value(p["formula"], n, price) if is_closed else p["formula"]["base_pence"]} for p in prizes]
    ok = all(p.get("value_pence") == e["value_pence"] for p, e in zip(prizes, expected))

    def tup(f):
        return (f.get("base_pence"), f.get("per_entry_bp"), f.get("cap_pence"))
    if published is not None:
        chain = sorted((int(p["position"]), tup(p["formula"])) for p in (published.get("end_prizes") or []) if isinstance(p.get("formula"), dict))
        ok = ok and chain == sorted((int(p["position"]), tup(p["formula"])) for p in prizes)
    if closed is not None and is_closed:
        got = [{"position": int(x["position"]), "value_pence": int(x["value_pence"])} for x in (closed.get("prize_values") or [])]
        ok = ok and got == expected
    rep.check(ok, "growing prizes re-computed",
              f"{len(prizes)} fixed at the close from {n} entries" if is_closed else f"{len(prizes)} at their base until the close")


def allocate_choice(quantities: list, rankings: list) -> list:
    """Section 21 (VERITY-CHOICE-1): in draw order, the first option in the ranking with one left, else the first
    option with one left."""
    left = list(quantities)
    out = []
    for ranking in rankings:
        pick = next((o for o in ranking if 1 <= o <= len(left) and left[o - 1] > 0), None)
        if pick is None:
            pick = next((i + 1 for i, n in enumerate(left) if n > 0), None)
        if pick is None:
            raise InputError("more winners than prizes in the pool")
        left[pick - 1] -= 1
        out.append(pick)
    return out


def _verify_prize_choice(rep: "Report", d: dict, events) -> None:
    v = d.get("verity") or {}
    pc = v.get("prize_choice")
    evs = events or []
    published = next((e.get("payload") or {} for e in evs if e.get("type") == "competition.published"), None)
    done = next((e.get("payload") or {} for e in evs if e.get("type") == "draw.completed"), None)
    name = "prize choice re-allocated"
    if not isinstance(pc, dict):
        if (published or {}).get("prize_choice") is not None or (done or {}).get("prize_allocation") is not None:
            rep.add("FAIL", name, "Prize Choice is on the chain but not in the record")
        return

    def tup(o):
        return (o.get("option"), o.get("name"), o.get("value_pence"), o.get("quantity"))
    options = list(pc.get("options") or [])
    names = [o.get("name") for o in options]
    ok = bool(options) and len(set(names)) == len(names) and [o.get("option") for o in options] == list(range(1, len(options) + 1)) \
        and all(isinstance(o.get("quantity"), int) and o["quantity"] >= 1 for o in options)
    if ok and published is not None:
        ok = [tup(o) for o in ((published.get("prize_choice") or {}).get("options") or [])] == [tup(o) for o in options]
    alloc = pc.get("allocations")
    detail = f"{len(options)} options"
    if ok and isinstance(alloc, list):
        rankings = [[int(x) for x in (a.get("ranking") or [])] for a in alloc]
        ok = all(len(set(r)) == len(r) and all(1 <= x <= len(options) for x in r) for r in rankings)
        ok = ok and [a.get("ticket") for a in alloc] == list(d.get("winning_tickets") or []) \
            and [a.get("position") for a in alloc] == list(range(1, len(alloc) + 1))
        if ok:
            try:
                ok = allocate_choice([o["quantity"] for o in options], rankings) == [a.get("option") for a in alloc]
            except InputError:
                ok = False
        if ok and events is not None:
            for a, r in zip(alloc, rankings):
                on_chain = []
                for e in evs:
                    if e.get("type") == "order.paid" and a.get("ticket") in ((e.get("payload") or {}).get("tickets") or []):
                        on_chain = [int(x) for x in ((e.get("payload") or {}).get("ranking") or [])]
                ok = ok and on_chain == r
            ok = ok and done is not None and [(x.get("position"), x.get("ticket"), x.get("option")) for x in (done.get("prize_allocation") or [])] \
                == [(a.get("position"), a.get("ticket"), a.get("option")) for a in alloc]
        detail = f"{len(alloc)} winners from {len(options)} options"
    rep.check(ok, name, detail)


def _verify_boosts(rep: "Report", d: dict, events) -> None:
    """Section 22 (VERITY-BOOST-1): each boost announced on the chain no later than it starts, as published, and no
    two boosts on the same prize at once."""
    boosts = list(d.get("instant_boosts") or [])
    evs = [e for e in (events or []) if e.get("type") == "instant.boosted"]
    if not boosts and not evs:
        return

    def ts(x):
        try:
            return datetime.strptime(x, "%Y-%m-%dT%H:%M:%SZ").replace(tzinfo=timezone.utc).timestamp()
        except (TypeError, ValueError):
            return None

    def whole(x):
        return isinstance(x, int) and not isinstance(x, bool)
    ok = events is None or len(evs) == len(boosts)
    for i, b in enumerate(boosts):
        m, a = b.get("multiplier_bp"), b.get("add_pence")
        s, e = ts(b.get("starts_at")), ts(b.get("ends_at"))
        ok = ok and b.get("boost") == i + 1 and ((m is None) != (a is None)) \
            and (m is None or (whole(m) and 10000 < m <= 100000)) and (a is None or (whole(a) and a >= 1)) \
            and s is not None and e is not None and e > s and bool(b.get("prizes"))
        for o in boosts[:i]:
            if set(o.get("prizes") or []) & set(b.get("prizes") or []) and (ts(o.get("starts_at")) or 0) < (e or 0) and (s or 0) < (ts(o.get("ends_at")) or 0):
                ok = False
        if events is not None:
            ev = evs[i] if i < len(evs) else None
            p = (ev or {}).get("payload") or {}
            announced = ts((ev or {}).get("occurred_at"))
            ok = ok and ev is not None and p.get("boost") == b.get("boost") and list(p.get("prizes") or []) == list(b.get("prizes") or []) \
                and p.get("multiplier_bp") == m and p.get("add_pence") == a and p.get("starts_at") == b.get("starts_at") \
                and p.get("ends_at") == b.get("ends_at") and p.get("reason") == b.get("reason") \
                and announced is not None and s is not None and announced <= s
    rep.check(ok, "instant-win boosts announced before they start", f"{len(boosts)} boost{'' if len(boosts) == 1 else 's'}")


def _verify_hunt(rep: "Report", d: dict, ref: str, events) -> None:
    """Section 18: committed on the chain before any ticket, prize list matches its fingerprint, every pick on the chain
    as published (one per number and per symbol win), and once revealed the seed opens the commitment, the map
    re-derives, every pick is the prize behind its number and no pick came after the reveal."""
    h = d.get("hunt")
    chain = events or []
    of = lambda t: [e for e in chain if e.get("type") == t]
    committed = of("hunt.committed")
    if not isinstance(h, dict):
        if committed:
            rep.add("FAIL", "hunt", "a hunt is on the chain but not in the record")
        return
    size = h.get("size")
    prizes = h.get("prizes") or []
    symbol = str(h.get("symbol") or "")
    numbered = all(p.get("prize") == i + 1 for i, p in enumerate(prizes))
    ph = hunt1.prizes_hash(ref, symbol, [(str(p.get("name", "")), int(p.get("value_pence", 0))) for p in prizes])
    rep.check(isinstance(size, int) and size >= 1 and len(prizes) == size and numbered and ph == h.get("prizes_hash"),
              "hunt prizes match their fingerprint", f"{size} numbers")
    picks = h.get("picks") or []
    nums = [p.get("number") for p in picks]
    tix = [p.get("ticket") for p in picks]
    ok = len(set(nums)) == len(picks) and len(set(tix)) == len(picks) and all(
        isinstance(p.get("number"), int) and 1 <= p["number"] <= size and isinstance(p.get("prize"), int) and 1 <= p["prize"] <= size for p in picks)
    table = d.get("instant_table")
    if isinstance(table, list):
        symbols = {r.get("ticket") for r in table if r.get("prize") == symbol}
        ok = ok and all(t in symbols for t in tix)
    rep.check(ok, "hunt picks", f"{len(picks)} picked, one per number and per symbol win")
    if events is not None:
        c0 = committed[0].get("payload") if committed else None
        first_order = min([e.get("seq") for e in of("order.paid")] or [float("inf")])
        listed = [{"prize": p.get("prize"), "name": p.get("name"), "value_pence": p.get("value_pence")} for p in prizes]
        ok_chain = (len(committed) == 1 and isinstance(c0, dict) and committed[0].get("seq") < first_order
                    and c0.get("symbol") == symbol and c0.get("size") == size and c0.get("commitment") == h.get("commitment")
                    and c0.get("prizes_hash") == h.get("prizes_hash") and canonical_json(c0.get("prizes")) == canonical_json(listed))
        rep.check(ok_chain, "hunt committed before any ticket", "on the audit chain")
        on_chain = of("hunt.picked")
        by_number = {(e.get("payload") or {}).get("number"): e.get("payload") or {} for e in on_chain}
        revealed_seq = min([e.get("seq") for e in of("hunt.revealed")] or [float("inf")])
        ok_same = (len(on_chain) == len(picks) and len(by_number) == len(picks)
                   and all(by_number.get(p.get("number"), {}).get("ticket") == p.get("ticket")
                           and by_number.get(p.get("number"), {}).get("prize") == p.get("prize") for p in picks)
                   and all(e.get("seq") < revealed_seq for e in on_chain))
        rep.check(ok_same, "hunt picks on the chain", "each recorded as it was made")
    seed = h.get("seed")
    if seed is None:
        rep.add("SKIP", "hunt map", "revealed when the hunt ends")
        return
    revealed = of("hunt.revealed")
    if not rep.check(isinstance(seed, str) and hunt1.commitment(seed) == h.get("commitment")
                     and (events is None or (revealed and (revealed[0].get("payload") or {}).get("seed") == seed)),
                     "hunt seed matches its commitment"):
        return
    try:
        m = hunt1.hunt_map(seed, ref, size)
    except ValueError as e:
        rep.add("FAIL", "hunt map", str(e))
        return
    rep.check(m == list(h.get("map") or []) and all(m[p["number"] - 1] == p["prize"] for p in picks),
              "hunt map re-derived from the seed", "every pick is the prize behind its number")


def _verify_additions(rep: "Report", d: dict, ref: str, entries, events, bls: bool) -> None:
    """Section 17: every addition matches its commitment on the chain, left out exactly the earlier winning numbers plus
    tickets on the list, its window is tickets on the list, its round was still to come, and its table re-derives."""
    adds = d.get("instant_additions") or []
    on_chain = [e for e in events if e.get("type") == "instant.prizes_committed"]
    if not adds and not on_chain:
        return
    if not rep.check(len(adds) == len(on_chain), "instant prize additions on the chain", f"{len(adds)} in the record, {len(on_chain)} on the chain"):
        return

    def ev(kind, n):
        for e in events:
            if e.get("type") == kind and (e.get("payload") or {}).get("addition") == n:
                return e["payload"]
        return None

    tickets = {e["ticket"] for e in entries}
    winning = [r["ticket"] for r in (d.get("instant_table") or [])]
    for a in adds:
        n = a.get("addition")
        label = f"instant prize addition {n}"
        prizes = [{"key": p["prize"], "name": p["name"], "quantity": p["quantity"], "value_pence": p["value_pence"]} for p in a.get("prizes") or []]
        c = ev("instant.prizes_committed", n)
        ok = c is not None and c.get("prizes") == prizes and c.get("excluded_hash") == a.get("excluded_hash") \
            and c.get("excluded_count") == a.get("excluded_count") and c.get("beacon_round") == a.get("beacon_round") \
            and c.get("max_tickets") == a.get("max_tickets") and c.get("reason") == a.get("reason")
        if not rep.check(ok, f"{label}: committed on the chain"):
            continue
        if a.get("status") == "abandoned":
            rep.check(ev("instant.prizes_abandoned", n) is not None and not a.get("table"), f"{label}: abandoned, nothing added")
            continue
        added = ev("instant.prizes_added", n)
        excluded, window = a.get("excluded_numbers"), a.get("window_numbers")
        rows = [(r["ticket"], r["prize"]) for r in a.get("table") or []]
        fails = []
        if a.get("status") != "sealed" or added is None or added.get("table_hash") != a.get("table_hash") or added.get("window_hash") != a.get("window_hash") \
                or added.get("beacon_randomness") != a.get("beacon_randomness") or added.get("tickets") != len(rows):
            fails.append("not sealed on the chain as published")
        if not isinstance(excluded, list) or not isinstance(window, list):
            rep.add("FAIL", label, "the numbers it left out are not published")
            continue
        if excluded != sorted(set(excluded)) or add1.list_hash(excluded) != a.get("excluded_hash") or len(excluded) != a.get("excluded_count"):
            fails.append("the excluded numbers don't match their fingerprint")
        if add1.list_hash(window) != a.get("window_hash") or len(window) != a.get("window_count"):
            fails.append("the window doesn't match its fingerprint")
        ex = set(excluded)
        if any(w not in ex for w in winning):
            fails.append("a winning number was not left out")
        if any(x not in tickets and x not in set(winning) for x in excluded):
            fails.append("an excluded number is neither a ticket nor a winning number")
        if any(w not in tickets or w in ex for w in window):
            fails.append("a window number is not a ticket sold after the commit")
        if a.get("beacon_source") == "drand-quicknet":
            r = a.get("beacon_round")
            if not (isinstance(r, int) and drand.round_time(r) > parse_time(a["committed_at"])) or \
                    (a.get("drand_latest_round") is not None and not r > a["drand_latest_round"]):
                fails.append(f"round {r} was not still to come at the commit")
            sig = a.get("beacon_signature") or ""
            if len(sig) != 96 or drand.randomness_of(sig) != a.get("beacon_randomness"):
                fails.append("beacon_randomness != SHA-256(signature)")
            if bls and drand.bls_available() and not drand.verify_round(r, sig):
                fails.append("drand BLS signature")
        else:
            rep.add("WARN", f"{label}: beacon source", f"{a.get('beacon_source')}: not independently verifiable")
        try:
            mine = add1.table(a.get("beacon_randomness"), ref, n, a["max_tickets"], excluded, window, [(p["key"], p["quantity"]) for p in prizes])
            if sorted((t, p) for t, p, _ in mine) != sorted(rows) or add1.table_hash(ref, n, a["max_tickets"], mine) != a.get("table_hash"):
                fails.append("the table doesn't re-derive")
        except (ValueError, KeyError) as e:
            fails.append(str(e))
        rep.check(not fails, f"{label}: re-derived", "; ".join(fails) if fails else f"{len(rows)} prizes on unsold numbers, drand round {a.get('beacon_round')}")
        winning = winning + [t for t, _ in rows]


def _is_type(x, t) -> bool:
    if t is int:
        return isinstance(x, int) and not isinstance(x, bool)
    return isinstance(x, t)


def _protocol(rec) -> str | None:
    p = rec.get("protocol")
    return "R1" if p in (None, "R1") else p


def _differs(a: dict, b: dict, keys) -> list[str]:
    return [k for k in keys if a.get(k) != b.get(k)]


def verify_redraws(rep: Report, d: dict, ref: str, entries, winner_count: int, main_tickets,
                   draw_seed, events, bls: bool = True, strict_beacon: bool = False) -> None:
    """Spec 5.6.3, for each redraw n in order, against the record's redraws[] and the audit events.

    R1 (no protocol): the redraw's winning_ticket is the next position of the main draw.
    R2: forfeit and schedule on the chain, the eligible list, the round rules, the beacon, the stream.
    A scheduled R2 redraw is reported as SCHEDULED. Fails closed: a missing field is a failure.
    """
    recs = d.get("redraws")
    evs = None
    if events is not None:
        evs = sorted((e for e in events if _payload(e).get("competition") == ref), key=lambda e: e["seq"])
    chain = None
    if evs is not None:
        chain = {t: [e for e in evs if e["type"] == t] for t in REDRAW_EVENTS + ("draw.forfeited",)}

    if recs is not None and not isinstance(recs, list):
        rep.add("FAIL", "redraws", "redraws is not a list")
        return
    if not recs:
        if chain is None or not any(chain[t] for t in REDRAW_EVENTS):
            return  # no redraws: nothing more to check (records and output as before R2)
        if chain["draw.winner_forfeited"] or chain["draw.redraw_scheduled"] or \
                any(_payload(e).get("protocol") is not None for e in chain["draw.redrawn"]):
            rep.add("FAIL", "redraws", "the chain has R2 redraw events that the record's redraws[] doesn't list")
            return
        # A record from before redraws[] existed: R1 redraws are taken from the chain.
        rep.add("WARN", "redraws", "the record has no redraws[]: the R1 redraws are taken from the chain")
        recs = []
        for i, e in enumerate(chain["draw.redrawn"], start=1):
            p = _payload(e)
            recs.append({"redraw": i, "protocol": None, "status": "done", "forfeited_ticket": p.get("forfeited_ticket"),
                         "winning_ticket": p.get("winning_ticket"), "position": p.get("position")})

    if main_tickets is None:
        rep.add("FAIL", "redraws", "the main draw didn't re-run, so no redraw can be checked")
        return
    if not isinstance(draw_seed, str):
        rep.add("FAIL", "redraws", "no draw_seed")
        return
    # 5.6: R1 only before redraw_r2_since; a draw.redrawn without protocol "R2" at or after it fails.
    # Old exports have no redraw_r2_since: then only the in-record downgrade checks apply.
    r2_since = d.get("redraw_r2_since")
    if r2_since is not None:
        try:
            r2_since = parse_time(r2_since)
        except (TypeError, ValueError, AttributeError):
            rep.add("FAIL", "redraw_r2_since", f"not an ISO time: {r2_since!r}")
            return
    if chain is not None and r2_since is not None:
        for e in chain["draw.redrawn"]:
            if _payload(e).get("protocol") != "R2" and parse_time(e["occurred_at"]) >= r2_since:
                rep.add("FAIL", "redraw protocol", f"draw.redrawn seq {e['seq']} at {e['occurred_at']} isn't R2, "
                        f"and R2 came in at {d['redraw_r2_since']} (a downgrade to R1)")

    # Events by redraw number. draw.redrawn is numbered in chain order (5.6 "Numbering"): R1 events
    # carry no number of their own.
    by_seq = {e["seq"]: e for e in evs} if evs is not None else {}
    forfeit_by_n, sched_by_n, redrawn_by_n = {}, {}, {}
    if chain is not None:
        for i, e in enumerate(chain["draw.redrawn"], start=1):
            p = _payload(e)
            if p.get("redraw") is not None and p["redraw"] != i:
                rep.add("FAIL", "redraw numbering", f"draw.redrawn seq {e['seq']} says redraw {p['redraw']}, "
                        f"but it is redraw {i} in chain order")
            redrawn_by_n[i] = e
        for t, into in (("draw.winner_forfeited", forfeit_by_n), ("draw.redraw_scheduled", sched_by_n)):
            for e in chain[t]:
                n = _payload(e).get("redraw")
                if n in into:
                    rep.add("FAIL", f"{t} redraw {n}", f"more than one (seq {into[n]['seq']} and {e['seq']})")
                into[n] = e

    n_r1 = sum(1 for r in recs if isinstance(r, dict) and _protocol(r) == "R1")
    k_main = winner_count - n_r1
    if k_main < 1 or len(main_tickets) < winner_count:
        rep.add("FAIL", "redraws", f"winner_count {winner_count} with {n_r1} R1 redraws leaves no main draw")
        return
    won = list(main_tickets[:k_main])                         # W: every ticket that has won a place
    holders = {pos: t for pos, t in enumerate(won, start=1)}  # who holds each place now
    forfeited = set()
    seen_r2 = False
    j_r1 = 0
    last = len(recs)
    if last > r2.MAX_REDRAWS:
        rep.add("WARN", "redraw limit", f"{last} redraws; VERITY_MAX_REDRAWS defaults to {r2.MAX_REDRAWS}")

    for i, rec in enumerate(recs, start=1):
        if not isinstance(rec, dict):
            rep.add("FAIL", f"redraw {i}", "not an object")
            return
        n = rec.get("redraw")
        label = f"redraw {n}"
        if not rep.check(n == i, f"{label}: numbered in order", f"position {i} in redraws[]"):
            return
        proto = _protocol(rec)
        status = rec.get("status")

        if proto == "R1":
            # R1: position k + 1 of the main draw's own shuffle (5.6.3), verified as before R2.
            if seen_r2:
                rep.add("FAIL", f"{label} (R1)", "an R1 redraw after an R2 one: every redraw since R2 is R2 "
                        "(a downgrade would make the replacement known in advance)")
            if chain is None and r2_since is not None:
                rep.add("SKIP", f"{label} (R1): recorded before redraw_r2_since", "no audit events given")
            rep.check(status == "done", f"{label} (R1): status done", str(status))
            want = main_tickets[k_main + j_r1]
            rep.check(rec.get("winning_ticket") == want,
                      f"{label} (R1): winning ticket is position {k_main + j_r1 + 1} of the main draw", str(want))
            if chain is not None:
                ev = redrawn_by_n.get(n)
                if ev is None:
                    rep.add("FAIL", f"{label} (R1): draw.redrawn", "not on the chain")
                else:
                    p = _payload(ev)
                    rep.check(p.get("protocol") is None and p.get("winning_ticket") == rec.get("winning_ticket")
                              and p.get("forfeited_ticket") == rec.get("forfeited_ticket"),
                              f"{label} (R1): draw.redrawn matches the record", f"seq {ev['seq']}")
                if n in forfeit_by_n or n in sched_by_n:
                    rep.add("FAIL", f"{label} (R1)", "an R2 forfeit or schedule exists for it on the chain: "
                            "an R2 redraw published as R1")
            ft = rec.get("forfeited_ticket")
            if ft not in won or ft in forfeited:
                rep.add("WARN", f"{label} (R1): forfeited ticket", f"{ft} is not a current winner")
            won.append(want)
            forfeited.add(ft)
            if _is_type(rec.get("position"), int):
                holders[rec["position"]] = want
            j_r1 += 1
            continue

        if proto != "R2":
            rep.add("FAIL", label, f"unknown protocol {proto!r}")
            return
        seen_r2 = True
        if status not in ("scheduled", "done"):
            rep.add("FAIL", f"{label} (R2): status", f"{status!r}")
            return
        bad = [f for f, t in R2_SCHEDULE_FIELDS.items() if not _is_type(rec.get(f), t)]
        drand_src = rec.get("beacon_source") == "drand-quicknet"
        if drand_src:
            bad += [f for f, t in R2_ROUND_FIELDS.items() if not _is_type(rec.get(f), t)]
        if status == "done":
            bad += [f for f, t in R2_DONE_FIELDS.items() if not _is_type(rec.get(f), t)]
            if drand_src and not _is_type(rec.get("beacon_signature"), str):
                bad.append("beacon_signature")
        for f in ("drand_latest_round", "ms_since_latest"):
            if rec.get(f) is not None and not _is_type(rec[f], int):
                bad.append(f)
        if bad:
            rep.add("FAIL", f"{label} (R2): fields", "missing or of the wrong type: " + ", ".join(bad))
            return
        ft, pos, br = rec["forfeited_ticket"], rec["position"], rec["beacon_round"]

        # Step 1: the forfeit on the chain, and its link to the schedule.
        se = None
        if chain is None:
            rep.add("SKIP", f"{label} (R2): forfeit and schedule on the chain", "no audit events given")
        else:
            fe = by_seq.get(rec["forfeit_seq"])
            fp = _payload(fe) if fe else {}
            rep.check(fe is not None and fe["type"] == "draw.winner_forfeited" and fp.get("redraw") == n
                      and fe["hash"] == rec["forfeit_hash"] and event_hash(fe) == fe["hash"]
                      and forfeit_by_n.get(n) is fe,
                      f"{label} (R2): forfeit event is on the chain (forfeit_seq, forfeit_hash)",
                      f"seq {rec['forfeit_seq']}" + ("" if fe else " not among the events"))
            if fe is not None:
                rep.check(fp.get("forfeited_ticket") == ft and fp.get("position") == pos,
                          f"{label} (R2): forfeit event's ticket and place",
                          f"ticket {fp.get('forfeited_ticket')}, position {fp.get('position')}")
            se = by_seq.get(rec["schedule_seq"])
            if se is None or se["type"] != "draw.redraw_scheduled" or _payload(se).get("redraw") != n \
                    or sched_by_n.get(n) is not se:
                rep.add("FAIL", f"{label} (R2): draw.redraw_scheduled",
                        f"schedule_seq {rec['schedule_seq']} isn't this redraw's schedule on the chain")
                se = None
            else:
                sp = _payload(se)
                diff = _differs(sp, rec, SCHEDULE_EVENT_FIELDS)
                rep.check(sp.get("protocol") == "R2" and not diff and (fe is None or se["seq"] > fe["seq"]),
                          f"{label} (R2): draw.redraw_scheduled links the forfeit and matches the record",
                          f"seq {se['seq']}" + (f", differs in {diff}" if diff else ""))

        rep.check(ft in won and ft not in forfeited, f"{label} (R2): forfeited ticket is a current winner",
                  f"ticket {ft}; W = {sorted(won)[:10]}{'...' if len(won) > 10 else ''}")
        if holders.get(pos) != ft:
            rep.add("WARN", f"{label} (R2): place", f"position {pos} is held by {holders.get(pos)}, not {ft}")

        # Step 2: the eligible list.
        try:
            elig = r2.eligible(entries, won)
            eh = r2.eligible_hash(ref, n, elig)
        except InputError as e:
            rep.add("FAIL", f"{label} (R2): eligible list", str(e))
            return
        rep.check(len(elig) == rec["eligible_count"] and eh == rec["eligible_hash"],
                  f"{label} (R2): eligible list (count and hash)", f"M = {len(elig)}, {eh[:16]}...")

        # Step 3: the round rules, re-run from the schedule event alone (5.6.3 step 3).
        try:
            t = parse_time(rec["scheduled_at"])
        except ValueError:
            rep.add("FAIL", f"{label} (R2): scheduled_at", repr(rec["scheduled_at"]))
            return
        if not drand_src:
            rep.add("FAIL" if strict_beacon else "WARN", f"{label} (R2): beacon source",
                    f"{rec['beacon_source']!r} is not drand quicknet: no round to check, and the public "
                    "randomness can't be checked")
        elif se is None:
            rep.add("SKIP" if chain is None else "FAIL", f"{label} (R2): round rule re-run (5.6.1 step 3)",
                    "needs the draw.redraw_scheduled event (its margins)")
        else:
            sp = _payload(se)
            cd, ah = sp.get("close_delay_seconds"), sp.get("commit_ahead_seconds")
            latest, ms = sp.get("drand_latest_round"), sp.get("ms_since_latest")
            ok = _is_type(cd, int) and _is_type(ah, int) and cd >= MIN_CLOSE_DELAY and ah >= MIN_AHEAD
            rep.check(ok, f"{label} (R2): margins (close delay >= {MIN_CLOSE_DELAY} s, ahead >= {MIN_AHEAD} s)",
                      f"close_delay_seconds {cd!r}, commit_ahead_seconds {ah!r}")
            if ok and latest is not None and ms is None:
                rep.add("FAIL", f"{label} (R2): round rule re-run (5.6.1 step 3)",
                        "drand_latest_round without ms_since_latest")
            elif ok:
                try:
                    want = r2.plan_round(parse_time(sp["scheduled_at"]), cd, ah, latest, ms_since_latest=ms)
                    got = (rec["beacon_planned_round"], rec["beacon_round"], rec["beacon_late"])
                    exp = (want["beacon_planned_round"], want["beacon_round"], want["beacon_late"])
                    rep.check(got == exp, f"{label} (R2): round rule re-run (5.6.1 step 3)",
                              f"planned, round, late: published {got}, re-run {exp}")
                except (InputError, KeyError, TypeError, ValueError) as e:
                    rep.add("FAIL", f"{label} (R2): round rule re-run (5.6.1 step 3)", str(e))
        if drand_src:
            if se is not None:
                occ = parse_time(se["occurred_at"])
                rep.check(drand.round_time(br) > occ, f"{label} (R2): round_time(beacon_round) > schedule occurred_at",
                          f"{drand.round_time(br)} > {occ}")
                if abs(occ - t) > 5:
                    rep.add("WARN", f"{label} (R2): scheduled_at",
                            f"{rec['scheduled_at']} vs the event's {se['occurred_at']}")
            elif chain is None:
                rep.check(drand.round_time(br) > t, f"{label} (R2): round_time(beacon_round) > scheduled_at",
                          "no audit events: scheduled_at stands in for the event's occurred_at")
            if rec.get("round_time") != iso_time(drand.round_time(br)):
                rep.add("WARN", f"{label} (R2): round_time", f"published {rec.get('round_time')!r}, "
                        f"round {br} is at {iso_time(drand.round_time(br))}")
            for w in rec.get("witnesses") or []:
                if not isinstance(w, dict) or w.get("kind") != "rfc3161" or not w.get("ok"):
                    continue
                try:
                    wt = parse_time(w["witnessed_at"])
                except (KeyError, TypeError, ValueError, AttributeError):
                    rep.add("FAIL", f"{label} (R2): RFC 3161 witness", f"bad witnessed_at {w.get('witnessed_at')!r}")
                    continue
                rep.check(wt < drand.round_time(br), f"{label} (R2): schedule timestamped before the round",
                          f"{w['witnessed_at']} < {iso_time(drand.round_time(br))}")
                if se is not None and w.get("imprint") is not None:
                    want = r2.imprint(ref, n, se["seq"], se["hash"], rec["eligible_hash"], br)
                    rep.check(w["imprint"] == want, f"{label} (R2): witness imprint (5.6.1 step 5)", want[:16] + "...")

        if status == "scheduled":
            ok = i == last and (chain is None or n not in redrawn_by_n)
            rep.check(ok, f"{label} (R2): a scheduled redraw is the last and hasn't run",
                      "" if ok else "a later redraw, or a draw.redrawn, exists for a redraw still scheduled")
            when = f"round {br} at {iso_time(drand.round_time(br))}" if drand_src else "no drand round"
            rep.add("SCHEDULED", f"{label} (R2): scheduled, not run yet", f"{when}: neither passed nor failed")
            continue

        # Step 4: the beacon.
        rnd, sig = rec["beacon_randomness"], rec.get("beacon_signature")
        if drand_src:
            sig_ok = len(sig) == 96 and all(c in "0123456789abcdef" for c in sig)
            rep.check(sig_ok and drand.randomness_of(sig) == rnd,
                      f"{label} (R2): beacon_randomness == SHA-256(signature)")
            if bls and drand.bls_available():
                rep.check(drand.verify_round(br, sig), f"{label} (R2): drand BLS signature", f"round {br}")
            else:
                rep.add("SKIP", f"{label} (R2): drand BLS signature", "py_ecc not installed" if bls else "--no-bls")

        # Step 5: the stream.
        try:
            res = r2.redraw(draw_seed, ref, n, rec["forfeit_hash"], entries, won, rnd)
        except InputError as e:
            rep.add("FAIL", f"{label} (R2): redraw", str(e))
            return
        rep.check(res["redraw_seed"] == rec["redraw_seed"], f"{label} (R2): redraw_seed", res["redraw_seed"][:16] + "...")
        rep.check(res["index"] == rec["index"] and res["ticket"] == rec["winning_ticket"],
                  f"{label} (R2): winning ticket is R[index]", f"index {res['index']}, ticket {res['ticket']}")
        # 5.6.2: an entry that has already won has probability 0 (it isn't in R).
        rep.check(rec["winning_ticket"] not in won, f"{label} (R2): the replacement hadn't won",
                  f"ticket {rec['winning_ticket']}")
        if chain is not None:
            ev = redrawn_by_n.get(n)
            if ev is None:
                rep.add("FAIL", f"{label} (R2): draw.redrawn", "not on the chain")
            else:
                p = _payload(ev)
                diff = _differs(p, rec, REDRAWN_EVENT_FIELDS)
                rep.check(p.get("protocol") == "R2" and se is not None and p.get("schedule_seq") == se["seq"]
                          and ev["seq"] > se["seq"] and not diff,
                          f"{label} (R2): draw.redrawn links the schedule and matches the record",
                          f"seq {ev['seq']}, schedule_seq {p.get('schedule_seq')}" + (f", differs in {diff}" if diff else ""))
                ran = parse_time(ev["occurred_at"])
                if not drand_src:
                    pass
                elif ran < drand.round_time(br):
                    rep.add("WARN", f"{label} (R2): ran", f"draw.redrawn at {ev['occurred_at']}, before the round's time")
                elif ran - drand.round_time(br) > 120 and rec.get("ran_late_seconds") is None:
                    rep.add("WARN", f"{label} (R2): ran late",
                            f"{ran - drand.round_time(br)} s after the round, and no ran_late_seconds")
        won.append(rec["winning_ticket"])
        forfeited.add(ft)
        holders[pos] = rec["winning_ticket"]

    if chain is not None:
        listed = set(range(1, last + 1))
        extra = sorted((n for n in set(forfeit_by_n) | set(sched_by_n) | set(redrawn_by_n) if n not in listed),
                       key=str)
        # 5.6.1: with M = 0 or the limit reached there is no draw.winner_forfeited (only draw.forfeited),
        # so any forfeit, schedule or redraw the record doesn't list is a failure.
        if extra:
            rep.add("FAIL", "redraws", f"redraw events on the chain that the record doesn't list: {extra}")


def file_sha256(path: str) -> str:
    with open(path, "rb") as f:
        return hashlib.sha256(f.read()).hexdigest()
