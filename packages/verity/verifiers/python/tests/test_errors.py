"""Inputs the spec says must be refused, and the edges of the samplers."""

import unittest

from verity_ref import engine_v1, engine_v2
from verity_ref.drbg import HmacDrbg
from verity_ref.entries import InputError, canonical_entries, commitment, entries_hash, require_spec, unhex
from verity_ref.sampler import Shuffle, below, first_k, v1_sample

SEED = "11" * 32
BEACON = "22" * 32
ENTRIES = [{"ticket": 3, "owner": "ab"}, {"ticket": 1, "owner": "cd"}, {"ticket": 2, "owner": "ef"}]


def drbg():
    return HmacDrbg(b"\x00" * 32, b"", b"t")


class HexAndInputsTest(unittest.TestCase):
    def test_unhex_needs_even_length_lowercase(self):
        for bad in ("a", "AB", "0g", " ab", 5, None):
            with self.subTest(bad=bad), self.assertRaises(InputError):
                unhex(bad)
        self.assertEqual(b"", unhex(""))

    def test_seed_must_be_64_lowercase_hex(self):
        for bad in ("11" * 31, "11" * 33, "AA" * 32, "zz" * 32):
            with self.subTest(bad=bad), self.assertRaises(InputError):
                commitment(bad)

    def test_spec_values(self):
        self.assertEqual("VERITY-1", require_spec(None))
        self.assertEqual("VERITY-3", require_spec("VERITY-3"))
        with self.assertRaises(InputError):
            require_spec("VERITY-4")

    def test_bad_ref(self):
        for bad in ("A|B", "A B", "", "Ä"):
            with self.subTest(bad=bad), self.assertRaises(InputError):
                entries_hash("VERITY-2", bad, ENTRIES)


class EntryListTest(unittest.TestCase):
    def test_sorted_by_ticket(self):
        self.assertEqual([1, 2, 3], [t for t, _ in canonical_entries(ENTRIES)])

    def test_refusals(self):
        cases = {
            "duplicate": [{"ticket": 1, "owner": "ab"}, {"ticket": 1, "owner": "cd"}],
            "zero": [{"ticket": 0, "owner": "ab"}],
            "negative": [{"ticket": -4, "owner": "ab"}],
            "bool": [{"ticket": True, "owner": "ab"}],
            "string ticket": [{"ticket": "1", "owner": "ab"}],
            "separator": [{"ticket": 1, "owner": "ab|c"}],
            "newline": [{"ticket": 1, "owner": "ab\n2|cd"}],
            "uppercase": [{"ticket": 1, "owner": "AB"}],
            "empty owner": [{"ticket": 1, "owner": ""}],
            "65 chars": [{"ticket": 1, "owner": "a" * 65}],
        }
        for name, entries in cases.items():
            with self.subTest(name), self.assertRaises(InputError):
                canonical_entries(entries)

    def test_empty_list_hashes(self):
        self.assertEqual(64, len(entries_hash("VERITY-1", "VTY-X", [])))
        self.assertNotEqual(entries_hash("VERITY-1", "VTY-X", []), entries_hash("VERITY-2", "VTY-X", []))


