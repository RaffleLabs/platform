"""The verification records the package's PHP suite writes (tests/Fixtures/records/, made by the
engine on real drand quicknet rounds; tests/Feature/RecordFixturesTest.php). The browser verifier reads
the same files (resources/js/tests/records.test.mjs). They verify, and every kind of tampering is caught."""

import copy
import glob
import json
import os
import time
import unittest

from verity_ref import drand
from verity_ref.verify import (EXTERNAL_NOTE, canonical_json, event_hash, external_draw_seed, external_seal, is_record,
                               unwrap, verify_chain, verify_record)

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", "..", ".."))
FIXTURES = os.path.join(ROOT, "tests", "Fixtures", "records")


def load(path):
    with open(path, encoding="utf-8") as f:
        return json.load(f)


def records(include_void=False):
    out = []
    for p in sorted(glob.glob(os.path.join(FIXTURES, "*.json"))):
        doc = load(p)
        if not is_record(doc):
            continue
        d = unwrap(doc)
        if d["competition"]["status"] == "carried" or d.get("carried_in"):
            continue  # the carry-over chain: CarriedRecordsTest
        if include_void or d["competition"]["status"] != "void":
            out.append((os.path.basename(p), doc, d.get("audit")))
    return out


def fails(doc, events=None, **kw):
    rep = verify_record(doc, events, bls=False, **kw)
    return rep.failed


class RecordsTest(unittest.TestCase):
    def test_fixtures_present(self):
        specs = {unwrap(d)["verity"]["spec"] for _, d, _ in records()}
        self.assertEqual({"VERITY-1", "VERITY-2", "VERITY-3"}, specs)

    def test_every_record_verifies(self):
        for name, doc, events in records():
            with self.subTest(name):
                rep = verify_record(doc, events, bls=drand.bls_available())
                self.assertFalse(rep.failed, "\n".join(map(str, rep.rows)))
                self.assertFalse(rep.pending)

    def test_void_draw_is_reported_not_verified(self):
        voids = [d for _, d, _ in records(include_void=True) if unwrap(d)["competition"]["status"] == "void"]
        self.assertTrue(voids)
        for doc in voids:
            rep = verify_record(doc)
            self.assertTrue(rep.pending)
            self.assertFalse(rep.failed)
            d = copy.deepcopy(doc)
            unwrap(d)["winning_tickets"] = [1]
            self.assertTrue(verify_record(d).failed)

    def test_undrawn_record_is_not_verified(self):
        name, doc, _ = records()[0]
        d = copy.deepcopy(doc)
        unwrap(d)["competition"]["status"] = "live"
        rep = verify_record(d)
        self.assertTrue(rep.pending)

    def _draws(self):
        # Drawn by Verity on drand (an external draw has no beacon to tamper with: ExternalDrawTest).
        return [(n, d, e) for n, d, e in records() if unwrap(d)["verity"]["winner_count"]
                and unwrap(d)["verity"].get("draw_method") != "external"]

    def _tables(self):
        return [(n, d, e) for n, d, e in records() if unwrap(d)["instant_prizes"]]

    def test_tampering_with_the_seed(self):
        for name, doc, _ in records():
            with self.subTest(name):
                d = copy.deepcopy(doc)
                s = unwrap(d)["verity"]["revealed_seed"]
                unwrap(d)["verity"]["revealed_seed"] = ("0" if s[0] != "0" else "1") + s[1:]
                self.assertTrue(fails(d))

    def test_tampering_with_winners_entries_and_beacon(self):
        self.assertTrue(self._draws())
        for name, doc, _ in self._draws():
            with self.subTest(name, what="winner"):
                d = copy.deepcopy(doc)
                unwrap(d)["winning_tickets"][0] += 1
                self.assertTrue(fails(d))
            with self.subTest(name, what="winner order"):
                d = copy.deepcopy(doc)
                w = unwrap(d)["winning_tickets"]
                if len(w) > 1:
                    w.reverse()
                    self.assertTrue(fails(d))
            with self.subTest(name, what="entry removed"):
                d = copy.deepcopy(doc)
                unwrap(d)["entries"].pop()
                self.assertTrue(fails(d))
            with self.subTest(name, what="owner changed"):
                d = copy.deepcopy(doc)
                e = unwrap(d)["entries"][0]
                e["owner"] = "0" * 12 if e["owner"] != "0" * 12 else "1" * 12
                self.assertTrue(fails(d))
            with self.subTest(name, what="beacon"):
                d = copy.deepcopy(doc)
                v = unwrap(d)["verity"]
                v["beacon_randomness"] = "0" * 64
                self.assertTrue(fails(d))
            with self.subTest(name, what="round"):
                d = copy.deepcopy(doc)
                unwrap(d)["verity"]["beacon_round"] -= 100  # before the close
                self.assertTrue(fails(d))
            with self.subTest(name, what="spec swapped"):
                d = copy.deepcopy(doc)
                v = unwrap(d)["verity"]
                v["spec"] = "VERITY-1" if v["spec"] != "VERITY-1" else "VERITY-2"
                self.assertTrue(fails(d))

    def test_tampering_with_the_instant_table(self):
        self.assertTrue(self._tables())
        for name, doc, events in self._tables():
            with self.subTest(name, what="row"):
                d = copy.deepcopy(doc)
                unwrap(d)["instant_table"][0]["ticket"] += 1
                self.assertTrue(fails(d))
            with self.subTest(name, what="quantity"):
                d = copy.deepcopy(doc)
                unwrap(d)["instant_prizes"][0]["quantity"] += 1
                self.assertTrue(fails(d))
            with self.subTest(name, what="max_tickets"):
                # VERITY-2's table usually doesn't change when max_tickets moves by one (the shuffle's
                # first T steps only differ if a draw lands on the boundary), so the binding to
                # max_tickets is the competition.published event; VERITY-1's sampler changes.
                d = copy.deepcopy(doc)
                unwrap(d)["competition"]["max_tickets"] += 1
                if unwrap(d)["verity"]["spec"] == "VERITY-1":
                    self.assertTrue(fails(d))
                self.assertTrue(events)
                self.assertTrue(fails(d, events))

    def test_tampering_with_audit_events(self):
        for name, doc, events in records():
            if not events:
                continue
            with self.subTest(name, what="payload"):
                ev = copy.deepcopy(events)
                closed = next(e for e in ev if e["type"] == "competition.closed")
                closed["payload"]["entries_count"] += 1
                self.assertTrue(fails(doc, ev))
            with self.subTest(name, what="consistent but different close"):
                ev = copy.deepcopy(events)
                closed = next(e for e in ev if e["type"] == "competition.closed")
                closed["payload"]["entries_hash"] = "0" * 64
                closed["hash"] = event_hash(closed)  # re-hashed, but no longer matches the record
                self.assertTrue(fails(doc, ev))

    def test_non_drand_beacon_is_a_warning_or_strict_failure(self):
        name, doc, _ = self._draws()[0]
        d = copy.deepcopy(doc)
        unwrap(d)["verity"]["beacon_source"] = "local-demo"
        rep = verify_record(d, None, bls=False)
        self.assertIn(("WARN", "beacon source"), [(s, n) for s, n, _ in rep.rows])
        self.assertTrue(fails(d, strict_beacon=True))


