"""Redraw protocol R2 (spec 5.6): the eligible list, its hash, the stream, the index and the round
rules; then verification of redraws[] in a synthetic, internally consistent record, and tampering."""

import copy
import hashlib
import json
import os
import unittest

from verity_ref import drand, engine_v2, vectors
from verity_ref import redraw as r2
from verity_ref.drbg import HmacDrbg
from verity_ref.entries import InputError, commitment, entries_hash, sha256_hex, unhex
from verity_ref.sampler import below
from verity_ref.verify import event_hash, iso_time, verify_record

FIXTURES = os.path.join(os.path.dirname(__file__), "fixtures")

# Real quicknet rounds (from the rehearsal fixtures), so BLS can be checked end to end.
REAL = {
    33529032: ("bf7edd2353bbca0cac49d30892db36abaa74d3dfd520ab62f6e4a8288d51f329",
               "862631debfc2c6a799721fb44622a74ca9bceae6a20665acafb1ca77ee613334a93f81e7ebd2ef162483166a31892d96"),
    33732989: ("d9d733c333a9a87fd2903f85d75f614f6630bf7c3d19ad0c7afc08868cbf1223",
               "a16cbca54ebc06743e1009f8d3dab313eb386a9ea1dae4641a109187ff0a6adb9d130acc1122fb0985a7f48556bef929"),
}


def h(label: str) -> str:
    return hashlib.sha256(("r2-test|" + label).encode("ascii")).hexdigest()


def beacon(r: int):
    """(randomness, signature) of round r: real when we have it, otherwise a made-up signature
    whose randomness is consistent (BLS must then be off)."""
    if r in REAL:
        return REAL[r]
    sig = (h(f"sig|{r}") + h(f"sig2|{r}"))[:96]
    return drand.randomness_of(sig), sig


# --- unit tests ----------------------------------------------------------------------------------

E = [(5, "aa"), (1, "bb"), (9, "cc"), (3, "dd"), (7, "ee")]


class EligibleListTest(unittest.TestCase):
    def test_entries_less_every_winner_in_ticket_order(self):
        self.assertEqual([(1, "bb"), (5, "aa"), (9, "cc")], r2.eligible(E, [3, 7]))
        self.assertEqual([(1, "bb"), (3, "dd"), (5, "aa"), (7, "ee"), (9, "cc")], r2.eligible(E, []))
        # W may list a ticket twice and in any order; a ticket not in E changes nothing
        self.assertEqual(r2.eligible(E, [7, 3]), r2.eligible(E, [3, 7, 3, 1000]))

    def test_entry_list_rules_apply(self):
        with self.assertRaises(InputError):
            r2.eligible([(1, "aa"), (1, "bb")], [])
        with self.assertRaises(InputError):
            r2.eligible(E, [0])
        with self.assertRaises(InputError):
            r2.eligible(E, [True])

    def test_hash_by_hand(self):
        lines = "1|bb\n5|aa\n9|cc"
        want = hashlib.sha256(("VERITY-R2|eligible|VTY-T|2\n" + lines).encode("ascii")).hexdigest()
        self.assertEqual(want, r2.eligible_hash("VTY-T", 2, r2.eligible(E, [3, 7])))
        # n and ref are in the hash; an empty list hashes the header alone
        self.assertNotEqual(want, r2.eligible_hash("VTY-T", 3, r2.eligible(E, [3, 7])))
        self.assertNotEqual(want, r2.eligible_hash("VTY-U", 2, r2.eligible(E, [3, 7])))
        self.assertEqual(sha256_hex(b"VERITY-R2|eligible|VTY-T|1\n"), r2.eligible_hash("VTY-T", 1, []))

    def test_n_and_ref_rules(self):
        for n in (0, -1, True, 2 ** 32, "1"):
            with self.subTest(n=n), self.assertRaises(InputError):
                r2.eligible_hash("VTY-T", n, [])
        with self.assertRaises(InputError):
            r2.eligible_hash("VTY T", 1, [])


