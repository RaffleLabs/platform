/* See gens.h. */
#include "gens.h"

#include <stdlib.h>
#include <string.h>

static uint8_t g_entropy[1024], g_nonce[1024], g_pers[1024];
static size_t g_elen, g_nlen, g_plen;
static char g_desc[512];

static int hexval(char c)
{
    if (c >= '0' && c <= '9') return c - '0';
    if (c >= 'a' && c <= 'f') return c - 'a' + 10;
    if (c >= 'A' && c <= 'F') return c - 'A' + 10;
    return -1;
}

int hex_decode(const char *hex, uint8_t *out, size_t max, size_t *outlen)
{
    size_t n = strlen(hex);
    if (n % 2 || n / 2 > max) return -1;
    for (size_t i = 0; i < n / 2; i++) {
        int hi = hexval(hex[2 * i]), lo = hexval(hex[2 * i + 1]);
        if (hi < 0 || lo < 0) return -1;
        out[i] = (uint8_t)(hi << 4 | lo);
    }
    *outlen = n / 2;
    return 0;
}

static void die(const char *msg)
{
    fprintf(stderr, "error: %s\n", msg);
    exit(2);
}

void gen_from_args(gen_t *g, int argc, char **argv)
{
    const char *kind = "drbg", *path = NULL;
    int have_entropy = 0;
    memset(g, 0, sizeof *g);
    g->chunk = HMAC_DRBG_MAX_REQUEST_BYTES;
    g->randu = 1;
    for (int i = 1; i < argc; i++) {
        if (!argv[i]) continue;
        const char *a = argv[i];
        const char *v = (i + 1 < argc) ? argv[i + 1] : NULL;
        int used = 1;
        if (!strcmp(a, "--gen") && v) kind = v;
        else if (!strcmp(a, "--entropy") && v) { if (hex_decode(v, g_entropy, sizeof g_entropy, &g_elen)) die("bad --entropy"); have_entropy = 1; }
        else if (!strcmp(a, "--nonce") && v) { if (hex_decode(v, g_nonce, sizeof g_nonce, &g_nlen)) die("bad --nonce"); }
        else if (!strcmp(a, "--pers") && v) { if (hex_decode(v, g_pers, sizeof g_pers, &g_plen)) die("bad --pers"); }
        else if (!strcmp(a, "--pers-text") && v) { g_plen = strlen(v); if (g_plen > sizeof g_pers) die("--pers-text too long"); memcpy(g_pers, v, g_plen); }
        else if (!strcmp(a, "--chunk") && v) { g->chunk = (size_t)strtoull(v, NULL, 10); }
        else if (!strcmp(a, "--randu-seed") && v) { g->randu = (uint32_t)strtoul(v, NULL, 10); }
        else if (!strcmp(a, "--file") && v) { path = v; }
        else used = 0;
        if (used) { argv[i] = NULL; argv[i + 1] = NULL; i++; }
    }
    if (g->chunk < 1 || g->chunk > HMAC_DRBG_MAX_REQUEST_BYTES) die("--chunk must be 1..65536");

    if (!strcmp(kind, "drbg") || !strcmp(kind, "biased")) {
        if (!have_entropy) die("--entropy is required for drbg/biased");
        g->kind = !strcmp(kind, "drbg") ? GEN_DRBG : GEN_BIASED;
        hmac_drbg_instantiate(&g->drbg, g_entropy, g_elen, g_nonce, g_nlen, g_pers, g_plen);
        snprintf(g_desc, sizeof g_desc, "%s HMAC_DRBG-SHA256 entropy=%zuB nonce=%zuB pers=%zuB chunk=%zu",
                 kind, g_elen, g_nlen, g_plen, g->chunk);
    } else if (!strcmp(kind, "randu")) {
        g->kind = GEN_RANDU;
        if (!(g->randu & 1)) die("--randu-seed must be odd");
        snprintf(g_desc, sizeof g_desc, "RANDU seed=%u (known-bad control)", g->randu);
    } else if (!strcmp(kind, "file")) {
        if (!path) die("--file is required for --gen file");
        g->kind = GEN_FILE;
        g->file = fopen(path, "rb");
        if (!g->file) die("cannot open --file");
        snprintf(g_desc, sizeof g_desc, "file %s", path);
    } else {
        die("--gen must be drbg, randu, biased or file");
    }
}

const char *gen_describe(const gen_t *g)
{
    (void)g;
    return g_desc;
}

static void drbg_bytes(gen_t *g, uint8_t *out, size_t n)
{
    while (n) {
        if (g->pos == g->have) {
            if (hmac_drbg_generate(&g->drbg, g->buf, g->chunk, NULL, 0)) die("HMAC_DRBG generate refused");
            g->generate_calls++;
            g->pos = 0;
            g->have = g->chunk;
        }
        size_t k = g->have - g->pos;
        if (k > n) k = n;
        memcpy(out, g->buf + g->pos, k);
        g->pos += k; out += k; n -= k;
    }
}

void gen_fill(gen_t *g, uint8_t *out, size_t n)
{
    g->produced += n;
    switch (g->kind) {
    case GEN_DRBG:
        drbg_bytes(g, out, n);
        return;
    case GEN_BIASED: {
        uint8_t t[7 * 256];
        while (n) {
            size_t k = n < 256 ? n : 256;
            drbg_bytes(g, t, 7 * k);
            for (size_t i = 0; i < k; i++) {
                const uint8_t *s = t + 7 * i;
                out[i] = (uint8_t)(s[0] | (s[1] & s[2] & s[3] & s[4] & s[5] & s[6]));
            }
            out += k; n -= k;
        }
        return;
    }
    case GEN_RANDU:
        /* Whole 32-bit words, big-endian; n is rounded up internally. */
        while (n) {
            g->randu = (uint32_t)(((uint64_t)g->randu * 65539u) & 0x7fffffffu);
            uint32_t w = g->randu << 1;
            uint8_t b[4] = {(uint8_t)(w >> 24), (uint8_t)(w >> 16), (uint8_t)(w >> 8), (uint8_t)w};
            size_t k = n < 4 ? n : 4;
            memcpy(out, b, k);
            out += k; n -= k;
        }
        return;
    case GEN_FILE:
        if (fread(out, 1, n, g->file) != n) die("end of --file reached");
        return;
    }
}
