/* cavp_check: runs the NIST CAVP HMAC_DRBG known-answer tests for SHA-256
   from HMAC_DRBG.rsp in drbgvectors_no_reseed.zip (CAVS 14.3).
     cavp_check <HMAC_DRBG.rsp> [--no-addin]
   Each test: Instantiate(EntropyInput, Nonce, PersonalizationString),
   Generate(ReturnedBitsLen, AdditionalInput #1) and discard,
   Generate(ReturnedBitsLen, AdditionalInput #2) and compare with ReturnedBits.
   --no-addin limits the run to the AdditionalInputLen = 0 sections (the
   engine's configuration). Exit status 0 only if every selected test passes. */
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

#include "gens.h"
#include "hmac_drbg.h"
#include "sha256.h"

static uint8_t E[512], N[512], P[512], A1[512], A2[512], R[4096], OUT[4096];
static size_t El, Nl, Pl, A1l, A2l, Rl;

static void field(const char *line, const char *name, uint8_t *dst, size_t max, size_t *len)
{
    const char *eq = strchr(line, '=');
    char hex[8192];
    size_t k = 0;
    (void)name;
    for (const char *p = eq + 1; *p && k + 1 < sizeof hex; p++) {
        if (*p != ' ' && *p != '\r' && *p != '\n') hex[k++] = *p;
    }
    hex[k] = 0;
    if (hex_decode(hex, dst, max, len)) { fprintf(stderr, "bad hex in: %s\n", line); exit(2); }
}

int main(int argc, char **argv)
{
    if (argc < 2) { fprintf(stderr, "usage: cavp_check HMAC_DRBG.rsp [--no-addin]\n"); return 2; }
    int no_addin = argc > 2 && !strcmp(argv[2], "--no-addin");
    int shani = sha256_select();
    if (sha256_selftest()) { fprintf(stderr, "SHA-256 self-test failed\n"); return 3; }
    FILE *f = fopen(argv[1], "r");
    if (!f) { fprintf(stderr, "cannot open %s\n", argv[1]); return 2; }

    char line[9000];
    int sha256_section = 0, pr = 0, addin_len = 0, returned_bits = 0, addin_seen = 0;
    int pass = 0, fail = 0, skipped = 0, sections = 0, in_case = 0;
    while (fgets(line, sizeof line, f)) {
        if (line[0] == '[') {
            if (!strncmp(line, "[SHA-", 5)) { sha256_section = !strncmp(line, "[SHA-256]", 9); if (sha256_section) sections++; }
            else if (!strncmp(line, "[PredictionResistance", 21)) pr = strstr(line, "True") != NULL;
            else if (!strncmp(line, "[AdditionalInputLen", 19)) addin_len = atoi(strchr(line, '=') + 1);
            else if (!strncmp(line, "[ReturnedBitsLen", 16)) returned_bits = atoi(strchr(line, '=') + 1);
            continue;
        }
        if (!strncmp(line, "COUNT", 5)) { in_case = 1; El = Nl = Pl = A1l = A2l = Rl = 0; addin_seen = 0; continue; }
        if (!in_case) continue;
        if (!strncmp(line, "EntropyInputReseed", 18) || !strncmp(line, "AdditionalInputReseed", 21)) {
            fprintf(stderr, "this tool covers the no-reseed vectors only\n");
            return 2;
        }
        if (!strncmp(line, "EntropyInput ", 13)) field(line, "E", E, sizeof E, &El);
        else if (!strncmp(line, "Nonce ", 6)) field(line, "N", N, sizeof N, &Nl);
        else if (!strncmp(line, "PersonalizationString ", 22)) field(line, "P", P, sizeof P, &Pl);
        else if (!strncmp(line, "AdditionalInput ", 16)) {
            if (addin_seen++ == 0) field(line, "A1", A1, sizeof A1, &A1l);
            else field(line, "A2", A2, sizeof A2, &A2l);
        } else if (!strncmp(line, "ReturnedBits ", 13)) {
            field(line, "R", R, sizeof R, &Rl);
            in_case = 0;
            if (!sha256_section) continue;
            if (pr || (no_addin && addin_len != 0)) { skipped++; continue; }
            hmac_drbg d;
            size_t n = (size_t)returned_bits / 8;
            hmac_drbg_instantiate(&d, E, El, N, Nl, P, Pl);
            hmac_drbg_generate(&d, OUT, n, A1, A1l);
            hmac_drbg_generate(&d, OUT, n, A2, A2l);
            if (n == Rl && memcmp(OUT, R, n) == 0) pass++;
            else { fail++; fprintf(stderr, "FAIL (section %d, addin %d bits)\n", sections, addin_len); }
        }
    }
    fclose(f);
    printf("CAVP HMAC_DRBG SHA-256 (no reseed, no PR%s): %d passed, %d failed, %d skipped, %d sections, sha-ni %s\n",
           no_addin ? ", AdditionalInputLen 0 only" : "", pass, fail, skipped, sections, shani ? "yes" : "no");
    return (fail == 0 && pass > 0) ? 0 : 1;
}
