#!/usr/bin/env bash
# Builds NIST SP 800-22 STS 2.1.2 (assess) with zig cc, unmodified sources.
#   build-sts.sh <sts-2.1.2 source dir (the one holding src/ include/ templates/)> <build dir>
# The run layout STS needs (templates/ and experiments/AlgorithmTesting/<test>/)
# is created per run by run-sts.sh.
set -euo pipefail
src="$1"; out="$2"
ZIG="${ZIG:-zig}"
mkdir -p "$out"
"$ZIG" cc -O2 -w -I"$src/include" "$src"/src/*.c -lm -o "$out/assess.exe"
rm -rf "$out/templates"
cp -r "$src/templates" "$out/templates"
echo "built $out/assess.exe"