class DrawRefusalsTest(unittest.TestCase):
    def test_both_specs(self):
        for eng in (engine_v1, engine_v2):
            with self.subTest(eng.SPEC):
                with self.assertRaises(InputError):
                    eng.draw(SEED, "VTY-A", [], BEACON, 1)  # N = 0
                with self.assertRaises(InputError):
                    eng.draw(SEED, "VTY-A", ENTRIES, BEACON, 4)  # k > N
                with self.assertRaises(InputError):
                    eng.draw(SEED, "VTY-A", ENTRIES, BEACON, 0)  # k = 0
                for bad in ("2" * 63, "22" * 31, "GG" * 32, None):
                    with self.assertRaises(InputError):
                        eng.draw(SEED, "VTY-A", ENTRIES, bad, 1)

    def test_redraw_is_the_next_position(self):
        for eng in (engine_v1, engine_v2):
            with self.subTest(eng.SPEC):
                many = [{"ticket": i, "owner": "ab"} for i in range(1, 51)]
                two = eng.draw(SEED, "VTY-A", many, BEACON, 2)["winners"]
                three = eng.draw(SEED, "VTY-A", many, BEACON, 3)["winners"]
                self.assertEqual(two, three[:2])
                self.assertEqual(3, len({w["ticket"] for w in three}))

    def test_all_win_is_a_permutation(self):
        for eng in (engine_v1, engine_v2):
            with self.subTest(eng.SPEC):
                r = eng.draw(SEED, "VTY-A", ENTRIES, BEACON, 3)
                self.assertEqual([1, 2, 3], sorted(w["ticket"] for w in r["winners"]))

    def test_input_order_does_not_matter(self):
        a = engine_v2.draw(SEED, "VTY-A", ENTRIES, BEACON, 2)
        b = engine_v2.draw(SEED, "VTY-A", list(reversed(ENTRIES)), BEACON, 2)
        self.assertEqual(a, b)


class InstantTableTest(unittest.TestCase):
    def test_refusals(self):
        for eng in (engine_v1, engine_v2):
            with self.subTest(eng.SPEC):
                with self.assertRaises(InputError):
                    eng.instant_table(SEED, "VTY-A", 3, [("p1", 4)])  # T > max_tickets
                with self.assertRaises(InputError):
                    eng.instant_table(SEED, "VTY-A", 3, [("p1", -1)])
                with self.assertRaises(InputError):
                    eng.instant_table(SEED, "VTY-A", 0, [])

    def test_full_table_uses_every_ticket(self):
        for eng in (engine_v1, engine_v2):
            with self.subTest(eng.SPEC):
                t = eng.instant_table(SEED, "VTY-A", 12, [("p1", 5), ("p2", 7)])["table"]
                self.assertEqual(list(range(1, 13)), [r[0] for r in t])
                self.assertEqual(sorted(r[2] for r in t), list(range(1, 13)))

    def test_empty_table(self):
        t = engine_v2.instant_table(SEED, "VTY-A", 10, [("p1", 0)])
        self.assertEqual([], t["table"])


class SamplerTest(unittest.TestCase):
    def test_below_bounds(self):
        for bad in (0, -1, 2 ** 48 + 1, 1.5, True):
            with self.subTest(bad=bad), self.assertRaises(ValueError):
                below(drbg(), bad)
        self.assertEqual((0, 0), below(drbg(), 1))
        v, _ = below(drbg(), 2 ** 48)
        self.assertTrue(0 <= v < 2 ** 48)

    def test_below_one_uses_no_output(self):
        a, b = drbg(), drbg()
        below(a, 1)
        self.assertEqual(a.generate(8), b.generate(8))

    def test_generate_bounds(self):
        for bad in (0, 65537, -1):
            with self.subTest(bad=bad), self.assertRaises(ValueError):
                drbg().generate(bad)

    def test_below_is_roughly_uniform(self):
        d = drbg()
        counts = [0] * 3
        for _ in range(3000):
            counts[below(d, 3)[0]] += 1
        self.assertTrue(all(900 < c < 1100 for c in counts), counts)

    def test_shuffle_is_a_permutation(self):
        vals = [v for v, _ in first_k(drbg(), 100, 100)]
        self.assertEqual(list(range(100)), sorted(vals))
        sh = Shuffle(drbg(), 1)
        sh.step()
        with self.assertRaises(ValueError):
            sh.step()

    def test_v1_sample(self):
        v, c = v1_sample("ab" * 32, "pick|1", 7)
        self.assertTrue(0 <= v < 7 and c >= 0)
        with self.assertRaises(ValueError):
            v1_sample("ab" * 32, "pick|1", 0)


if __name__ == "__main__":
    unittest.main()
