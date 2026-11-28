"""Known-answer tests: NIST CAVP HMAC_DRBG and every case in docs/verity/test-vectors.json."""

import json
import os
import unittest

from verity_ref import vectors
from verity_ref.drbg import HmacDrbg
from verity_ref.entries import unhex

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", "..", ".."))
VECTORS = os.path.join(ROOT, "docs", "verity", "test-vectors.json")
CAVP = os.path.join(ROOT, "tests", "Fixtures", "cavp-hmac-drbg-sha256.json")


def load(path):
    with open(path, encoding="utf-8") as f:
        return json.load(f)


class CavpTest(unittest.TestCase):
    def test_all_cavp_vectors(self):
        cases = load(CAVP)["cases"]
        self.assertEqual(120, len(cases))
        for case in cases:
            with self.subTest(count=case["count"], pers=bool(case["personalization_string"])):
                self.assertTrue(vectors.cavp_case(case))

    def test_split_requests_differ_from_one_request(self):
        # spec 5.1: 6 + 6 bytes is not the same as 12 bytes (each request ends with an Update)
        a = HmacDrbg(b"\x01" * 32, b"", b"")
        b = HmacDrbg(b"\x01" * 32, b"", b"")
        self.assertNotEqual(a.generate(6) + a.generate(6), b.generate(12))

    def test_reseed_counter_counts_requests(self):
        d = HmacDrbg(b"\x02" * 32, b"n", b"p")
        self.assertEqual(1, d.reseed_counter)
        d.generate(1)
        d.generate(65536)
        self.assertEqual(3, d.reseed_counter)


class TestVectorsTest(unittest.TestCase):
    def test_every_case(self):
        cases = load(VECTORS)["cases"]
        self.assertGreaterEqual(len(cases), 75)
        for case in cases:
            with self.subTest(case=case["id"]):
                self.assertEqual([], vectors.check_case(case))

    def test_every_kind_is_covered(self):
        kinds = {c["kind"] for c in load(VECTORS)["cases"]}
        self.assertEqual({"drbg", "below", "first_k", "owner_tag", "commitment", "entries_hash", "draw",
                          "redraw", "instant_table", "redraw_r2", "redraw_round"}, kinds)

    def test_a_wrong_expectation_is_reported(self):
        case = json.loads(json.dumps(next(c for c in load(VECTORS)["cases"] if c["kind"] == "draw"
                                           and c["spec"] == "VERITY-2" and "error" not in c["expected"])))
        case["expected"]["winning_tickets"] = [-1]
        self.assertTrue(vectors.check_case(case))

    def test_hex_inputs_are_strict(self):
        self.assertEqual(b"\xab", unhex("ab"))


if __name__ == "__main__":
    unittest.main()


VECTORS_V3 = os.path.join(ROOT, "docs", "verity", "test-vectors-v3.json")


class TestVectorsV3Test(unittest.TestCase):
    """docs/verity/test-vectors-v3.json: VERITY-3, carried entries and carry-over chains (spec part C)."""

    def test_every_case(self):
        cases = load(VECTORS_V3)["cases"]
        self.assertGreaterEqual(len(cases), 30)
        for case in cases:
            with self.subTest(case=case["id"]):
                self.assertEqual([], vectors.check_case(case))

    def test_only_verity_3_and_every_kind(self):
        cases = load(VECTORS_V3)["cases"]
        self.assertEqual({"VERITY-3"}, {c["spec"] for c in cases})
        self.assertEqual({"entries_hash", "draw", "redraw", "instant_table", "carry"}, {c["kind"] for c in cases})
        self.assertFalse([c for c in load(VECTORS)["cases"] if c.get("spec") == "VERITY-3"], "the frozen file has no VERITY-3 case")

    def test_a_tampered_carry_is_reported(self):
        case = json.loads(json.dumps(next(c for c in load(VECTORS_V3)["cases"] if c["kind"] == "carry"
                                           and c["expected"]["carries_previous"] is True)))
        case["entries"] = case["entries"][1:]
        self.assertTrue(vectors.check_case(case))