class StreamTest(unittest.TestCase):
    DS, FH, BR = h("ds"), h("fh"), h("br")

    def test_inputs_by_hand(self):
        eh = h("eh")
        ent, nonce, pers = r2.redraw_inputs(self.DS, "VTY-T", 2, self.FH, eh, self.BR)
        self.assertEqual(138, len(ent))
        self.assertEqual(unhex(self.DS) + b"redraw" + b"\x00\x00\x00\x02" + unhex(self.FH) + unhex(eh)
                         + unhex(self.BR), ent)
        self.assertEqual(hashlib.sha256(b"VERITY-R2|redraw-nonce|VTY-T|2").digest(), nonce)
        self.assertEqual(b"VERITY-R2|redraw|VTY-T|2", pers)

    def test_redraw_by_hand(self):
        won = [3, 7]
        res = r2.redraw(self.DS, "VTY-T", 1, self.FH, E, won, self.BR)
        elig = r2.eligible(E, won)
        eh = r2.eligible_hash("VTY-T", 1, elig)
        ent, nonce, pers = r2.redraw_inputs(self.DS, "VTY-T", 1, self.FH, eh, self.BR)
        idx, ctr = below(HmacDrbg(ent, nonce, pers), len(elig))
        self.assertEqual({"eligible_count": 3, "eligible_hash": eh, "redraw_seed": sha256_hex(ent + nonce + pers),
                          "index": idx, "counter": ctr, "ticket": elig[idx][0], "owner": elig[idx][1]}, res)
        self.assertNotIn(res["ticket"], won)

    def test_every_input_changes_the_seed(self):
        base = r2.redraw(self.DS, "VTY-T", 1, self.FH, E, [3], self.BR)["redraw_seed"]
        for args in ((h("x"), "VTY-T", 1, self.FH, E, [3], self.BR), (self.DS, "VTY-U", 1, self.FH, E, [3], self.BR),
                     (self.DS, "VTY-T", 2, self.FH, E, [3], self.BR), (self.DS, "VTY-T", 1, h("x"), E, [3], self.BR),
                     (self.DS, "VTY-T", 1, self.FH, E, [7], self.BR), (self.DS, "VTY-T", 1, self.FH, E, [3], h("x"))):
            with self.subTest(args=args[:4]):
                self.assertNotEqual(base, r2.redraw(*args)["redraw_seed"])

    def test_m1_uses_no_output_and_m0_is_refused(self):
        res = r2.redraw(self.DS, "VTY-T", 1, self.FH, E, [1, 3, 5, 7], self.BR)
        self.assertEqual((1, 0, 0, 9), (res["eligible_count"], res["index"], res["counter"], res["ticket"]))
        with self.assertRaises(InputError):
            r2.redraw(self.DS, "VTY-T", 1, self.FH, E, [1, 3, 5, 7, 9], self.BR)

    def test_hex_rules(self):
        for bad in (self.FH.upper(), self.FH[:-1], "", None):
            with self.subTest(bad=bad), self.assertRaises(InputError):
                r2.redraw(self.DS, "VTY-T", 1, bad, E, [3], self.BR)

    def test_index_is_uniform_and_never_a_winner(self):
        counts = {}
        for i in range(2000):
            t = r2.redraw(self.DS, "VTY-T", 1, h(f"f{i}"), E, [3, 7], self.BR)["ticket"]
            counts[t] = counts.get(t, 0) + 1
        self.assertEqual({1, 5, 9}, set(counts))
        for c in counts.values():
            self.assertTrue(560 < c < 780, counts)  # 2000/3 = 667; > 5 sigma margin


class RoundRulesTest(unittest.TestCase):
    T = 1795000001

    def test_planned_round(self):
        p = r2.plan_round(self.T)
        self.assertEqual(drand.round_at(self.T + 60), p["beacon_planned_round"])
        self.assertEqual((p["beacon_planned_round"], False), (p["beacon_round"], p["beacon_late"]))
        self.assertGreater(drand.round_time(p["beacon_round"]), self.T + 9)

    def test_drand_clock_ahead_makes_it_late(self):
        planned = r2.plan_round(self.T)["beacon_planned_round"]
        self.assertFalse(r2.plan_round(self.T, latest_round=planned - 4, seconds_since_latest=0)["beacon_late"])
        late = r2.plan_round(self.T, latest_round=planned - 3, seconds_since_latest=0)
        self.assertEqual((planned + 1, True), (late["beacon_round"], late["beacon_late"]))
        # s is rounded up with AHEAD: ceil(9/3) = 3, ceil(9.5/3) = ceil(10/3) = ceil(12/3) = 4, ceil(12.001/3) = 5
        for s, want in ((0, planned), (0.5, planned + 1), (1, planned + 1), (3, planned + 1), (3.001, planned + 2)):
            with self.subTest(s=s):
                self.assertEqual(want, r2.plan_round(self.T, latest_round=planned - 4, seconds_since_latest=s)["beacon_round"])

    def test_non_decreasing_in_time_and_always_after_it(self):
        prev = 0
        for t in range(self.T, self.T + 40):
            r = r2.plan_round(t)["beacon_round"]
            self.assertGreaterEqual(r, prev)
            self.assertGreater(drand.round_time(r), t)
            prev = r

    def test_ms_since_latest_is_exact(self):
        planned = r2.plan_round(self.T)["beacon_planned_round"]
        for ms, want in ((0, planned), (1, planned + 1), (3000, planned + 1), (3001, planned + 2)):
            with self.subTest(ms=ms):
                self.assertEqual(want, r2.plan_round(self.T, latest_round=planned - 4, ms_since_latest=ms)["beacon_round"])
        for bad in (-1, 1.5, True, "1"):
            with self.subTest(bad=bad), self.assertRaises(InputError):
                r2.plan_round(self.T, latest_round=planned, ms_since_latest=bad)

    def test_bad_inputs(self):
        with self.assertRaises(InputError):
            r2.plan_round("2026-11-18T11:06:41Z")
        with self.assertRaises(InputError):
            r2.plan_round(self.T, latest_round=0)
        with self.assertRaises(InputError):
            r2.plan_round(self.T, latest_round=5, seconds_since_latest=-1)

    def test_imprint_by_hand(self):
        want = hashlib.sha256(f"VERITY-redraw|VTY-T|1|42|{h('e')}|{h('l')}|7".encode()).hexdigest()
        self.assertEqual(want, r2.imprint("VTY-T", 1, 42, h("e"), h("l"), 7))


