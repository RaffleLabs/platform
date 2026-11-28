"""Writes tests/fixtures/r2-independent.json: known-answer cases for redraw protocol R2 (spec 5.6),
computed by this clean-room implementation alone, for diffing against the PHP and JS engines.

Every input is derived from SHA-256 of a label, so the file is reproducible:
    python tests/make_r2_independent.py            (from verifiers/python)
The main draws behind the redraws are real VERITY-1 / VERITY-2 draws (spec 5.2, 8) of derived seeds,
so draw_seed has the right shape for each version, and W is what those draws and the earlier
redraws actually picked.
"""

import hashlib
import json
import os
import sys

sys.path.insert(0, os.path.join(os.path.dirname(__file__), ".."))

from verity_ref import drand, engine_v1, engine_v2, redraw as r2, vectors  # noqa: E402
from verity_ref.entries import generate_entries  # noqa: E402

OUT = os.path.join(os.path.dirname(__file__), "fixtures", "r2-independent.json")
ENGINES = {"VERITY-1": engine_v1, "VERITY-2": engine_v2}


def h(label: str) -> str:
    return hashlib.sha256(("r2-independent|" + label).encode("ascii")).hexdigest()


def hint(label: str, mod: int) -> int:
    return int(h(label), 16) % mod


def explicit_entries(name: str, count: int, start: int = 1, step: int = 1, owners: int = 5):
    tags = [h(f"{name}|owner|{j}")[:12] for j in range(owners)]
    return [{"ticket": start + i * step, "owner": tags[hint(f"{name}|who|{i}", owners)]} for i in range(count)]


def scenario(name, spec, k, redraws, *, entries=None, generator=None, forfeit_order=None, ref=None):
    """A main draw (k winners) and `redraws` successive R2 redraws. Yields one case per redraw."""
    ref = ref or "VTY-R2I-" + h(name + "|ref")[:6].upper()
    if generator is not None:
        ent = generate_entries(generator)
    else:
        ent = [(e["ticket"], e["owner"]) for e in entries]
    seed, beacon = h(f"{name}|server_seed"), h(f"{name}|beacon")
    main = ENGINES[spec].draw(seed, ref, ent, beacon, k)
    won = [w["ticket"] for w in main["winners"]]
    holders = list(won)            # holders[position - 1]
    forfeited = set()
    cases = []
    for n in range(1, redraws + 1):
        current = [t for t in holders if t not in forfeited]
        pos_idx = (forfeit_order[n - 1] if forfeit_order else hint(f"{name}|forfeit-pos|{n}", len(current)))
        ft = current[pos_idx]
        fh, rb = h(f"{name}|forfeit_hash|{n}"), h(f"{name}|redraw_beacon|{n}")
        case = {"id": f"r2-{name}-n{n}", "kind": "redraw_r2", "competition_spec": spec,
                "competition_ref": ref, "draw_seed": main["draw_seed"], "n": n, "forfeit_hash": fh,
                "forfeited_ticket": ft, "won": list(won), "beacon_randomness": rb}
        if generator is not None:
            case["entries_generator"] = generator
        else:
            case["entries"] = entries
        res = r2.redraw(main["draw_seed"], ref, n, fh, ent, won, rb)
        case["expected"] = {k_: res[k_] for k_ in ("eligible_count", "eligible_hash", "redraw_seed",
                                                   "index", "counter", "ticket")}
        cases.append(case)
        forfeited.add(ft)
        holders[holders.index(ft)] = res["ticket"]
        won.append(res["ticket"])
    return cases


def with_counter(name, spec, k, entries_count, at_least, tries=200):
    """The first variant of a scenario whose redraw discards at least `at_least` attempts in below()."""
    for v in range(tries):
        c = scenario(f"{name}-v{v}", spec, k, 1, entries=explicit_entries(f"{name}-v{v}", entries_count))[0]
        if c["expected"]["counter"] >= at_least:
            c["id"] = f"r2-{name}-n1"
            return c
    raise RuntimeError("no variant found")


def error_case(cid, case, note, **changes):
    c = json.loads(json.dumps(case))
    c.update(changes)
    c["id"] = cid
    c["expected"] = {"error": True, "note": note}
    assert vectors.compute(c) == {"error": True}, cid
    return c


