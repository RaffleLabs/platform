/* SHA-256 (FIPS 180-4) for the Verity evidence tools.
   A portable C compression function, and an x86 SHA-NI one picked at run
   time when the CPU has it. Both are checked against each other and against
   the FIPS 180-4 examples by sha256_selftest(). */
#ifndef VERITY_SHA256_H
#define VERITY_SHA256_H

#include <stddef.h>
#include <stdint.h>

typedef struct {
    uint32_t h[8];
    uint8_t buf[64];
    size_t buflen;
    uint64_t total; /* bytes hashed so far, including whole blocks */
} sha256_ctx;

/* Compress `blocks` 64-byte blocks into h. */
extern void (*sha256_compress)(uint32_t h[8], const uint8_t *data, size_t blocks);

void sha256_compress_portable(uint32_t h[8], const uint8_t *data, size_t blocks);
int sha256_have_shani(void);
/* Chooses SHA-NI when available unless VERITY_NO_SHANI is set. Returns 1 if SHA-NI is in use. */
int sha256_select(void);

void sha256_init(sha256_ctx *c);
void sha256_update(sha256_ctx *c, const uint8_t *data, size_t len);
void sha256_final(sha256_ctx *c, uint8_t out[32]);
void sha256(const uint8_t *data, size_t len, uint8_t out[32]);

/* 0 on success. Checks the FIPS 180-4 examples and portable == SHA-NI. */
int sha256_selftest(void);

#endif