class AuditChainTest(unittest.TestCase):
    def test_canonical_json(self):
        self.assertEqual('{"a":[3,1],"b":{"c":"£/x","d":true}}',
                         canonical_json({"b": {"d": True, "c": "£/x"}, "a": [3, 1]}))
        with self.assertRaises(ValueError):
            canonical_json({"x": 1.5})

    def test_chain_linking(self):
        events = []
        prev = "0" * 64
        for seq in range(1, 4):
            e = {"seq": seq, "type": "t", "payload": {"n": seq}, "occurred_at": "2026-11-06T21:00:00Z",
                 "prev_hash": prev}
            e["hash"] = event_hash(e)
            prev = e["hash"]
            events.append(e)
        self.assertTrue(verify_chain(events)[0])
        broken = copy.deepcopy(events)
        broken[1]["payload"]["n"] = 9
        self.assertFalse(verify_chain(broken)[0])
        self.assertFalse(verify_chain(events[1:])[0])


@unittest.skipUnless(drand.bls_available(), "py_ecc not installed")
class BlsTest(unittest.TestCase):
    def _one(self):
        for _, doc, _ in records():
            v = unwrap(doc)["verity"]
            if v.get("beacon_source") == "drand-quicknet":
                return v["beacon_round"], v["beacon_signature"]
        self.skipTest("no drand record")

    def test_real_round_verifies(self):
        r, sig = self._one()
        self.assertTrue(drand.verify_round(r, sig))

    def test_wrong_round_or_signature_fails(self):
        r, sig = self._one()
        self.assertFalse(drand.verify_round(r + 1, sig))
        flipped = sig[:-1] + ("0" if sig[-1] != "0" else "1")
        self.assertFalse(drand.verify_round(r, flipped))
        self.assertFalse(drand.verify_round(r, sig[:-2]))
        self.assertFalse(drand.verify_round(r, "c0" + "00" * 47))  # point at infinity


