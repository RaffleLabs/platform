#!/usr/bin/env bash
# Builds the HMAC_DRBG-SHA256 C port and its drivers with zig cc.
#   build-drbg.sh <build dir> [<TestU01 build dir>]
# drbg_testu01 is built only when the TestU01 build dir (with libtestu01.a) is given.
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
out="$1"; tu="${2:-}"
ZIG="${ZIG:-zig}"
mkdir -p "$out"
d="$here/drbg"
common=("$d/sha256.c" "$d/hmac_drbg.c" "$d/gens.c")
cflags=(-O2 -std=c11 -Wall -Wextra -Wno-unused-function)
"$ZIG" cc "${cflags[@]}" "${common[@]}" "$d/drbg_stream.c" -o "$out/drbg_stream.exe"
"$ZIG" cc "${cflags[@]}" "${common[@]}" "$d/cavp_check.c" -o "$out/cavp_check.exe"
if [ -n "$tu" ]; then
  "$ZIG" cc -O2 -w -I"$tu/include" "${common[@]}" "$d/drbg_testu01.c" "$tu/libtestu01.a" -o "$out/drbg_testu01.exe"
fi
echo "built drbg tools in $out"