def round_case(cid, scheduled_at, close_delay=60, ahead=9, latest=None, since=None, note="", ms=None):
    t = scheduled_at
    case = {"id": cid, "kind": "redraw_round", "scheduled_at": t,
            "close_delay_seconds": close_delay, "commit_ahead_seconds": ahead}
    if latest is not None:
        case["drand_latest_round"] = latest
        if ms is not None:
            case["ms_since_latest"] = ms
        else:
            case["seconds_since_latest"] = since
    r = r2.plan_round(t, close_delay, ahead, latest, since, ms_since_latest=ms)
    case["expected"] = {"beacon_planned_round": r["beacon_planned_round"], "beacon_round": r["beacon_round"],
                        "beacon_late": r["beacon_late"]}
    if note:
        case["expected"]["note"] = note
    return case


def main():
    cases = []
    # 1, 2 and 3 successive redraws (W grows by each redraw's winner), both kinds of draw_seed.
    cases += scenario("v2-small", "VERITY-2", 2, 3, entries=explicit_entries("v2-small", 10))
    cases += scenario("v1-small", "VERITY-1", 1, 3, entries=explicit_entries("v1-small", 12))
    # A redraw of a redraw winner: redraw 2 forfeits the ticket that redraw 1 picked.
    cases += scenario("v2-re-forfeit", "VERITY-2", 1, 2, entries=explicit_entries("v2-re-forfeit", 9),
                      forfeit_order=[0, 0])
    # M = 1 (no Generate call), M = 2, small non-powers of two.
    cases += scenario("v2-m1", "VERITY-2", 2, 1, entries=explicit_entries("v2-m1", 3))
    cases += scenario("v1-m2", "VERITY-1", 2, 1, entries=explicit_entries("v1-m2", 4))
    cases += scenario("v2-m2", "VERITY-2", 1, 1, entries=explicit_entries("v2-m2", 3))
    cases += scenario("v2-m5", "VERITY-2", 1, 1, entries=explicit_entries("v2-m5", 6))
    cases += scenario("v1-m7", "VERITY-1", 1, 1, entries=explicit_entries("v1-m7", 8))
    # below() discards: M = 257 (accept 257/512 per attempt), M = 5 (5/8).
    cases.append(with_counter("v2-m257-discard", "VERITY-2", 1, 258, 1))
    cases.append(with_counter("v2-m5-discard2", "VERITY-2", 1, 6, 2))
    # Byte boundaries of below(): M = 256 (1 byte, m = 8), M = 257 (2 bytes), M = 65,536, M = 65,537 (3 bytes).
    cases += scenario("v2-m256", "VERITY-2", 2, 1, entries=explicit_entries("v2-m256", 258))
    cases += scenario("v1-m257", "VERITY-1", 1, 1, entries=explicit_entries("v1-m257", 258))
    cases += scenario("v2-m65536", "VERITY-2", 1, 1,
                      generator={"count": 65537, "ticket_start": 1, "ticket_step": 1, "owner_mod": 97})
    cases += scenario("v2-m65537", "VERITY-2", 1, 1,
                      generator={"count": 65538, "ticket_start": 1, "ticket_step": 1, "owner_mod": 97})
    # Non-power-of-two M with sparse ticket numbers (index != ticket - 1), 2 redraws.
    cases += scenario("v2-sparse-1000", "VERITY-2", 3, 2,
                      generator={"count": 1000, "ticket_start": 1000, "ticket_step": 7, "owner_mod": 13})
    # M = 999,998 out of 999,999, both versions.
    big = {"count": 999999, "ticket_start": 1, "ticket_step": 1, "owner_mod": 1009}
    cases += scenario("v2-999998", "VERITY-2", 1, 1, generator=big)
    cases += scenario("v1-999998", "VERITY-1", 1, 1, generator=big)
    # Refusals: M = 0 (every entry has won), a hash that isn't lowercase hex, n = 0.
    m0 = scenario("v2-m0-base", "VERITY-2", 2, 1, entries=explicit_entries("v2-m0-base", 3))[0]
    cases.append(error_case("r2-error-m0", m0, "M = 0: no redraw is scheduled (5.6.1)",
                            won=[e["ticket"] for e in m0["entries"]]))
    cases.append(error_case("r2-error-uppercase-forfeit-hash", m0, "forfeit_hash must be lowercase hex",
                            forfeit_hash=m0["forfeit_hash"].upper()))
    cases.append(error_case("r2-error-n0", m0, "redraws are numbered from 1", n=0))

    # Round rules (5.6.1 step 3).
    t0 = 1795000001                         # 2026-11-18T11:06:41Z, between two round times
    on_round = drand.round_time(34065545)   # exactly a round's time
    cases.append(round_case("rr-on-time", t0, note="no drand read: the planned round"))
    cases.append(round_case("rr-on-time-latest-read", t0, latest=drand.round_at(t0) - 1, since=0,
                            note="drand read, its clock agrees with the server's"))
    cases.append(round_case("rr-late", t0, latest=r2.plan_round(t0)["beacon_planned_round"] + 5, since=2,
                            note="server clock about 75 s behind drand: late, L + 1 + ceil(11/3)"))
    planned = r2.plan_round(t0)["beacon_planned_round"]
    cases.append(round_case("rr-boundary-equal", t0, latest=planned - 4, since=0,
                            note="L + 1 + ceil(9/3) == planned: not late"))
    cases.append(round_case("rr-boundary-one-over", t0, latest=planned - 3, since=0,
                            note="L + 1 + ceil(9/3) == planned + 1: late by one round"))
    cases.append(round_case("rr-ceil-s1", t0, latest=planned - 4, since=1,
                            note="ceil((9 + 1) / 3) = 4: late by one round"))
    cases.append(round_case("rr-s-large", t0, latest=planned - 10, since=30,
                            note="s = 30: ceil(39 / 3) = 13"))
    cases.append(round_case("rr-on-round-time", on_round, note="scheduled_at exactly on a round time"))
    cases.append(round_case("rr-one-after-round-time", on_round + 1, note="one second after a round time"))
    cases.append(round_case("rr-other-delays", t0, close_delay=120, ahead=3, latest=planned + 10, since=4,
                            note="close delay 120, AHEAD 3"))
    cases.append(round_case("rr-s-fractional", t0, latest=planned - 4, since=7.25,
                            note="s = 7.25: L + 1 + ceil(16.25 / 3) = L + 7"))
    cases.append(round_case("rr-s-fraction-on-boundary", t0, latest=planned - 5, since=3.0,
                            note="s = 3.0: ceil(12 / 3) = 4 exactly: not late"))
    cases.append(round_case("rr-ms-1", t0, latest=planned - 4, ms=1,
                            note="ms_since_latest 1: s = 0.001, ceil(9.001 / 3) = 4: late by one"))
    cases.append(round_case("rr-ms-3000", t0, latest=planned - 5, ms=3000,
                            note="ms_since_latest 3000: s = 3, ceil(12 / 3) = 4: not late"))

    doc = {
        "title": "Redraw protocol R2: independent known-answer cases (clean-room Python verifier)",
        "spec_document": "docs/verity/VERITY-1-SPEC.md, section 5.6",
        "generated_by": "tools/verity-verify-py/tests/make_r2_independent.py (the clean-room Python verifier only)",
        "format": {
            "inputs": "Every seed, hash and beacon is SHA-256(\"r2-independent|\" + label). draw_seed is the "
                      "draw_seed of a real main draw of the version in competition_spec; won (W) is what that draw "
                      "and the earlier redraws picked, in win order; forfeited_ticket is informational (it is in W).",
            "redraw_r2": "Inputs competition_ref, draw_seed, n, forfeit_hash, entries (or entries_generator, as in "
                         "test-vectors.json), won, beacon_randomness. Expected eligible_count (M), eligible_hash, "
                         "redraw_seed, index (into R, the eligible list in ticket order), counter (discarded attempts "
                         "of below(M)), ticket (R[index]). expected.error = true: the input must be refused.",
            "redraw_round": "Inputs scheduled_at (Unix seconds), close_delay_seconds, commit_ahead_seconds and, "
                            "optionally, drand_latest_round with seconds_since_latest (a number, may be fractional) "
                            "or ms_since_latest (integer ms, s = ms / 1000). Expected beacon_planned_round, "
                            "beacon_round, beacon_late.",
        },
        "cases": cases,
    }
    with open(OUT, "w", encoding="utf-8", newline="\n") as f:
        json.dump(doc, f, indent=1, ensure_ascii=False)
        f.write("\n")
    print(f"wrote {len(cases)} cases to {OUT}")


if __name__ == "__main__":
    main()