class RoundTimingTest(unittest.TestCase):
    def test_round_timing(self):
        self.assertEqual(1, drand.round_at(0))
        self.assertEqual(1, drand.round_at(drand.GENESIS))
        self.assertEqual(2, drand.round_at(drand.GENESIS + 1))
        self.assertEqual(2, drand.round_at(drand.GENESIS + 3))
        for r in (1, 2, 33732819):
            self.assertEqual(r, drand.round_at(drand.round_time(r)))



class PlannedRoundMovedTest(unittest.TestCase):
    """A record whose closing time and planned round were changed in the database (guards dropped) with
    no audit event (spec 4.2). It must fail on the planned-round check."""

    def test_the_planned_round_check_fails(self):
        doc = load(os.path.join(FIXTURES, "tampered", "planned-round-moved.json"))
        rep = verify_record(doc, None, bls=False)
        self.assertIn("planned round on the chain", [r[1] for r in rep.rows if r[0] == "FAIL"])


class GrowingPrizeAndAllocationTest(unittest.TestCase):
    """Sections 9 and 20, on records the PHP suite writes: an inflated growing prize and chosen numbers with
    instant prizes each fail on that one check; the honest growing prize re-computes."""

    def test_the_tampered_records_fail_on_their_check_only(self):
        for name, check in (("growing-prize-inflated", "growing prizes re-computed"), ("chosen-with-instant", "ticket allocation")):
            rep = verify_record(load(os.path.join(FIXTURES, "tampered", name + ".json")), None, bls=False)
            self.assertEqual([check], [r[1] for r in rep.rows if r[0] == "FAIL"], name)

    def test_the_value_formula(self):
        from verity_ref.verify import prize_value
        self.assertEqual(50600, prize_value({"base_pence": 50000, "per_entry_bp": 1000, "cap_pence": 60000}, 30, 200))
        self.assertEqual(2000, prize_value({"base_pence": 1000, "per_entry_bp": 10000, "cap_pence": 2000}, 30, 200))
        self.assertEqual(230, prize_value({"base_pence": 0, "per_entry_bp": 3333, "cap_pence": None}, 7, 99))
        rep = verify_record(load(os.path.join(FIXTURES, "v4-growing-prize.json")), None, bls=False)
        self.assertIn("growing prizes re-computed", [r[1] for r in rep.rows if r[0] == "PASS"])


class PrizeChoiceAndBoostTest(unittest.TestCase):
    """Sections 21 and 22, on records the PHP suite writes: the honest records verify those checks, and a changed
    ranking or a backdated boost fails on that one check."""

    def test_the_honest_records_pass(self):
        for name, check in (("v4-prize-choice", "prize choice re-allocated"), ("v4-instant-boost", "instant-win boosts announced before they start")):
            rep = verify_record(load(os.path.join(FIXTURES, name + ".json")), None, bls=False)
            self.assertIn(check, [r[1] for r in rep.rows if r[0] == "PASS"], name)

    def test_the_tampered_records_fail_on_their_check_only(self):
        for name, check in (("prize-choice-reranked", "prize choice re-allocated"), ("boost-backdated", "instant-win boosts announced before they start")):
            rep = verify_record(load(os.path.join(FIXTURES, "tampered", name + ".json")), None, bls=False)
            self.assertEqual([check], [r[1] for r in rep.rows if r[0] == "FAIL"], name)

    def test_the_allocation_rule(self):
        from verity_ref.verify import allocate_choice
        self.assertEqual([2, 2, 3, 1], allocate_choice([1, 2, 1], [[2, 1], [2], [2, 3], []]))
        self.assertEqual([3, 1, 2, 2], allocate_choice([1, 2, 1], [[3], [3, 1], [1, 2], [3]]))


class CloseTimestampedAfterRoundTest(unittest.TestCase):
    """Threat model G-8: a record whose close an RFC 3161 authority timestamped one second after its drand
    round was published (a close written after peeking at the round). Written by the PHP suite
    (RecordFixturesTest::test_a_close_timestamped_after_its_round_fails)."""

    def _doc(self):
        return load(os.path.join(FIXTURES, "tampered", "close-timestamped-after-round.json"))

    def test_it_fails_on_the_timestamp_check_only(self):
        rep = verify_record(self._doc(), None, bls=False)
        self.assertEqual(["close timestamped before the round"], [r[1] for r in rep.rows if r[0] == "FAIL"])

    def test_with_the_timestamp_before_the_round_it_verifies(self):
        doc = self._doc()
        rec = unwrap(doc)
        tsa = next(w for w in rec["close_witnesses"] if w["kind"] == "rfc3161")
        tsa["witnessed_at"] = time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime(drand.round_time(int(rec["verity"]["beacon_round"])) - 5))
        rep = verify_record(doc, None, bls=False)
        self.assertEqual([], [r for r in rep.rows if r[0] == "FAIL"])
        self.assertIn("close timestamped before the round", [r[1] for r in rep.rows if r[0] == "PASS"])