class VectorKindsTest(unittest.TestCase):
    def test_independent_file(self):
        path = os.path.join(FIXTURES, "r2-independent.json")
        with open(path, encoding="utf-8") as f:
            cases = json.load(f)["cases"]
        self.assertGreaterEqual(len(cases), 24)
        kinds = {c["kind"] for c in cases}
        self.assertEqual({"redraw_r2", "redraw_round"}, kinds)
        for c in cases:
            if "999998" in c["id"]:
                continue  # covered by the vectors command; a million lines each
            with self.subTest(c["id"]):
                self.assertEqual([], vectors.check_case(c))

    def test_tolerant_field_names(self):
        case = {"kind": "redraw_r2", "ref": "VTY-T", "draw_seed": h("ds"), "redraw": 1, "forfeit_hash": h("fh"),
                "E": [{"ticket": t, "owner": o} for t, o in E], "W": [3], "beacon_randomness": h("br")}
        got = vectors.compute(case)
        self.assertEqual(r2.redraw(h("ds"), "VTY-T", 1, h("fh"), E, [3], h("br"))["redraw_seed"], got["redraw_seed"])
        rc = vectors.compute({"kind": "redraw_round", "scheduled_at": 1795000001})
        self.assertEqual(r2.plan_round(1795000001)["beacon_round"], rc["beacon_round"])
        planned = rc["beacon_planned_round"]
        for extra in ({"seconds_since_latest": 7.25}, {"ms_since_latest": 7250}):
            with self.subTest(extra):
                rc = vectors.compute(dict({"kind": "redraw_round", "scheduled_at": 1795000001,
                                           "drand_latest_round": planned - 4}, **extra))
                self.assertEqual(planned + 3, rc["beacon_round"])  # L + 1 + ceil(16.25 / 3) = L + 7

    def test_a_wrong_expectation_is_reported(self):
        case = {"id": "x", "kind": "redraw_round", "scheduled_at": "2026-11-18T11:06:41Z",
                "close_delay_seconds": 60, "commit_ahead_seconds": 9, "expected": {"beacon_late": True}}
        self.assertTrue(vectors.check_case(case))


# --- a synthetic record ---------------------------------------------------------------------------

REF = "VTY-R2TEST"
SEED = h("server_seed")
MAIN_ROUND = 33529032
ENTRIES = [{"ticket": t, "owner": h(f"owner|{t % 7}")[:12]} for t in range(1, 41)]


class Chain:
    def __init__(self):
        self.events = []
        self.seq = 500
        self.prev = h("prev")

    def add(self, type_, payload, at):
        self.seq += 1
        e = {"seq": self.seq, "type": type_, "payload": dict(payload, competition=REF),
             "occurred_at": iso_time(at), "prev_hash": self.prev}
        e["hash"] = event_hash(e)
        self.prev = e["hash"]
        self.events.append(e)
        return e


def honest_plan(r, status="done", **over):
    return dict({"round": r, "status": status}, **over)


R2_SINCE = drand.round_time(MAIN_ROUND) + 60  # after draw.completed, before every redraw


