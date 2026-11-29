"""Index selection.

VERITY-2: Simple Discard Method (SP 800-90A Rev. 1 Appendix A.5.1, spec 5.3) and a
forward Fisher-Yates (Durstenfeld) shuffle kept as a sparse map (spec 5.4).
VERITY-1: the HMAC-counter rejection sampler (spec section 8).
"""

import hashlib
import hmac

from .drbg import HmacDrbg

MAX_N = 2 ** 48
BELOW_MAX_ATTEMPTS = 256
V1_MAX_COUNTER = 1000


class SamplerFailure(RuntimeError):
    pass


def _check_n(n: int) -> None:
    if not isinstance(n, int) or isinstance(n, bool) or n < 1 or n > MAX_N:
        raise ValueError(f"n must be an integer in 1..2^48, got {n!r}")


def below(drbg: HmacDrbg, n: int) -> tuple[int, int]:
    """Return (value, counter): value uniform in [0, n), counter = discarded attempts."""
    _check_n(n)
    if n == 1:
        return 0, 0
    m = (n - 1).bit_length()
    nbytes = (m + 7) // 8
    shift = 8 * nbytes - m
    for attempt in range(BELOW_MAX_ATTEMPTS):
        c = int.from_bytes(drbg.generate(nbytes), "big") >> shift
        if c < n:
            return c, attempt
    raise SamplerFailure("below(): 256 attempts discarded")


class Shuffle:
    """Forward Fisher-Yates over 0..n-1, one step at a time, sparse."""

    def __init__(self, drbg: HmacDrbg, n: int):
        _check_n(n)
        self.drbg = drbg
        self.n = n
        self.i = 0
        self._a: dict[int, int] = {}

    def _get(self, pos: int) -> int:
        return self._a.get(pos, pos)

    def step(self) -> tuple[int, int]:
        """Run step i; return (a[i], counter)."""
        if self.i >= self.n:
            raise ValueError("shuffle exhausted")
        i = self.i
        r, counter = below(self.drbg, self.n - i)
        j = i + r
        ai, aj = self._get(i), self._get(j)
        self._a[i], self._a[j] = aj, ai
        self.i += 1
        return aj, counter


def first_k(drbg: HmacDrbg, n: int, k: int) -> list[tuple[int, int]]:
    if not isinstance(k, int) or k < 0 or k > n:
        raise ValueError("k must be 0..n")
    sh = Shuffle(drbg, n)
    return [sh.step() for _ in range(k)]


# --- VERITY-1 -------------------------------------------------------------

def v1_hmac_hex(key_hex: str, msg: str) -> str:
    """HMAC-SHA256 keyed with the ASCII bytes of a hex string; output as lowercase hex."""
    return hmac.new(key_hex.encode("ascii"), msg.encode("ascii"), hashlib.sha256).hexdigest()


def v1_sample(key_hex: str, label: str, n: int) -> tuple[int, int]:
    """Return (value, counter)."""
    _check_n(n)
    limit = (MAX_N // n) * n
    for c in range(V1_MAX_COUNTER):
        h = v1_hmac_hex(key_hex, f"{label}|{c}")
        x = int(h[:12], 16)
        if x < limit:
            return x % n, c
    raise SamplerFailure("VERITY-1 sample(): 1000 counters rejected")