class CarriedRecordsTest(unittest.TestCase):
    """VERITY-3 (spec 13.3, 13.4): two rounds closed under their minimum and carried over; the third has
    every carried entry and was drawn on a real drand round."""

    def _all(self):
        recs = {}
        for p in sorted(glob.glob(os.path.join(FIXTURES, "v3-carried-*.json"))):
            recs[os.path.basename(p)] = load(p)
        self.assertEqual({"v3-carried-1.json", "v3-carried-2.json", "v3-carried-drawn.json"}, set(recs))
        return recs, {unwrap(d)["competition"]["ref"]: d for d in recs.values()}

    def test_carried_and_drawn_records_verify_against_each_other(self):
        recs, others = self._all()
        for name, doc in recs.items():
            with self.subTest(name):
                rep = verify_record(doc, None, bls=drand.bls_available(), others=others)
                self.assertFalse(rep.failed, "\n".join(map(str, rep.rows)))
                names = [n for _, n, _ in rep.rows]
                if "drawn" not in name:
                    self.assertIn("below its minimum, so not drawn", names)
                    self.assertIn("competition.carried on the audit chain", names)
                else:
                    self.assertTrue(any(n.startswith("entries carried from ") for s, n, _ in rep.rows if s == "PASS"))

    def test_a_tampered_carry_fails(self):
        recs, others = self._all()
        doc = copy.deepcopy(recs["v3-carried-drawn.json"])
        entries = unwrap(doc)["entries"]
        carried = [e for e in entries if e["from"] != "-"]
        carried[0]["owner"] = "0" * 12  # a carried entry given to someone else
        self.assertTrue(verify_record(doc, None, bls=False, others=others).failed)
        prev = copy.deepcopy(others)
        last = unwrap(prev[unwrap(doc)["carried_in"][0]["ref"]])
        last["entries"] = last["entries"][1:]  # the earlier list with an entry missing
        self.assertTrue(verify_record(recs["v3-carried-drawn.json"], None, bls=False, others=prev).failed)

    def test_a_carried_record_that_reached_its_minimum_fails(self):
        recs, _ = self._all()
        doc = copy.deepcopy(recs["v3-carried-1.json"])
        unwrap(doc)["verity"]["min_entries"] = 1
        unwrap(doc)["carried_to"]["min"] = 1
        self.assertTrue(verify_record(doc, None, bls=False).failed)


class ExternalDrawTest(unittest.TestCase):
    """Spec 16.2: an external draw (random number tool sealed with the list at close, the host's ticket and
    livestream link on the chain), then a forfeit redrawn under R2 from drand."""

    def _doc(self):
        return load(os.path.join(FIXTURES, "v3-external-redrawn.json"))

    def test_it_verifies_with_the_pick_as_the_one_warning(self):
        rep = verify_record(self._doc(), None, bls=drand.bls_available())
        self.assertFalse(rep.failed, "\n".join(map(str, rep.rows)))
        warns = [(n, x) for s, n, x in rep.rows if s == "WARN"]
        self.assertEqual(["external draw"], [n for n, _ in warns])
        self.assertTrue(warns[0][1].startswith(EXTERNAL_NOTE))
        passed = [n for s, n, _ in rep.rows if s == "PASS"]
        for name in ("random number tool sealed with the entry list", "winning ticket is in the sealed entry list",
                     "random number tool on the close record", "external result on the audit chain (ticket, livestream link, seal)"):
            self.assertIn(name, passed)

    def test_every_edit_fails(self):
        def other(d):
            return next(e["ticket"] for e in d["entries"] if e["ticket"] != d["winning_tickets"][0])

        for what, tamper in [
            ("tool swapped", lambda d: d["verity"]["external"].update(tool={"name": "My dice", "url": "https://example.com/dice"})),
            ("seal", lambda d: d["verity"]["external"].update(seal="0" * 64)),
            ("winner", lambda d: d.update(winning_tickets=[other(d)])),
            ("livestream", lambda d: d["verity"]["external"].update(livestream_url="https://example.com/another")),
            ("winner not in list", lambda d: d.update(entries=[e for e in d["entries"] if e["ticket"] != d["winning_tickets"][0]])),
            ("method", lambda d: d["verity"].update(draw_method="verity")),
        ]:
            with self.subTest(what):
                doc = copy.deepcopy(self._doc())
                tamper(unwrap(doc))
                self.assertTrue(fails(doc), what)

    def test_known_answers(self):
        with open(os.path.join(ROOT, "docs", "verity", "test-vectors-external.json"), encoding="utf-8") as f:
            vec = json.load(f)
        for c in vec["seal"]:
            self.assertEqual(c["seal"], external_seal(c["ref"], c["entries_hash"], c["tool_name"], c["tool_url"]))
        for c in vec["draw_seed"]:
            self.assertEqual(c["draw_seed"], external_draw_seed(c["ref"], c["entries_hash"], c["ticket"]))