def build(plans, k=2):
    """A drawn VERITY-2 competition with k winners and the redraws described by `plans`.

    Each plan: round (the drand round), status, and optionally late (scheduled 30 s early, with a
    drand_latest_round that makes the round late), forfeit_index (which current winner forfeits),
    or overrides applied before anything that depends on them is computed: eligible_hash,
    forfeit_hash, beacon_planned_round, beacon_round, beacon_late, winning_ticket, forfeited_ticket,
    witnessed_at, close_delay_seconds, commit_ahead_seconds, ms_since_latest, schedule_seq.
    """
    rnd, sig = REAL[MAIN_ROUND]
    closes = drand.round_time(MAIN_ROUND) - 60
    closed = closes + 5
    ent = [(e["ticket"], e["owner"]) for e in ENTRIES]
    main = engine_v2.draw(SEED, REF, ent, rnd, k)
    eh = entries_hash("VERITY-2", REF, ent)
    winners = [w["ticket"] for w in main["winners"]]
    c = Chain()
    c.add("competition.published", {"spec": "VERITY-2", "commitment": commitment(SEED), "instant_table_hash": None,
                                    "beacon_planned_round": MAIN_ROUND, "max_tickets": 100, "instant_prizes": [],
                                    "closes_at": iso_time(closes)}, closes - 3600)
    c.add("competition.closed", {"entries_hash": eh, "entries_count": len(ent), "beacon_source": "drand-quicknet",
                                 "beacon_round": MAIN_ROUND, "beacon_planned_round": MAIN_ROUND, "beacon_late": False,
                                 "winner_count": k}, closed)
    c.add("draw.completed", {"spec": "VERITY-2", "beacon_source": "drand-quicknet", "beacon_round": MAIN_ROUND,
                             "beacon_randomness": rnd, "beacon_signature": sig, "draw_seed": main["draw_seed"],
                             "server_seed": SEED, "winning_tickets": winners}, drand.round_time(MAIN_ROUND) + 30)
    holders = list(winners)
    won = list(winners)
    forfeited = set()
    recs = []
    for n, plan in enumerate(plans, start=1):
        over = plan
        current = [t for t in holders if t not in forfeited]
        ft = over.get("forfeited_ticket", current[over.get("forfeit_index", 0) % len(current)])
        pos = holders.index(ft) + 1 if ft in holders else 1
        br = plan["round"]
        late = plan.get("late", False)
        t = drand.round_time(br) - 60 - (30 if late else 0)
        latest = br - 4 if late else None  # with ms_since_latest 0: earliest = L + 1 + ceil(9/3) = br
        fe = c.add("draw.winner_forfeited", {"redraw": n, "forfeited_ticket": ft, "position": pos,
                                             "reason": "No documents within the claim period", "by": 1,
                                             "approved_by": 2}, t)
        fh = over.get("forfeit_hash", fe["hash"])
        elig = r2.eligible(ent, won)
        e_hash = over.get("eligible_hash", r2.eligible_hash(REF, n, elig))
        sched = {"redraw": n, "protocol": "R2", "forfeit_seq": fe["seq"], "forfeit_hash": fh,
                 "eligible_count": len(elig), "eligible_hash": e_hash, "scheduled_at": iso_time(t),
                 "beacon_planned_round": over.get("beacon_planned_round", drand.round_at(t + 60)),
                 "beacon_round": over.get("beacon_round", br), "beacon_late": over.get("beacon_late", late),
                 "beacon_source": "drand-quicknet",
                 "close_delay_seconds": over.get("close_delay_seconds", 60),
                 "commit_ahead_seconds": over.get("commit_ahead_seconds", 9)}
        for key in ("close_delay_seconds", "commit_ahead_seconds"):
            if sched[key] is None:
                del sched[key]
        if latest is not None:
            sched["drand_latest_round"] = latest
            sched["ms_since_latest"] = over.get("ms_since_latest", 0)
            if sched["ms_since_latest"] is None:
                del sched["ms_since_latest"]
        br = sched["beacon_round"]
        se = c.add("draw.redraw_scheduled", sched, t)
        rec = {"redraw": n, "protocol": "R2", "status": plan["status"], "forfeited_ticket": ft, "position": pos,
               **{k_: v for k_, v in sched.items()
                  if k_ not in ("redraw", "protocol", "close_delay_seconds", "commit_ahead_seconds")},
               "schedule_seq": over.get("schedule_seq", se["seq"]),
               "round_time": iso_time(drand.round_time(br)),
               "witnesses": [{"kind": "rfc3161", "ok": True, "token": "base64…",
                              "imprint": r2.imprint(REF, n, se["seq"], se["hash"], e_hash, br),
                              "witnessed_at": over.get("witnessed_at", iso_time(t + 1))},
                             {"kind": "email", "ok": True, "imprint": None, "witnessed_at": iso_time(t + 2),
                              "token": None}]}
        if plan["status"] == "done":
            b_rnd, b_sig = beacon(br)
            ent_in, nonce, pers = r2.redraw_inputs(main["draw_seed"], REF, n, fh, e_hash, b_rnd)
            idx, _ = below(HmacDrbg(ent_in, nonce, pers), len(elig))
            wt = over.get("winning_ticket", elig[idx][0])
            done = {"beacon_source": "drand-quicknet", "beacon_round": br, "beacon_randomness": b_rnd,
                    "beacon_signature": b_sig, "redraw_seed": sha256_hex(ent_in + nonce + pers),
                    "eligible_count": len(elig), "index": idx, "position": pos, "forfeited_ticket": ft,
                    "winning_ticket": wt}
            c.add("draw.redrawn", {"redraw": n, "protocol": "R2", "schedule_seq": se["seq"], **done},
                  drand.round_time(br) + 20)
            rec.update(done)
            forfeited.add(ft)
            holders[pos - 1] = wt
            won.append(wt)
        recs.append(rec)
    doc = {"data": {
        "competition": {"slug": "r2-test", "ref": REF, "status": "drawn", "max_tickets": 100,
                        "closes_at": iso_time(closes), "tickets_sold": len(ent)},
        "verity": {"spec": "VERITY-2", "commitment": commitment(SEED), "instant_table_hash": None,
                   "entries_hash": eh, "entries_count": len(ent), "closed_at": iso_time(closed),
                   "beacon_source": "drand-quicknet", "beacon_planned_round": MAIN_ROUND, "beacon_round": MAIN_ROUND,
                   "beacon_late": False, "beacon_randomness": rnd, "beacon_signature": sig,
                   "draw_seed": main["draw_seed"], "revealed_seed": SEED, "winner_count": k},
        "entries": copy.deepcopy(ENTRIES), "instant_prizes": [], "instant_table": None,
        "winning_tickets": winners, "forfeits": [],
        "drand": {"chain_hash": drand.CHAIN_HASH, "public_key": drand.PUBLIC_KEY, "genesis_time": drand.GENESIS,
                  "period": drand.PERIOD, "close_delay_seconds": 60, "commit_ahead_seconds": 9},
        "redraws": recs, "redraw_r2_since": iso_time(R2_SINCE),
    }}
    return doc, c.events


