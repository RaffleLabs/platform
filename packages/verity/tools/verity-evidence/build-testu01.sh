#!/usr/bin/env bash
# Builds TestU01 1.2.3 as one static library (libtestu01.a) with zig cc,
# without autotools: tcode extracts the headers from the .tex sources (as the
# upstream Makefiles do), then every module is compiled and archived.
#
#   build-testu01.sh <TestU01-1.2.3 source dir> <build dir>
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
src="$1"; out="$2"
ZIG="${ZIG:-zig}"
mkdir -p "$out/include" "$out/obj"

"$ZIG" cc -O2 -w "$src/mylib/tcode.c" -o "$out/tcode.exe"

mylib="gdef addstr bitset chrono mystr num num2 tables util"
probdist="fmass fdist fbar finv gofs gofw statcoll wdist"
testu01="unif01 ulcg umrg ucarry utaus ugfsr uinv uquad ucubic ulec utezuka umarsa
 uweyl uknuth uwu unumrec uvaria usoft ugranger ucrypto ufile udeng utouzin uautomata
 uxorshift ubrent rijndael-alg-fst tu01_sha1 scatter swrite sres smultin sknuth smarsa
 sstring svaria snpair swalk sentrop sspectral scomp sspacings vectorsF2 bbattery
 ffam fcong ffsr ftab fres fcho fmultin fmarsa fknuth fwalk fstring fspectral fvaria fnpair"

cp "$here/testu01/config.h" "$here/testu01/gdefconf.h" "$out/include/"
for dir in mylib probdist testu01; do
  for m in ${!dir}; do
    if [ -f "$src/$dir/$m.tex" ]; then
      "$out/tcode.exe" "$src/$dir/$m.tex" "$out/include/$m.h"
    fi
  done
  cp "$src/$dir"/*.h "$out/include/" 2>/dev/null || true
done

objs=()
for dir in mylib probdist testu01; do
  for m in ${!dir}; do
    "$ZIG" cc -O2 -w -DHAVE_CONFIG_H -I"$out/include" -c "$src/$dir/$m.c" -o "$out/obj/$m.o"
    objs+=("$out/obj/$m.o")
  done
done
rm -f "$out/libtestu01.a"
"$ZIG" ar rcs "$out/libtestu01.a" "${objs[@]}"
echo "built $out/libtestu01.a (${#objs[@]} modules)"