class DrawNowTest(unittest.TestCase):
    """Spec 16.1: closed live with "close & draw now", drawn on the first round safely after the close."""

    def test_it_verifies_and_a_later_round_fails(self):
        doc = load(os.path.join(FIXTURES, "v3-draw-now.json"))
        rep = verify_record(doc, None, bls=False)
        self.assertFalse(rep.failed, "\n".join(map(str, rep.rows)))
        self.assertIn("close & draw now used the next round after the close", [n for s, n, _ in rep.rows if s == "PASS"])
        late = copy.deepcopy(doc)
        v = unwrap(late)["verity"]
        v["closed_at"] = time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime(parse(v["closed_at"]) - 600))
        self.assertTrue(fails(late))
        hidden = copy.deepcopy(doc)
        unwrap(hidden)["verity"]["draw_now"] = False
        self.assertTrue(fails(hidden))


def parse(s):
    import calendar
    return calendar.timegm(time.strptime(s, "%Y-%m-%dT%H:%M:%SZ"))


if __name__ == "__main__":
    unittest.main()


class AdditionsTest(unittest.TestCase):
    """Section 17: instant prizes added after launch (the v3-instant-added record)."""

    def setUp(self):
        self.doc = load(os.path.join(FIXTURES, "v3-instant-added.json"))

    def test_it_verifies(self):
        rep = verify_record(self.doc, bls=drand.bls_available())
        self.assertFalse(rep.failed, "\n".join(map(str, rep.rows)))
        self.assertIn("instant prize addition 1: re-derived", [r[1] for r in rep.rows])

    def test_tampering_is_caught(self):
        def t(f):
            d = copy.deepcopy(self.doc)
            f(d)
            return fails(d)
        a = lambda d: d["instant_additions"][0]
        self.assertTrue(t(lambda d: a(d)["table"][0].update(ticket=a(d)["table"][0]["ticket"] + 1)))
        self.assertTrue(t(lambda d: a(d).update(beacon_randomness="a" * 64)))
        self.assertTrue(t(lambda d: a(d)["excluded_numbers"].pop()))
        self.assertTrue(t(lambda d: a(d)["window_numbers"].append(99)))
        self.assertTrue(t(lambda d: a(d)["prizes"][0].update(value_pence=99999)))
        self.assertTrue(t(lambda d: d.update(instant_additions=[])))



class HuntTest(unittest.TestCase):
    """Section 18: a hunt board (the v3-hunt record)."""

    def setUp(self):
        self.doc = load(os.path.join(FIXTURES, "v3-hunt.json"))

    def test_it_verifies(self):
        rep = verify_record(self.doc, bls=drand.bls_available())
        self.assertFalse(rep.failed, "\n".join(map(str, rep.rows)))
        self.assertIn("hunt map re-derived from the seed", [r[1] for r in rep.rows])

    def test_tampering_is_caught(self):
        def t(f):
            d = copy.deepcopy(self.doc)
            f(d)
            return fails(d)
        h = lambda d: d["hunt"]
        self.assertTrue(t(lambda d: h(d)["picks"][0].update(prize=h(d)["picks"][0]["prize"] % h(d)["size"] + 1)))
        self.assertTrue(t(lambda d: h(d).update(seed="a" * 64)))
        self.assertTrue(t(lambda d: h(d)["map"].reverse()))
        self.assertTrue(t(lambda d: h(d)["prizes"][0].update(value_pence=99999)))
        self.assertTrue(t(lambda d: h(d)["picks"].pop()))
        self.assertTrue(t(lambda d: d.update(hunt=None)))
