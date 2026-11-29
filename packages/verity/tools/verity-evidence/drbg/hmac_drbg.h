/* HMAC_DRBG with SHA-256, NIST SP 800-90A Rev. 1 section 10.1.2.
   A C port of App\Verity\HmacDrbg for the evidence tools: Instantiate with
   entropy_input || nonce || personalization_string, Generate with optional
   additional input (the engine passes none) and no prediction resistance.
   Reseed is not implemented: the engine never reseeds. */
#ifndef VERITY_HMAC_DRBG_H
#define VERITY_HMAC_DRBG_H

#include <stddef.h>
#include <stdint.h>

#include "sha256.h"

#define HMAC_DRBG_MAX_REQUEST_BYTES 65536u          /* 2^19 bits, SP 800-90A Table 2 */
#define HMAC_DRBG_RESEED_INTERVAL (1ULL << 48)       /* SP 800-90A Table 2 */

typedef struct {
    uint32_t ki[8], ko[8]; /* SHA-256 state after the ipad / opad block of Key */
    uint8_t key[32];
    uint8_t v[32];
    uint64_t reseed_counter;
} hmac_drbg;

/* HMAC-SHA256 over the concatenation of up to three parts. */
void hmac_sha256(const uint8_t *key, size_t keylen,
                 const uint8_t *a, size_t alen, const uint8_t *b, size_t blen,
                 const uint8_t *c, size_t clen, uint8_t out[32]);

void hmac_drbg_instantiate(hmac_drbg *d,
                           const uint8_t *entropy, size_t elen,
                           const uint8_t *nonce, size_t nlen,
                           const uint8_t *pers, size_t plen);

/* One SP 800-90A Generate call. Returns 0, or -1 if the request is too
   large or the reseed interval is exhausted (no output then). */
int hmac_drbg_generate(hmac_drbg *d, uint8_t *out, size_t len,
                       const uint8_t *addin, size_t addlen);

#endif
