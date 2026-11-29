"""HMAC_DRBG with SHA-256, NIST SP 800-90A Rev. 1 section 10.1.2 (spec section 5.1).

No prediction resistance, no reseed, no additional input. Written from the
spec text and SP 800-90A only.
"""

import hashlib
import hmac

OUTLEN = 32
MAX_REQUEST_BYTES = 65536  # spec 5.1: 1 <= n <= 65536 (SP 800-90A allows 2^19 bits = 65536 bytes)


def _hmac(key: bytes, msg: bytes) -> bytes:
    return hmac.new(key, msg, hashlib.sha256).digest()


class HmacDrbg:
    def __init__(self, entropy_input: bytes, nonce: bytes, personalization_string: bytes):
        for name, value in (("entropy_input", entropy_input), ("nonce", nonce),
                            ("personalization_string", personalization_string)):
            if not isinstance(value, (bytes, bytearray)):
                raise TypeError(f"{name} must be bytes")
        self._k = b"\x00" * OUTLEN
        self._v = b"\x01" * OUTLEN
        self._update(bytes(entropy_input) + bytes(nonce) + bytes(personalization_string))
        self.reseed_counter = 1

    def _update(self, provided_data: bytes) -> None:
        self._k = _hmac(self._k, self._v + b"\x00" + provided_data)
        self._v = _hmac(self._k, self._v)
        if not provided_data:
            return
        self._k = _hmac(self._k, self._v + b"\x01" + provided_data)
        self._v = _hmac(self._k, self._v)

    def generate(self, n: int) -> bytes:
        """One SP 800-90A generate request for n bytes."""
        if not isinstance(n, int) or isinstance(n, bool) or n < 1 or n > MAX_REQUEST_BYTES:
            raise ValueError(f"generate: request must be 1..{MAX_REQUEST_BYTES} bytes, got {n!r}")
        temp = b""
        while len(temp) < n:
            self._v = _hmac(self._k, self._v)
            temp += self._v
        self._update(b"")
        self.reseed_counter += 1
        return temp[:n]
