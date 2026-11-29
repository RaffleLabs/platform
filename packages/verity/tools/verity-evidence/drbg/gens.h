/* Byte-stream generators shared by drbg_stream and drbg_testu01.
     drbg    HMAC_DRBG-SHA256 output: repeated Generate(chunk) calls, concatenated
     randu   RANDU (x = 65539 x mod 2^31), the textbook bad LCG, as 32-bit
             big-endian words x << 1 (known-bad control)
     biased  DRBG bytes with each bit 1 with probability 1/2 + 1/128
             (a | (b & c & d & e & f & g) over seven DRBG bytes; known-bad control)
     file    bytes read from a file (fails at end of file) */
#ifndef VERITY_GENS_H
#define VERITY_GENS_H

#include <stdint.h>
#include <stdio.h>

#include "hmac_drbg.h"

typedef enum { GEN_DRBG, GEN_RANDU, GEN_BIASED, GEN_FILE } gen_kind;

typedef struct {
    gen_kind kind;
    hmac_drbg drbg;
    size_t chunk;               /* bytes per Generate call */
    uint8_t buf[HMAC_DRBG_MAX_REQUEST_BYTES];
    size_t pos, have;
    uint32_t randu;
    FILE *file;
    uint64_t produced;          /* bytes handed out */
    uint64_t generate_calls;
} gen_t;

/* Parses the generator options from argv (consumed options are set to NULL).
   Prints usage and exits on error. Options:
     --gen drbg|randu|biased|file   (default drbg)
     --entropy HEX --nonce HEX [--pers HEX | --pers-text TEXT]
     --chunk BYTES                  (1..65536, default 65536)
     --randu-seed N                 (odd, default 1)
     --file PATH */
void gen_from_args(gen_t *g, int argc, char **argv);
void gen_fill(gen_t *g, uint8_t *out, size_t n);
const char *gen_describe(const gen_t *g);
int hex_decode(const char *hex, uint8_t *out, size_t max, size_t *outlen);

#endif
