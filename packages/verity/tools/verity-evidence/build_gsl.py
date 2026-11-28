"""Builds GNU GSL 2.8 as one static library (libgsl.a, with its CBLAS) using
zig cc, without autotools: this PC has no make/sh toolchain for ./configure.

    python -I build_gsl.py <gsl-2.8 source dir> <build dir> <zig.exe> [jobs]

config.h is written from config.h.in with the values configure finds on
x86_64-windows-gnu (mingw-w64). The source lists come from each
sub-library's Makefile.am (lib*_la_SOURCES), as the upstream build does.
Only needed for Dieharder.
"""
import concurrent.futures
import os
import re
import shutil
import subprocess
import sys

DEFINE_1 = """HAVE_C99_INLINE HAVE_DECL_ACOSH HAVE_DECL_ASINH HAVE_DECL_ATANH HAVE_DECL_EXPM1
HAVE_DECL_FREXP HAVE_DECL_HYPOT HAVE_DECL_ISFINITE HAVE_DECL_ISINF HAVE_DECL_ISNAN
HAVE_DECL_LDEXP HAVE_DECL_LOG1P HAVE_EXIT_SUCCESS_AND_FAILURE HAVE_IEEE_COMPARISONS
HAVE_IEEE_DENORMALS HAVE_INTTYPES_H HAVE_LIBM HAVE_MEMCPY HAVE_MEMMOVE HAVE_STDINT_H
HAVE_STDIO_H HAVE_STDLIB_H HAVE_STRDUP HAVE_STRING_H HAVE_STRTOL HAVE_STRTOUL
HAVE_SYS_STAT_H HAVE_SYS_TYPES_H HAVE_UNISTD_H HAVE_VPRINTF STDC_HEADERS RELEASED""".split()
DEFINE_0 = "HAVE_DECL_FEENABLEEXCEPT HAVE_DECL_FESETTRAPENABLE HAVE_DECL_FPRND_T HAVE_DECL_FINITE".split()
STRINGS = {"PACKAGE": '"gsl"', "PACKAGE_NAME": '"gsl"', "PACKAGE_VERSION": '"2.8"',
           "PACKAGE_STRING": '"gsl 2.8"', "PACKAGE_TARNAME": '"gsl"', "VERSION": '"2.8"',
           "PACKAGE_BUGREPORT": '""', "PACKAGE_URL": '""'}


def write_config(src, out):
    text = open(os.path.join(src, "config.h.in"), encoding="utf-8").read()

    def repl(m):
        name = m.group(2)
        if name in DEFINE_1:
            return f"{m.group(1)}define {name} 1"
        if name in DEFINE_0:
            return f"{m.group(1)}define {name} 0"
        if name in STRINGS:
            return f"{m.group(1)}define {name} {STRINGS[name]}"
        return m.group(0)

    text = re.sub(r"^(#\s*)undef (\w+)", repl, text, flags=re.M)
    open(os.path.join(out, "config.h"), "w", encoding="utf-8", newline="\n").write(text)


def sources(src):
    top = open(os.path.join(src, "Makefile.am"), encoding="utf-8").read()
    sublibs = re.search(r"^SUBLIBS\s*=\s*(.*)$", top, re.M).group(1).split()
    sublibs.append("cblas/libgslcblas.la")  # built as a separate library upstream
    result = [("", "version.c")]
    for lib in sublibs:
        d, name = lib.split("/")
        mk = open(os.path.join(src, d, "Makefile.am"), encoding="utf-8").read().replace("\\\n", " ")
        stem = name[:-3].replace("-", "_").replace(".", "_")
        m = re.search(r"^" + re.escape(stem) + r"_la_SOURCES\s*=\s*(.*)$", mk, re.M)
        if not m:
            raise SystemExit(f"no sources for {lib}")
        for f in m.group(1).split():
            if f.endswith(".c"):
                result.append((d, f))
    return result


def main():
    src, out, zig = sys.argv[1], sys.argv[2], sys.argv[3]
    jobs = int(sys.argv[4]) if len(sys.argv) > 4 else 6
    inc = os.path.join(out, "include")
    gslinc = os.path.join(inc, "gsl")
    obj = os.path.join(out, "obj")
    os.makedirs(gslinc, exist_ok=True)
    os.makedirs(obj, exist_ok=True)
    write_config(src, inc)
    for root, _, files in os.walk(src):
        for f in files:
            if f.startswith("gsl_") and f.endswith(".h"):
                shutil.copyfile(os.path.join(root, f), os.path.join(gslinc, f))

    todo = sources(src)

    def compile_one(item):
        d, f = item
        o = os.path.join(obj, (d + "_" if d else "") + f[:-2] + ".o")
        if os.path.exists(o):
            return o, None
        cmd = [zig, "cc", "-O2", "-w", "-DHAVE_CONFIG_H", "-I" + inc, "-I" + src,
               "-I" + os.path.join(src, d), "-c", os.path.join(src, d, f), "-o", o]
        r = subprocess.run(cmd, capture_output=True, text=True)
        return o, (r.stderr if r.returncode else None)

    objs, failed = [], []
    with concurrent.futures.ThreadPoolExecutor(jobs) as ex:
        for (o, err), item in zip(ex.map(compile_one, todo), todo):
            if err:
                failed.append((item, err))
            else:
                objs.append(o)
    for item, err in failed:
        print("FAILED", "/".join(item), err[:2000])
    lib = os.path.join(out, "libgsl.a")
    if os.path.exists(lib):
        os.remove(lib)
    rsp = os.path.join(out, "objs.rsp")
    open(rsp, "w").write("\n".join(o.replace("\\", "/") for o in objs))
    subprocess.run([zig, "ar", "rcs", lib, "@" + rsp], check=True)
    print(f"built {lib}: {len(objs)} objects, {len(failed)} failed")
    sys.exit(1 if failed else 0)


if __name__ == "__main__":
    main()
