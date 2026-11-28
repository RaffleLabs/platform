/* HMAC_DRBG (SHA-256), SP 800-90A Rev. 1 section 10.1.2. See hmac_drbg.h. */
#include "hmac_drbg.h"

#include <string.h>

static const uint32_t IV256[8] = {
    0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a, 0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19,
};

/* Pre-hash the ipad and opad blocks of a 32-byte key (FIPS 198-1). */
static void key_setup(hmac_drbg *d)
{
    uint8_t blk[64];
    memset(blk, 0x36, 64);
    for (int i = 0; i < 32; i++) blk[i] ^= d->key[i];
    memcpy(d->ki, IV256, sizeof IV256);
    sha256_compress(d->ki, blk, 1);
    memset(blk, 0x5c, 64);
    for (int i = 0; i < 32; i++) blk[i] ^= d->key[i];
    memcpy(d->ko, IV256, sizeof IV256);
    sha256_compress(d->ko, blk, 1);
}

static void ctx_from(sha256_ctx *c, const uint32_t h[8])
{
    memcpy(c->h, h, 32);
    c->buflen = 0;
    c->total = 64;
}

/* HMAC(Key, a || b || c) with the pre-hashed key. */
static void hmac_parts(const hmac_drbg *d, const uint8_t *a, size_t alen,
                       const uint8_t *b, size_t blen, const uint8_t *c, size_t clen, uint8_t out[32])
{
    sha256_ctx x;
    uint8_t inner[32];
    ctx_from(&x, d->ki);
    if (alen) sha256_update(&x, a, alen);
    if (blen) sha256_update(&x, b, blen);
    if (clen) sha256_update(&x, c, clen);
    sha256_final(&x, inner);
    ctx_from(&x, d->ko);
    sha256_update(&x, inner, 32);
    sha256_final(&x, out);
}

/* V = HMAC(Key, V): one compression for the inner hash, one for the outer. */
static void hmac_v(hmac_drbg *d)
{
    uint8_t blk[64];
    uint32_t h[8];
    memcpy(blk, d->v, 32);
    blk[32] = 0x80;
    memset(blk + 33, 0, 31);
    blk[62] = 0x03; /* (64 + 32) * 8 = 768 bits = 0x0300 */
    blk[63] = 0x00;
    memcpy(h, d->ki, 32);
    sha256_compress(h, blk, 1);
    for (int i = 0; i < 8; i++) {
        blk[4 * i] = (uint8_t)(h[i] >> 24); blk[4 * i + 1] = (uint8_t)(h[i] >> 16);
        blk[4 * i + 2] = (uint8_t)(h[i] >> 8); blk[4 * i + 3] = (uint8_t)h[i];
    }
    memcpy(h, d->ko, 32);
    sha256_compress(h, blk, 1);
    for (int i = 0; i < 8; i++) {
        d->v[4 * i] = (uint8_t)(h[i] >> 24); d->v[4 * i + 1] = (uint8_t)(h[i] >> 16);
        d->v[4 * i + 2] = (uint8_t)(h[i] >> 8); d->v[4 * i + 3] = (uint8_t)h[i];
    }
}

/* HMAC_DRBG_Update (10.1.2.2). provided_data is the concatenation p1 || p2 || p3. */
static void update(hmac_drbg *d, const uint8_t *p1, size_t l1, const uint8_t *p2, size_t l2,
                   const uint8_t *p3, size_t l3)
{
    uint8_t vb[33];
    size_t total = l1 + l2 + l3;
    memcpy(vb, d->v, 32);
    vb[32] = 0x00;
    /* K = HMAC(K, V || 0x00 || provided_data) */
    {
        sha256_ctx x;
        uint8_t inner[32];
        ctx_from(&x, d->ki);
        sha256_update(&x, vb, 33);
        if (l1) sha256_update(&x, p1, l1);
        if (l2) sha256_update(&x, p2, l2);
        if (l3) sha256_update(&x, p3, l3);
        sha256_final(&x, inner);
        ctx_from(&x, d->ko);
        sha256_update(&x, inner, 32);
        sha256_final(&x, d->key);
    }
    key_setup(d);
    hmac_v(d);
    if (total == 0) return;
    memcpy(vb, d->v, 32);
    vb[32] = 0x01;
    {
        sha256_ctx x;
        uint8_t inner[32];
        ctx_from(&x, d->ki);
        sha256_update(&x, vb, 33);
        if (l1) sha256_update(&x, p1, l1);
        if (l2) sha256_update(&x, p2, l2);
        if (l3) sha256_update(&x, p3, l3);
        sha256_final(&x, inner);
        ctx_from(&x, d->ko);
        sha256_update(&x, inner, 32);
        sha256_final(&x, d->key);
    }
    key_setup(d);
    hmac_v(d);
}

void hmac_sha256(const uint8_t *key, size_t keylen,
                 const uint8_t *a, size_t alen, const uint8_t *b, size_t blen,
                 const uint8_t *c, size_t clen, uint8_t out[32])
{
    hmac_drbg t;
    uint8_t k[64] = {0};
    uint8_t blk[64];
    if (keylen > 64) sha256(key, keylen, k); else memcpy(k, key, keylen);
    for (int i = 0; i < 64; i++) blk[i] = k[i] ^ 0x36;
    memcpy(t.ki, IV256, 32);
    sha256_compress(t.ki, blk, 1);
    for (int i = 0; i < 64; i++) blk[i] = k[i] ^ 0x5c;
    memcpy(t.ko, IV256, 32);
    sha256_compress(t.ko, blk, 1);
    hmac_parts(&t, a, alen, b, blen, c, clen, out);
}

void hmac_drbg_instantiate(hmac_drbg *d,
                           const uint8_t *entropy, size_t elen,
                           const uint8_t *nonce, size_t nlen,
                           const uint8_t *pers, size_t plen)
{
    memset(d->key, 0x00, 32);
    memset(d->v, 0x01, 32);
    key_setup(d);
    update(d, entropy, elen, nonce, nlen, pers, plen);
    d->reseed_counter = 1;
}

int hmac_drbg_generate(hmac_drbg *d, uint8_t *out, size_t len,
                       const uint8_t *addin, size_t addlen)
{
    if (len > HMAC_DRBG_MAX_REQUEST_BYTES) return -1;
    if (d->reseed_counter > HMAC_DRBG_RESEED_INTERVAL) return -1;
    if (addlen) update(d, addin, addlen, NULL, 0, NULL, 0);
    while (len) {
        size_t n = len < 32 ? len : 32;
        hmac_v(d);
        memcpy(out, d->v, n);
        out += n;
        len -= n;
    }
    update(d, addin, addlen, NULL, 0, NULL, 0);
    d->reseed_counter++;
    return 0;
}
