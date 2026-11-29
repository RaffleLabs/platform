/* drbg_stream: writes a generator's byte stream to a file or stdout.
     drbg_stream [generator options, see gens.h] [--bytes N[K|M|G]] [--out PATH]
   --bytes 0 (the default) streams until the reader closes the pipe.
   Prints the byte count and the SHA-256 of what was written to stderr. */
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#ifdef _WIN32
#include <fcntl.h>
#include <io.h>
#endif

#include "gens.h"
#include "sha256.h"

static gen_t G;
static uint8_t BUF[1 << 20];

static uint64_t parse_size(const char *s)
{
    char *end;
    uint64_t n = strtoull(s, &end, 10);
    if (*end == 'K' || *end == 'k') n <<= 10;
    else if (*end == 'M' || *end == 'm') n <<= 20;
    else if (*end == 'G' || *end == 'g') n <<= 30;
    return n;
}

int main(int argc, char **argv)
{
    uint64_t want = 0;
    const char *outpath = NULL;
    for (int i = 1; i + 1 < argc; i++) {
        if (!strcmp(argv[i], "--bytes")) { want = parse_size(argv[i + 1]); argv[i] = argv[i + 1] = NULL; i++; }
        else if (argv[i] && !strcmp(argv[i], "--out")) { outpath = argv[i + 1]; argv[i] = argv[i + 1] = NULL; i++; }
    }
    int shani = sha256_select();
    if (sha256_selftest()) { fprintf(stderr, "error: SHA-256 self-test failed\n"); return 3; }
    gen_from_args(&G, argc, argv);
    for (int i = 1; i < argc; i++) {
        if (argv[i]) { fprintf(stderr, "error: unknown option %s\n", argv[i]); return 2; }
    }

    FILE *out = stdout;
    if (outpath) {
        out = fopen(outpath, "wb");
        if (!out) { fprintf(stderr, "error: cannot write %s\n", outpath); return 2; }
    } else {
#ifdef _WIN32
        _setmode(_fileno(stdout), _O_BINARY);
#endif
    }
    setvbuf(out, NULL, _IOFBF, 1 << 20);

    sha256_ctx h;
    sha256_init(&h);
    uint64_t done = 0;
    while (want == 0 || done < want) {
        size_t n = sizeof BUF;
        if (want && want - done < n) n = (size_t)(want - done);
        gen_fill(&G, BUF, n);
        if (fwrite(BUF, 1, n, out) != n) break; /* reader closed the pipe */
        sha256_update(&h, BUF, n);
        done += n;
    }
    fflush(out);
    if (outpath) fclose(out);
    uint8_t d[32];
    sha256_final(&h, d);
    fprintf(stderr, "generator: %s\nsha-ni: %s\nbytes: %llu\ngenerate_calls: %llu\nsha256: ",
            gen_describe(&G), shani ? "yes" : "no", (unsigned long long)done,
            (unsigned long long)G.generate_calls);
    for (int i = 0; i < 32; i++) fprintf(stderr, "%02x", d[i]);
    fprintf(stderr, "\n");
    return 0;
}
