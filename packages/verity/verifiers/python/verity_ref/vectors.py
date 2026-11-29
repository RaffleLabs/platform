"""Run docs/verity/test-vectors.json and test-vectors-v3.json (and the NIST CAVP HMAC_DRBG file)."""

import hashlib
import json

from . import engine_v1, engine_v2, engine_v3, redraw as r2
from .drbg import HmacDrbg
from .entries import (InputError, canonical_entries_v3, carry_problem, commitment, entries_hash, generate_entries,
                      owner_tag, unhex)
from .sampler import below, first_k
from .verify import parse_time

ENGINES = {"VERITY-1": engine_v1, "VERITY-2": engine_v2, "VERITY-3": engine_v3}


def _drbg(case):
    return HmacDrbg(unhex(case["entropy_input"]), unhex(case["nonce"]),
                    unhex(case["personalization_string"]))


def _entries(case):
    if "entries_generator" in case:
        g = case["entries_generator"]
        out = generate_entries(g)
        c = g.get("carried")
        if c:  # test-vectors-v3.json format.entries_generator
            out = [(t, o, c["origin"], f"{c['from_ref']}:{c['from_ticket_start'] + i // c['every']}") if i % c["every"] == 0
                   else (t, o) for i, (t, o) in enumerate(out)]
        return out
    return case["entries"]


def _prizes(case):
    return [(p["prize"], p["quantity"]) for p in case["prizes"]]


def compute(case) -> dict:
    """What this implementation gives for a case, in the shape of case['expected']."""
    kind = case["kind"]
    if kind == "drbg":
        d = _drbg(case)
        outs = []
        for n in case["requests"]:
            b = d.generate(n)
            outs.append(b.hex() if n <= 64 else hashlib.sha256(b).hexdigest())
        return {"outputs": outs}
    if kind == "below":
        d = _drbg(case)
        res = [below(d, n) for n in case["ns"]]
        return {"values": [v for v, _ in res], "discarded": [c for _, c in res]}
    if kind == "first_k":
        return {"values": [v for v, _ in first_k(_drbg(case), case["n"], case["k"])]}
    if kind == "owner_tag":
        return {"owner_tag": owner_tag(case["order_reference"])}
    if kind == "commitment":
        return {"commitment": commitment(case["server_seed"])}
    if kind == "entries_hash":
        try:
            out = {"entries_hash": entries_hash(case["spec"], case["competition_ref"], case["entries"])}
        except InputError:
            return {"error": True}
        if case["spec"] == "VERITY-3":
            out["canonical"] = [list(e) for e in canonical_entries_v3(case["competition_ref"], case["entries"])]
        return out
    if kind == "carry":
        p = case.get("previous")
        return {"entries_hash": entries_hash(case["spec"], case["competition_ref"], case["entries"]),
                "entries_count": len(case["entries"]),
                "carries_previous": None if p is None else
                carry_problem(p["competition_ref"], p["entries"], case["competition_ref"], case["entries"]) is None}
    if kind == "redraw_r2":
        return _redraw_r2(case)
    if kind == "redraw_round":
        return _redraw_round(case)
    eng = ENGINES[case["spec"]]
    if kind in ("draw", "redraw"):
        k = case["winner_count"]
        args = (case["server_seed"], case["competition_ref"], _entries(case), case["beacon_randomness"])
        try:
            r = eng.draw(*args, k)
        except InputError:
            return {"error": True}
        if kind == "draw":
            return {"commitment": r["commitment"], "entries_hash": r["entries_hash"],
                    "draw_seed": r["draw_seed"],
                    "winning_tickets": [w["ticket"] for w in r["winners"]],
                    "winning_index": [w["index"] for w in r["winners"]]}
        r2 = eng.draw(*args, k + 1)
        if [w["ticket"] for w in r2["winners"][:k]] != [w["ticket"] for w in r["winners"]]:
            raise AssertionError("redraw changed earlier positions")
        return {"winning_tickets": [w["ticket"] for w in r["winners"]],
                "redraw_ticket": r2["winners"][k]["ticket"], "draw_seed": r["draw_seed"]}
    if kind == "instant_table":
        r = eng.instant_table(case["server_seed"], case["competition_ref"], case["max_tickets"], _prizes(case))
        return {"table": [list(row) for row in r["table"]], "instant_table_hash": r["instant_table_hash"]}
    raise ValueError(f"unknown case kind {kind!r}")


def _first(case, *names, default=KeyError):
    """Field names in the spec (5.6.3) and in the file's own convention (competition_ref, ...)."""
    for n in names:
        if n in case:
            return case[n]
    if default is KeyError:
        raise KeyError(names[0])
    return default


def _redraw_r2(case) -> dict:
    """spec 5.6.3: ref, draw_seed, n, forfeit_hash, entries (E), won (W), beacon_randomness ->
    eligible_count, eligible_hash, redraw_seed, index, counter, ticket."""
    entries = _entries(case) if ("entries" in case or "entries_generator" in case) else case["E"]
    try:
        r = r2.redraw(
            _first(case, "draw_seed"), _first(case, "ref", "competition_ref"),
            _first(case, "n", "redraw"), _first(case, "forfeit_hash"), entries,
            _first(case, "won", "W", "won_tickets"), _first(case, "beacon_randomness"))
    except InputError:
        return {"error": True}
    return r


def _redraw_round(case) -> dict:
    """spec 5.6.3: scheduled_at, close_delay_seconds, commit_ahead_seconds [, drand_latest_round,
    seconds_since_latest (a number, may be fractional) or ms_since_latest (integer ms)]
    -> beacon_planned_round, beacon_round, beacon_late."""
    t = case["scheduled_at"]
    try:
        if isinstance(t, str):
            t = parse_time(t)
        r = r2.plan_round(t, _first(case, "close_delay_seconds", default=r2.CLOSE_DELAY),
                          _first(case, "commit_ahead_seconds", default=r2.AHEAD),
                          case.get("drand_latest_round"), case.get("seconds_since_latest", 0),
                          case.get("ms_since_latest"))
    except (InputError, ValueError):
        return {"error": True}
    from .drand import round_time
    r["round_time"] = round_time(r["beacon_round"])
    return r


def check_case(case) -> list[str]:
    """Return a list of differences (empty = match)."""
    expected = {k: v for k, v in case["expected"].items() if k != "note"}
    try:
        got = compute(case)
    except Exception as e:  # noqa: BLE001 - report, don't crash the run
        return [f"raised {type(e).__name__}: {e}"]
    diffs = []
    for k, v in expected.items():
        if got.get(k) != v:
            diffs.append(f"{k}: expected {json.dumps(v)[:200]} got {json.dumps(got.get(k))[:200]}")
    return diffs


def run_file(path: str, out=print) -> tuple[int, int]:
    with open(path, encoding="utf-8") as f:
        data = json.load(f)
    passed = failed = 0
    for case in data["cases"]:
        diffs = check_case(case)
        if diffs:
            failed += 1
            out(f"FAIL {case['id']}")
            for d in diffs:
                out(f"     {d}")
        else:
            passed += 1
            out(f"ok   {case['id']}")
    out(f"{passed} matched, {failed} mismatched, {passed + failed} cases")
    return passed, failed


def cavp_case(case) -> bool:
    d = HmacDrbg(unhex(case["entropy_input"]), unhex(case["nonce"]), unhex(case["personalization_string"]))
    n = case["returned_bits_len"] // 8
    d.generate(n)
    return d.generate(n).hex() == case["returned_bits"]