def rows(rep, status=None):
    return [(s, n) for s, n, _ in rep.rows if status is None or s == status]


def failing(rep):
    return [n for s, n, _ in rep.rows if s == "FAIL"]


# One done (on a real round, BLS-checkable) and one scheduled.
STANDARD = [honest_plan(33732989), honest_plan(33733300, status="scheduled")]
THREE = [honest_plan(33732989), honest_plan(33733300, forfeit_index=1), honest_plan(33733500)]


class RecordTest(unittest.TestCase):
    def test_honest_record_verifies_and_reports_the_scheduled_redraw(self):
        doc, events = build(STANDARD)
        rep = verify_record(doc, events, bls=drand.bls_available())
        self.assertFalse(rep.failed, "\n".join(map(str, rep.rows)))
        self.assertTrue(rep.scheduled)
        self.assertFalse(rep.pending)
        self.assertEqual(1, len(rows(rep, "SCHEDULED")))
        self.assertEqual([], rows(rep, "WARN"))
        names = [n for _, n in rows(rep, "PASS")]
        for want in ("redraw 1 (R2): forfeit event is on the chain (forfeit_seq, forfeit_hash)",
                     "redraw 1 (R2): eligible list (count and hash)", "redraw 1 (R2): redraw_seed",
                     "redraw 1 (R2): winning ticket is R[index]", "redraw 2 (R2): eligible list (count and hash)",
                     "redraw 2 (R2): schedule timestamped before the round", "redraw 2 (R2): witness imprint (5.6.1 step 5)"):
            self.assertIn(want, names)
        if drand.bls_available():
            self.assertIn("redraw 1 (R2): drand BLS signature", names)

    def test_three_successive_redraws_and_a_late_one(self):
        for plans in (THREE, [honest_plan(33732989, late=True), honest_plan(33733300, late=True, forfeit_index=1)]):
            doc, events = build(plans)
            rep = verify_record(doc, events, bls=False)
            self.assertFalse(rep.failed, "\n".join(map(str, rep.rows)))
            self.assertFalse(rep.scheduled)
            self.assertEqual([], rows(rep, "WARN"), "\n".join(map(str, rep.rows)))
        self.assertTrue(doc["data"]["redraws"][0]["beacon_late"])

    def test_without_events_the_chain_checks_are_skipped_not_passed(self):
        doc, _ = build(STANDARD)
        rep = verify_record(doc, None, bls=False)
        self.assertFalse(rep.failed)
        self.assertIn(("SKIP", "redraw 1 (R2): forfeit and schedule on the chain"), rows(rep))

    def test_bls_catches_a_signature_of_another_round(self):
        if not drand.bls_available():
            self.skipTest("py_ecc not installed")
        doc, events = build([honest_plan(33733300)])  # made-up signature
        rep = verify_record(doc, events, bls=True)
        self.assertEqual(["redraw 1 (R2): drand BLS signature"], failing(rep))


