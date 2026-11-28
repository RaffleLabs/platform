"""Builds Dieharder 3.31.1 (libdieharder + the dieharder command) with zig cc
for x86_64-windows-gnu, against the GSL built by build_gsl.py.

    python -I build_dieharder.py <dieharder-3.31.1 source dir> <build dir> <gsl build dir> <zig.exe> [jobs]

Source lists come from libdieharder/Makefile.am and dieharder/Makefile.am.
Build-only shims (no Dieharder source is edited): dieharder/compat.h is
force-included (uint/ulong typedefs that glibc has and mingw lacks),
dieharder/binmode.c makes stdin and fopen() binary, -fcommon keeps the
tentative global definitions in its headers linking as with old gcc.
"""
import concurrent.futures
import os
import re
import subprocess
import sys

HERE = os.path.dirname(os.path.abspath(__file__))


def listed(mk_path, var):
    mk = open(mk_path, encoding="utf-8").read().replace("\\\n", " ")
    m = re.search(r"^" + var + r"\s*=\s*(.*)$", mk, re.M)
    return [f for f in m.group(1).split() if f.endswith(".c")]


def main():
    src, out, gsl, zig = sys.argv[1:5]
    jobs = int(sys.argv[5]) if len(sys.argv) > 5 else 6
    obj = os.path.join(out, "obj")
    inc = os.path.join(out, "include")
    os.makedirs(obj, exist_ok=True)
    os.makedirs(inc, exist_ok=True)
    # config.h: only PACKAGE/VERSION-style values are read by the sources.
    with open(os.path.join(inc, "config.h"), "w", newline="\n") as f:
        f.write('#define PACKAGE "dieharder"\n#define VERSION "3.31.1"\n#define HAVE_LIBGSL 1\n'
                '#define HAVE_LIBGSLCBLAS 1\n#define HAVE_STDINT_H 1\n#define HAVE_STDLIB_H 1\n'
                '#define HAVE_STRING_H 1\n#define HAVE_SYS_STAT_H 1\n#define HAVE_SYS_TYPES_H 1\n'
                '#define HAVE_UNISTD_H 1\n#define STDC_HEADERS 1\n#define RELEASED 1\n')
    # rng_jenkins.c is a stand-alone program (it has its own main) that the
    # Makefile.am lists by mistake; a shared libdieharder hides that, a
    # static link does not. It is not one of Dieharder's generators.
    todo = [("libdieharder", f) for f in listed(os.path.join(src, "libdieharder", "Makefile.am"), "libdieharder_la_SOURCES")
            if f != "rng_jenkins.c"]
    todo += [("dieharder", f) for f in listed(os.path.join(src, "dieharder", "Makefile.am"), "dieharder_SOURCES")]
    flags = ["-O2", "-w", "-fcommon", "-std=gnu99", "-DHAVE_CONFIG_H", "-DVERSION=3.31.1", "-DLITTLE_ENDIAN=1",
             "-include", os.path.join(HERE, "dieharder", "compat.h"),
             "-I" + inc, "-I" + os.path.join(src, "include"), "-I" + os.path.join(gsl, "include")]

    def compile_one(item):
        d, f = item
        o = os.path.join(obj, d + "_" + f[:-2] + ".o")
        cmd = [zig, "cc", *flags, "-I" + os.path.join(src, d), "-c", os.path.join(src, d, f), "-o", o]
        r = subprocess.run(cmd, capture_output=True, text=True)
        return o, (r.stderr if r.returncode else None)

    objs, failed = [], []
    with concurrent.futures.ThreadPoolExecutor(jobs) as ex:
        for (o, err), item in zip(ex.map(compile_one, todo), todo):
            (failed.append((item, err)) if err else objs.append(o))
    for item, err in failed:
        print("FAILED", "/".join(item), err[:3000])
    if failed:
        sys.exit(1)
    exe = os.path.join(out, "dieharder.exe")
    cmd = [zig, "cc", "-O2", "-fcommon", *objs, os.path.join(HERE, "dieharder", "binmode.c"),
           os.path.join(gsl, "libgsl.a"), "-lm", "-o", exe]
    r = subprocess.run(cmd, capture_output=True, text=True)
    if r.returncode:
        print(r.stderr[:6000])
        sys.exit(1)
    print(f"built {exe} from {len(objs)} objects")


if __name__ == "__main__":
    main()
