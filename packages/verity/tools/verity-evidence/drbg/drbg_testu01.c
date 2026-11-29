/* drbg_testu01: runs a TestU01 1.2.3 battery directly on a generator from
   gens.h, as an external 32-bit generator (unif01_CreateExternGenBits).
     drbg_testu01 --battery smallcrush|crush|bigcrush [generator options]
   Each 32-bit word is four consecutive stream bytes read big-endian.
   After the battery's own report it prints one "PVALUE" line per test
   statistic and a "RESULT" line: the number of p-values outside
   [0.001, 0.999] (TestU01's default suspect threshold), the bytes taken from
   the generator and the number of SP 800-90A Generate calls. */
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <time.h>

#include "bbattery.h"
#include "unif01.h"

#include "gens.h"
#include "sha256.h"

static gen_t G;
static uint8_t WBUF[1 << 16];
static size_t wpos = sizeof WBUF;

static unsigned int next32(void)
{
    if (wpos == sizeof WBUF) {
        gen_fill(&G, WBUF, sizeof WBUF);
        wpos = 0;
    }
    const uint8_t *b = WBUF + wpos;
    wpos += 4;
    return ((unsigned int)b[0] << 24) | ((unsigned int)b[1] << 16) | ((unsigned int)b[2] << 8) | b[3];
}

int main(int argc, char **argv)
{
    const char *battery = NULL;
    for (int i = 1; i + 1 < argc; i++) {
        if (argv[i] && !strcmp(argv[i], "--battery")) { battery = argv[i + 1]; argv[i] = argv[i + 1] = NULL; i++; }
    }
    if (!battery) { fprintf(stderr, "usage: drbg_testu01 --battery smallcrush|crush|bigcrush [generator options]\n"); return 2; }
    int shani = sha256_select();
    if (sha256_selftest()) { fprintf(stderr, "error: SHA-256 self-test failed\n"); return 3; }
    gen_from_args(&G, argc, argv);
    for (int i = 1; i < argc; i++) {
        if (argv[i]) { fprintf(stderr, "error: unknown option %s\n", argv[i]); return 2; }
    }

    char name[600];
    snprintf(name, sizeof name, "%s", gen_describe(&G));
    printf("generator: %s\nsha-ni: %s\nbattery: %s\n", name, shani ? "yes" : "no", battery);
    fflush(stdout);
    unif01_Gen *gen = unif01_CreateExternGenBits(name, next32);
    time_t t0 = time(NULL);
    if (!strcmp(battery, "smallcrush")) bbattery_SmallCrush(gen);
    else if (!strcmp(battery, "crush")) bbattery_Crush(gen);
    else if (!strcmp(battery, "bigcrush")) bbattery_BigCrush(gen);
    else { fprintf(stderr, "error: unknown battery %s\n", battery); return 2; }
    time_t t1 = time(NULL);

    int suspect = 0;
    for (int i = 0; i < bbattery_NTests; i++) {
        double p = bbattery_pVal[i];
        int bad = (p < 0.001 || p > 0.999);
        suspect += bad;
        printf("PVALUE %d %s %.6g%s\n", i, bbattery_TestNames[i], p, bad ? " SUSPECT" : "");
    }
    printf("RESULT battery=%s statistics=%d suspect=%d bytes=%llu generate_calls=%llu seconds=%lld\n",
           battery, bbattery_NTests, suspect, (unsigned long long)G.produced,
           (unsigned long long)G.generate_calls, (long long)(t1 - t0));
    unif01_DeleteExternGenBits(gen);
    return 0;
}