class TamperTest(unittest.TestCase):
    def assertOnlyFails(self, plans, *names, events_too=True):
        doc, events = build(plans)
        rep = verify_record(doc, events if events_too else None, bls=False)
        got = failing(rep)
        for n in names:
            self.assertIn(n, got, "\n".join(map(str, rep.rows)))
        return got

    def test_wrong_eligible_hash(self):
        got = self.assertOnlyFails([honest_plan(33732989, eligible_hash=h("other"))],
                                   "redraw 1 (R2): eligible list (count and hash)")
        # the stream is re-derived from the rebuilt list (5.6.3 step 5), so the seed differs too;
        # the chain itself is consistent
        self.assertEqual({"redraw 1 (R2): eligible list (count and hash)", "redraw 1 (R2): redraw_seed",
                          "redraw 1 (R2): winning ticket is R[index]"}, set(got))

    def test_round_before_the_schedule_time(self):
        t = drand.round_time(33732989) - 60
        early = drand.round_at(t) - 1
        got = self.assertOnlyFails([honest_plan(33732989, beacon_round=early, beacon_planned_round=early)],
                                   "redraw 1 (R2): round_time(beacon_round) > schedule occurred_at",
                                   "redraw 1 (R2): round rule re-run (5.6.1 step 3)")
        # also without events: scheduled_at stands in
        self.assertOnlyFails([honest_plan(33732989, beacon_round=early, beacon_planned_round=early)],
                             "redraw 1 (R2): round_time(beacon_round) > scheduled_at", events_too=False)
        self.assertNotIn("redraw 1 (R2): eligible list (count and hash)", got)

    def test_round_not_late_but_not_the_planned_one(self):
        got = self.assertOnlyFails([honest_plan(33732989, beacon_round=33732990)], "redraw 1 (R2): round rule re-run (5.6.1 step 3)")
        self.assertEqual(1, len(got), got)

    def test_late_round_not_after_the_planned_one(self):
        doc, events = build([honest_plan(33732989, beacon_late=True)])  # planned == round, but "late"
        self.assertEqual(["redraw 1 (R2): round rule re-run (5.6.1 step 3)"], failing(verify_record(doc, events, bls=False)))

    def test_round_not_after_drand_latest(self):
        doc, events = build([honest_plan(33732989, late=True)])
        rec = doc["data"]["redraws"][0]
        for e in events:
            if e["type"] == "draw.redraw_scheduled":
                e["payload"]["drand_latest_round"] = rec["beacon_round"]
                e["hash"] = event_hash(e)
        rec["drand_latest_round"] = rec["beacon_round"]
        self.assertIn("redraw 1 (R2): round rule re-run (5.6.1 step 3)", failing(verify_record(doc, events, bls=False)))

    def test_margins_from_the_event(self):
        margins = "redraw 1 (R2): margins (close delay >= 60 s, ahead >= 3 s)"
        for over in ({"close_delay_seconds": None}, {"commit_ahead_seconds": None}, {"close_delay_seconds": 59},
                     {"commit_ahead_seconds": 2}, {"close_delay_seconds": "60"}):
            with self.subTest(over):
                self.assertOnlyFails([honest_plan(33732989, **over)], margins)
        # a larger delay is allowed, and the round is re-run with it
        doc, events = build([honest_plan(33732989, close_delay_seconds=120)])
        self.assertEqual(["redraw 1 (R2): round rule re-run (5.6.1 step 3)"], failing(verify_record(doc, events, bls=False)))
        # the record's drand block isn't used: changing it changes nothing
        doc, events = build([honest_plan(33732989)])
        doc["data"]["drand"]["close_delay_seconds"] = 999
        self.assertFalse(verify_record(doc, events, bls=False).failed)

    def test_ms_since_latest(self):
        # s = ms / 1000: any s > 0 makes ceil((9 + s) / 3) = 4, one round later
        self.assertOnlyFails([honest_plan(33732989, late=True, ms_since_latest=1)], "redraw 1 (R2): round rule re-run (5.6.1 step 3)")
        doc, events = build([honest_plan(33732989, late=True, ms_since_latest=1, beacon_round=33732990)])
        self.assertFalse(verify_record(doc, events, bls=False).failed, failing(verify_record(doc, events, bls=False)))
        self.assertOnlyFails([honest_plan(33732989, late=True, ms_since_latest=None)], "redraw 1 (R2): round rule re-run (5.6.1 step 3)")

    def test_schedule_seq_must_be_the_schedule(self):
        doc, _ = build([honest_plan(33732989)])
        fseq = doc["data"]["redraws"][0]["forfeit_seq"]
        self.assertOnlyFails([honest_plan(33732989, schedule_seq=fseq)], "redraw 1 (R2): draw.redraw_scheduled")

    def test_winning_ticket_not_at_the_index(self):
        doc, _ = build([honest_plan(33732989)])
        honest = doc["data"]["redraws"][0]["winning_ticket"]
        other = next(e["ticket"] for e in ENTRIES if e["ticket"] != honest
                     and e["ticket"] not in doc["data"]["winning_tickets"])
        got = self.assertOnlyFails([honest_plan(33732989, winning_ticket=other)],
                                   "redraw 1 (R2): winning ticket is R[index]")
        self.assertEqual(1, len(got), got)

    def test_forfeit_hash_not_matching_the_chain(self):
        got = self.assertOnlyFails([honest_plan(33732989, forfeit_hash=h("not-the-event"))],
                                   "redraw 1 (R2): forfeit event is on the chain (forfeit_seq, forfeit_hash)")
        self.assertEqual(1, len(got), got)

    def test_a_ticket_that_already_won_is_picked_again(self):
        doc, _ = build([honest_plan(33732989)])
        still_winning = [t for t in doc["data"]["winning_tickets"] if t != doc["data"]["redraws"][0]["forfeited_ticket"]][0]
        self.assertOnlyFails([honest_plan(33732989, winning_ticket=still_winning)],
                             "redraw 1 (R2): winning ticket is R[index]", "redraw 1 (R2): the replacement hadn't won")
        # and redraw 2 can't pick redraw 1's forfeited ticket either
        doc, _ = build([honest_plan(33732989)])
        first_forfeit = doc["data"]["redraws"][0]["forfeited_ticket"]
        self.assertOnlyFails([honest_plan(33732989), honest_plan(33733300, winning_ticket=first_forfeit)],
                             "redraw 2 (R2): the replacement hadn't won")

    def test_a_forfeited_ticket_forfeited_again(self):
        doc, _ = build([honest_plan(33732989)])
        ft = doc["data"]["redraws"][0]["forfeited_ticket"]
        self.assertOnlyFails([honest_plan(33732989), honest_plan(33733300, forfeited_ticket=ft)],
                             "redraw 2 (R2): forfeited ticket is a current winner")

    def test_tsa_time_after_the_round(self):
        late = iso_time(drand.round_time(33732989) + 1)
        got = self.assertOnlyFails([honest_plan(33732989, witnessed_at=late)],
                                   "redraw 1 (R2): schedule timestamped before the round")
        self.assertEqual(1, len(got), got)

    def test_record_and_chain_must_agree(self):
        doc, events = build(STANDARD)
        cases = {
            "record field changed": lambda d, ev: d["data"]["redraws"][0].update(eligible_count=99),
            "schedule event missing": lambda d, ev: ev.remove(next(e for e in ev if e["type"] == "draw.redraw_scheduled")),
            "redrawn event missing": lambda d, ev: ev.remove(next(e for e in ev if e["type"] == "draw.redrawn")),
            "forfeit payload re-written": lambda d, ev: next(e for e in ev if e["type"] == "draw.winner_forfeited")
                                                        ["payload"].update(reason="x"),
            "redraw dropped from the record": lambda d, ev: d["data"]["redraws"].pop(),
            "all redraws dropped from the record": lambda d, ev: d["data"].update(redraws=[]),
            "protocol downgraded to R1": lambda d, ev: d["data"]["redraws"][0].update(protocol=None),
            "redraw seed": lambda d, ev: d["data"]["redraws"][0].update(redraw_seed=h("x")),
            "field missing": lambda d, ev: d["data"]["redraws"][0].pop("eligible_hash"),
            "status unknown": lambda d, ev: d["data"]["redraws"][0].update(status="pending"),
            "numbering": lambda d, ev: d["data"]["redraws"][0].update(redraw=2),
            "scheduled not last": lambda d, ev: d["data"]["redraws"].reverse(),
            "beacon randomness": lambda d, ev: d["data"]["redraws"][0].update(beacon_randomness=h("x")),
            "imprint": lambda d, ev: d["data"]["redraws"][1]["witnesses"][0].update(imprint=h("x")),
        }
        for name, f in cases.items():
            with self.subTest(name):
                d, ev = copy.deepcopy(doc), copy.deepcopy(events)
                f(d, ev)
                self.assertTrue(verify_record(d, ev, bls=False).failed, name)

    def test_forfeit_without_schedule_fails_even_with_draw_forfeited(self):
        doc, events = build([honest_plan(33732989)])
        c = Chain()
        c.seq, c.prev = events[-1]["seq"], events[-1]["hash"]
        c.add("draw.winner_forfeited", {"redraw": 2, "forfeited_ticket": 1, "position": 1}, drand.round_time(33733400))
        c.add("draw.forfeited", {"forfeited_ticket": 1, "reason": "No entries left to redraw from"},
              drand.round_time(33733400))
        self.assertIn("redraws", failing(verify_record(doc, events + c.events, bls=False)))

    def test_r1_after_r2_is_refused(self):
        doc, events = build([honest_plan(33732989)])
        d = doc["data"]
        d["redraws"].append({"redraw": 2, "protocol": "R1", "status": "done", "forfeited_ticket": 1,
                             "winning_ticket": 2, "position": 1})
        self.assertTrue(verify_record(doc, events, bls=False).failed)


class R1AndBeforeTest(unittest.TestCase):
    def test_r1_redraw_is_the_next_position(self):
        doc, events = build([], k=2)
        d = doc["data"]
        # an R1 redraw: winner_count becomes 3, position 3 of the same shuffle is the replacement
        ent = [(e["ticket"], e["owner"]) for e in ENTRIES]
        three = [w["ticket"] for w in engine_v2.draw(SEED, REF, ent, d["verity"]["beacon_randomness"], 3)["winners"]]
        d["verity"]["winner_count"] = 3
        d["winning_tickets"] = three
        d["redraws"] = [{"redraw": 1, "protocol": "R1", "status": "done", "forfeited_ticket": three[0],
                         "winning_ticket": three[2], "position": 1}]
        last = events[-1]
        e = {"seq": last["seq"] + 1, "type": "draw.redrawn", "occurred_at": last["occurred_at"], "prev_hash": last["hash"],
             "payload": {"competition": REF, "forfeited_ticket": three[0], "winning_ticket": three[2], "position": 1}}
        e["hash"] = event_hash(e)
        events.append(e)
        rep = verify_record(doc, events, bls=False)
        self.assertFalse(rep.failed, "\n".join(map(str, rep.rows)))
        self.assertIn("redraw 1 (R1): winning ticket is position 3 of the main draw", [n for _, n in rows(rep, "PASS")])
        # an older record with no redraws[]: taken from the chain, with a warning
        d2 = copy.deepcopy(doc)
        del d2["data"]["redraws"]
        rep = verify_record(d2, events, bls=False)
        self.assertFalse(rep.failed)
        self.assertIn(("WARN", "redraws"), rows(rep))
        # an R1 draw.redrawn at or after redraw_r2_since is a downgrade; without the field, as before
        late_ev = copy.deepcopy(events)
        late_ev[-1]["occurred_at"] = iso_time(R2_SINCE)
        late_ev[-1]["hash"] = event_hash(late_ev[-1])
        self.assertIn("redraw protocol", failing(verify_record(doc, late_ev, bls=False)))
        d4 = copy.deepcopy(doc)
        del d4["data"]["redraw_r2_since"]
        self.assertFalse(verify_record(d4, late_ev, bls=False).failed)
        # the wrong next position fails
        d3 = copy.deepcopy(doc)
        d3["data"]["redraws"][0]["winning_ticket"] = three[1]
        self.assertTrue(verify_record(d3, events, bls=False).failed)

    def test_a_record_with_no_redraws_has_no_redraw_rows(self):
        doc, events = build([])
        for d in (doc, {"data": {k: v for k, v in doc["data"].items() if k != "redraws"}}):
            rep = verify_record(d, events, bls=False)
            self.assertFalse(rep.failed, "\n".join(map(str, rep.rows)))
            self.assertFalse([n for _, n in rows(rep) if "redraw" in n])


if __name__ == "__main__":
    unittest.main()
