#!/usr/bin/env bash
# Verity draw-engine evidence pack: one command that fetches and builds the
# test batteries, checks the HMAC_DRBG C port, generates the streams from the
# published test seeds, runs every battery and writes the reports to
# docs/verity/evidence/ (large raw files stay outside git; their SHA-256 goes
# in docs/verity/evidence/manifest.txt).
#
#   scripts/verity-evidence.sh [--quick] [stage ...]
#
# Stages (default: all, in this order):
#   tools      download (SHA-256 pinned), unpack and build zig, TestU01,
#              NIST STS, GSL + Dieharder, PractRand and the C port
#   cavp       C port against the NIST CAVP HMAC_DRBG SHA-256 vectors
#   parity     C port byte-identical to src/Engine/HmacDrbg.php (PHP) on the
#              first 64 MiB for every test seed (needs php and the engine)
#   controls   every battery on two known-bad generators (they must fail)
#   sts        NIST SP 800-22 STS 2.1.2, all 15 tests, 1000 x 10^6 bits per seed
#   dieharder  dieharder -a -k 2 -Y 1 on the raw stream (stdin), per seed
#   practrand  PractRand RNG_test stdin32 up to $PRACTRAND_TLMAX
#   smallcrush TestU01 SmallCrush per seed, plus seed 1 at Generate sizes 4 and 32 bytes
#   crush      TestU01 Crush on seed 1 (and $CRUSH_SEEDS)
#   bigcrush   TestU01 BigCrush on seed 1 (only when BIGCRUSH=1; many hours)
#   applied    applied tests on the real selection code (php testbench verity:evidence
#              -> CSV -> tools/verity-evidence/applied_stats.py: statistics + charts)
#   summary    docs/verity/evidence/SUMMARY.md from all the reports
#   manifest   tool, report and stream hashes
#
# --quick runs every stage at smoke-test size (minutes, not days) to check
# the pipeline; its reports go to docs/verity/evidence/quick/.
#
# Environment: VERITY_TOOLS (tools/build/runs dir, default
# ${TMPDIR:-/tmp}/verity-rng-tools), VERITY_RAW (large raw files, default
# $VERITY_TOOLS/raw), PHP (php binary), PYTHON, JOBS, PRACTRAND_TLMAX (default
# 1TB), CRUSH_SEEDS (extra Crush seeds, e.g. "2 3"), BIGCRUSH=1.
#
# Built and run on Windows 11 x86-64 under Git Bash with zig 0.17.1 (see
# scripts/verity-evidence.ps1). The TestU01 and GSL configs in
# tools/verity-evidence/ are for x86_64-windows-gnu.
set -euo pipefail

REPO="${VERITY_REPO:-$(cd "$(dirname "$0")/.." && pwd)}" # VERITY_REPO: run a copy of this script against the repo
TV="$REPO/tools/verity-evidence"
TOOLS="${VERITY_TOOLS:-${TMPDIR:-/tmp}/verity-rng-tools}"
RAW="${VERITY_RAW:-$TOOLS/raw}"
if command -v cygpath >/dev/null 2>&1; then TOOLS="$(cygpath -u "$TOOLS")"; RAW="$(cygpath -u "$RAW")"; fi
RUNS="$TOOLS/runs"
PYTHON="${PYTHON:-python}"
JOBS="${JOBS:-6}"
PRACTRAND_TLMAX="${PRACTRAND_TLMAX:-1TB}"
CRUSH_SEEDS="${CRUSH_SEEDS:-}"
PERS_TEXT="VERITY-2 evidence stream"

QUICK=0
STAGES=()
for a in "$@"; do
  case "$a" in
    --quick) QUICK=1 ;;
    -h|--help) sed -n 2,40p "$0"; exit 0 ;;
    *) STAGES+=("$a") ;;
  esac
done
[ ${#STAGES[@]} -eq 0 ] && STAGES=(tools cavp parity controls sts dieharder practrand smallcrush crush bigcrush applied summary manifest)

OUT="$REPO/docs/verity/evidence"
if [ "$QUICK" = 1 ]; then
  OUT="$OUT/quick"; RUNS="$RUNS/quick"; RAW="$RAW/quick"
  STS_STREAMS=20; PRACTRAND_TLMAX=1GB; SEEDS_USED="1 2"
else
  STS_STREAMS=1000; SEEDS_USED="1 2 3 4 5 6 7 8"
fi
STS_BITS=1000000
mkdir -p "$TOOLS" "$RAW" "$RUNS" "$OUT"

log() { printf '[%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*" >&2; }
sha() { sha256sum < "$1" | cut -c1-64; }

# ---------------------------------------------------------------- seeds
# Published test seeds (docs/verity/evidence/seeds.json):
#   entropy_k = SHA-256("Verity evidence test seed <k> entropy")       (32 bytes)
#   nonce_k   = SHA-256("Verity evidence test seed <k> nonce")[0..15]  (16 bytes)
#   personalisation = "VERITY-2 evidence stream" (ASCII)
seed_entropy() { printf 'Verity evidence test seed %s entropy' "$1" | sha256sum | cut -c1-64; }
seed_nonce()   { printf 'Verity evidence test seed %s nonce' "$1" | sha256sum | cut -c1-32; }
seed_args()    { echo "--entropy $(seed_entropy "$1") --nonce $(seed_nonce "$1")"; }

# ---------------------------------------------------------------- tools
# name | url | sha256 | archive file
DOWNLOADS=(
  "sts|https://csrc.nist.gov/CSRC/media/Projects/Random-Bit-Generation/documents/sts-2_1_2.zip|0238d2f1d26e120e3cc748ed2d4c674cdc636de37fc4027c76cc2a394fff9157|sts-2_1_2.zip"
  "testu01|http://simul.iro.umontreal.ca/testu01/TestU01.zip|bc1d1dd2aea7ed3b3d28eaad2c8ee55913f11ce67aec8fe4f643c1c0d2ed1cac|TestU01.zip"
  "dieharder|https://webhome.phy.duke.edu/~rgb/General/dieharder/dieharder.tgz|6cff0ff8394c553549ac7433359ccfc955fb26794260314620dfa5e4cd4b727f|dieharder.tgz"
  "gsl|https://ftp.gnu.org/gnu/gsl/gsl-2.8.tar.gz|6a99eeed15632c6354895b1dd542ed5a855c0f15d9ad1326c6fe2b2c9e423190|gsl-2.8.tar.gz"
  "practrand|https://downloads.sourceforge.net/project/pracrand/PractRand-pre0.95.zip|5738c322ccb983b63fbe693f305afa2a7c73e64a80b303c9139278c453ce27b4|PractRand-pre0.95.zip"
  "cavp|https://csrc.nist.gov/CSRC/media/Projects/Cryptographic-Algorithm-Validation-Program/documents/drbg/drbgtestvectors.zip|5f7e5658ebd5b4e6785a7b12fa32333511d2acc2f2d9c5ae1ffa16b699377769|drbgtestvectors.zip"
)
ZIG_VERSION=0.17.1
ZIG_WHEEL_SHA_WIN64=69c3dfc3aff6a297ec4017aa904782c0e450eb988982d7f675d83edce27526fb

fetch() { # name url sha file -> verified archive path
  local name="$1" url="$2" want="$3" file="$4" dir="$TOOLS/dl/$1"
  mkdir -p "$dir"
  if [ ! -f "$dir/$file" ]; then log "download $url"; curl -sSL --fail -o "$dir/$file.part" "$url"; mv "$dir/$file.part" "$dir/$file"; fi
  local got; got="$(sha "$dir/$file")"
  if [ "$got" != "$want" ]; then echo "SHA-256 mismatch for $file: $got, expected $want" >&2; exit 1; fi
  echo "$dir/$file"
}

unpack() { # archive dest (fresh, empty dir per archive)
  [ -d "$2" ] && return 0
  mkdir -p "$2.tmp"
  case "$1" in
    *.zip) unzip -q "$1" -d "$2.tmp" ;;
    *) tar xzf "$1" -C "$2.tmp" 2>/dev/null || true ;; # dieharder's tarball has dangling m4 symlinks
  esac
  mv "$2.tmp" "$2"
}

find_zig() {
  if [ -n "${ZIG:-}" ]; then return; fi
  if [ -x "$TOOLS/zig/ziglang/zig.exe" ]; then ZIG="$TOOLS/zig/ziglang/zig.exe"; return; fi
  if [ -x "$TOOLS/zig/ziglang/zig" ]; then ZIG="$TOOLS/zig/ziglang/zig"; return; fi
  log "install zig $ZIG_VERSION (pip wheel ziglang)"
  mkdir -p "$TOOLS/dl/zigwhl"
  "$PYTHON" -m pip download "ziglang==$ZIG_VERSION" --no-deps -d "$TOOLS/dl/zigwhl" -q
  local whl; whl="$(ls "$TOOLS"/dl/zigwhl/ziglang-$ZIG_VERSION-*.whl | head -1)"
  case "$whl" in
    *win_amd64.whl) [ "$(sha "$whl")" = "$ZIG_WHEEL_SHA_WIN64" ] || { echo "zig wheel SHA-256 mismatch" >&2; exit 1; } ;;
    *) log "WARNING: zig wheel $(basename "$whl") is not pinned; sha256 $(sha "$whl")" ;;
  esac
  "$PYTHON" -m pip install --no-deps --target "$TOOLS/zig" "$whl" -q
  ZIG="$TOOLS/zig/ziglang/zig.exe"; [ -x "$ZIG" ] || ZIG="$TOOLS/zig/ziglang/zig"
}

stage_tools() {
  find_zig; export ZIG
  local src="$TOOLS/src" b="$TOOLS/build"
  for d in "${DOWNLOADS[@]}"; do
    IFS='|' read -r name url want file <<<"$d"
    unpack "$(fetch "$name" "$url" "$want" "$file")" "$src/$name"
  done
  if [ ! -f "$src/cavp/nr/HMAC_DRBG.rsp" ]; then mkdir -p "$src/cavp/nr"; unzip -q -o "$src/cavp/drbgvectors_no_reseed.zip" -d "$src/cavp/nr"; fi
  [ -f "$b/testu01/libtestu01.a" ] || bash "$TV/build-testu01.sh" "$src/testu01/TestU01-1.2.3" "$b/testu01"
  [ -f "$b/sts/assess.exe" ] || bash "$TV/build-sts.sh" "$src/sts/sts-2.1.2/sts-2.1.2" "$b/sts"
  [ -f "$b/gsl/libgsl.a" ] || "$PYTHON" -I "$TV/build_gsl.py" "$src/gsl/gsl-2.8" "$b/gsl" "$ZIG" "$JOBS"
  [ -f "$b/dieharder/dieharder.exe" ] || "$PYTHON" -I "$TV/build_dieharder.py" "$src/dieharder/dieharder-3.31.1" "$b/dieharder" "$b/gsl" "$ZIG" "$JOBS"
  if [ ! -f "$b/practrand/RNG_test.exe" ]; then
    local p="$src/practrand"; mkdir -p "$b/practrand"
    # -DWIN32: PractRand switches stdin to binary under WIN32, which clang does not define.
    "$ZIG" c++ -O3 -std=c++14 -w -DWIN32 -I"$p/include" "$p"/src/*.cpp "$p"/src/RNGs/*.cpp "$p"/src/RNGs/other/*.cpp "$p/tools/RNG_test.cpp" -o "$b/practrand/RNG_test.exe"
  fi
  # Rebuild the C port only when its sources changed (a running battery holds the exe open on Windows).
  if [ ! -f "$b/drbg/drbg_testu01.exe" ] || [ -n "$(find "$TV/drbg" "$TV/build-drbg.sh" -newer "$b/drbg/drbg_testu01.exe" -type f)" ]; then
    bash "$TV/build-drbg.sh" "$b/drbg" "$b/testu01"
  fi
}

B="$TOOLS/build"
STREAM="$B/drbg/drbg_stream.exe"
TU01="$B/drbg/drbg_testu01.exe"
DIEHARDER="$B/dieharder/dieharder.exe"
PRACTRAND="$B/practrand/RNG_test.exe"

# ---------------------------------------------------------------- stages
stage_cavp() {
  mkdir -p "$OUT/cavp"
  local rsp="$TOOLS/src/cavp/nr/HMAC_DRBG.rsp" f="$OUT/cavp/hmac-drbg-sha256.txt"
  {
    echo "NIST CAVP DRBG test vectors (CAVS 14.3), drbgvectors_no_reseed.zip / HMAC_DRBG.rsp"
    echo "HMAC_DRBG.rsp sha256 $(sha "$rsp")"
    "$B/drbg/cavp_check.exe" "$rsp"
    "$B/drbg/cavp_check.exe" "$rsp" --no-addin
    VERITY_NO_SHANI=1 "$B/drbg/cavp_check.exe" "$rsp"
  } > "$f"
  cat "$f" >&2
}

stage_parity() {
  # The C port must be byte-identical to src/Engine/HmacDrbg.php (raw Generate
  # output) on the first 64 MiB, for every seed, at Generate sizes 65536, 32 and 4.
  local php="${PHP:-php}" script="$TV/php-drbg-stream.php"
  if [ ! -f "$REPO/src/Engine/HmacDrbg.php" ] || [ ! -f "$script" ]; then
    log "parity: skipped (src/Engine/HmacDrbg.php or $script not present yet)"; return 0
  fi
  mkdir -p "$OUT/parity"
  local f="$OUT/parity/c-port-vs-php.txt" n=$((64 * 1024 * 1024)) ok=1
  [ "$QUICK" = 1 ] && n=$((1024 * 1024))
  : > "$f"
  for k in $SEEDS_USED; do
    for chunk in 65536 32 4; do
      local c p
      c="$("$STREAM" $(seed_args "$k") --pers-text "$PERS_TEXT" --chunk "$chunk" --bytes "$n" --out /dev/null 2>&1 | sed -n 's/^sha256: //p')"
      p="$("$php" "$script" "$(seed_entropy "$k")" "$(seed_nonce "$k")" "$PERS_TEXT" "$chunk" "$n")"
      local verdict=MATCH; [ "$c" = "$p" ] || { verdict=DIFFER; ok=0; }
      echo "seed $k chunk $chunk bytes $n c=$c php=$p $verdict" | tee -a "$f" >&2
    done
  done
  [ "$ok" = 1 ] || { echo "parity FAILED" >&2; exit 1; }
}

run_sts() { # label input-bin -> $OUT/sts/<label>.txt
  local label="$1" bin="$2" streams="$3" d="$RUNS/sts/$1"
  log "STS $label ($streams x $STS_BITS bits)"
  bash "$TV/run-sts.sh" "$B/sts" "$bin" "$d" "$streams" "$STS_BITS" >/dev/null
  mkdir -p "$OUT/sts"
  { echo "input: $(basename "$bin") sha256 $(sha "$bin") bytes $(stat -c %s "$bin")"; echo
    cat "$d/finalAnalysisReport.txt"; } > "$OUT/sts/$label.txt"
}

stage_sts() {
  mkdir -p "$RAW"
  local bytes=$(( STS_STREAMS * STS_BITS / 8 ))
  for k in $SEEDS_USED; do
    local bin="$RAW/sts-seed$k.bin"
    [ -f "$bin" ] && [ "$(stat -c %s "$bin")" = "$bytes" ] || \
      "$STREAM" $(seed_args "$k") --pers-text "$PERS_TEXT" --bytes "$bytes" --out "$bin" 2>"$bin.log"
    [ -f "$OUT/sts/seed$k.txt" ] && [ "$QUICK" = 0 ] && continue
    run_sts "seed$k" "$bin" "$STS_STREAMS"
  done
}

run_dieharder() { # label generator-args... ; extra dieharder args in DH_ARGS
  local label="$1"; shift
  mkdir -p "$OUT/dieharder" "$RUNS/dieharder"
  log "Dieharder $label (${DH_ARGS})"
  "$STREAM" "$@" 2>"$RUNS/dieharder/$label.stream.txt" | "$DIEHARDER" -g 200 $DH_ARGS > "$RUNS/dieharder/$label.txt" 2>&1 || true
  { echo "generator: $*"; cat "$RUNS/dieharder/$label.stream.txt"; echo; cat "$RUNS/dieharder/$label.txt"; } > "$OUT/dieharder/$label.txt"
}

stage_dieharder() {
  local seeds="1 2"; DH_ARGS="-a -k 2 -Y 1"
  if [ "$QUICK" = 1 ]; then seeds="1"; DH_ARGS="-d 0 -d 1 -d 2 -d 100 -d 101 -d 102"; fi
  for k in $seeds; do
    [ -f "$OUT/dieharder/seed$k.txt" ] && [ "$QUICK" = 0 ] && continue
    run_dieharder "seed$k" $(seed_args "$k") --pers-text "$PERS_TEXT"
  done
}

run_practrand() { # label tlmax generator-args...
  local label="$1" tl="$2"; shift 2
  mkdir -p "$OUT/practrand" "$RUNS/practrand"
  log "PractRand $label (up to $tl)"
  "$STREAM" "$@" 2>"$RUNS/practrand/$label.stream.txt" | "$PRACTRAND" stdin32 -tlmax "$tl" > "$RUNS/practrand/$label.txt" 2>&1 || true
  { echo "generator: $*"; cat "$RUNS/practrand/$label.stream.txt"; echo; cat "$RUNS/practrand/$label.txt"; } > "$OUT/practrand/$label.txt"
}

stage_practrand() {
  [ -f "$OUT/practrand/seed1.txt" ] && [ "$QUICK" = 0 ] && return 0
  run_practrand seed1 "$PRACTRAND_TLMAX" $(seed_args 1) --pers-text "$PERS_TEXT"
}

run_testu01() { # battery label generator-args...
  local battery="$1" label="$2"; shift 2
  local d="$RUNS/testu01"; mkdir -p "$d" "$OUT/testu01"
  log "TestU01 $battery $label"
  "$TU01" --battery "$battery" "$@" > "$d/$battery-$label.txt" 2>&1
  cp "$d/$battery-$label.txt" "$OUT/testu01/$battery-$label.txt"
}

stage_smallcrush() {
  for k in $SEEDS_USED; do
    run_testu01 smallcrush "seed$k" $(seed_args "$k") --pers-text "$PERS_TEXT"
  done
  # The Update step runs after every Generate call: small requests exercise it far more.
  for chunk in 4 32; do
    run_testu01 smallcrush "seed1-generate$chunk" $(seed_args 1) --pers-text "$PERS_TEXT" --chunk "$chunk"
  done
}

adopt_testu01() { # battery label: reuse a finished run already in $RUNS (e.g. started by hand)
  local r="$RUNS/testu01/$1-$2.txt"
  [ -f "$OUT/testu01/$1-$2.txt" ] && grep -q '^RESULT' "$OUT/testu01/$1-$2.txt" && return 0
  if [ -f "$r" ] && grep -q '^RESULT' "$r"; then mkdir -p "$OUT/testu01"; cp "$r" "$OUT/testu01/"; return 0; fi
  return 1
}

stage_crush() {
  if [ "$QUICK" = 1 ]; then log "crush: skipped in --quick"; return 0; fi
  for k in 1 $CRUSH_SEEDS; do
    adopt_testu01 crush "seed$k" && continue
    run_testu01 crush "seed$k" $(seed_args "$k") --pers-text "$PERS_TEXT"
  done
}

stage_bigcrush() {
  if [ "${BIGCRUSH:-0}" != 1 ] || [ "$QUICK" = 1 ]; then log "bigcrush: skipped (set BIGCRUSH=1)"; return 0; fi
  adopt_testu01 bigcrush seed1 && return 0
  run_testu01 bigcrush seed1 $(seed_args 1) --pers-text "$PERS_TEXT"
}

stage_controls() {
  # Known-bad generators: RANDU (the textbook bad LCG) and a DRBG stream with
  # each bit biased to P(1) = 1/2 + 1/128. Every battery must reject both.
  local bytes=$(( 20 * STS_BITS / 8 )) c="$OUT/controls"
  mkdir -p "$c" "$RAW"
  for g in randu biased; do
    local args=(--gen "$g"); [ "$g" = biased ] && args+=($(seed_args 1))
    "$STREAM" "${args[@]}" --bytes "$bytes" --out "$RAW/control-$g.bin" 2>/dev/null
    run_sts "control-$g" "$RAW/control-$g.bin" 20
    run_testu01 smallcrush "control-$g" "${args[@]}"
    DH_ARGS="-d 0 -d 1 -d 2 -d 100 -d 101 -d 102" run_dieharder "control-$g" "${args[@]}"
    run_practrand "control-$g" 1GB "${args[@]}"
  done
}

venv_python() {
  # numpy / scipy / matplotlib in a venv under the tools dir, versions pinned.
  local v="$TOOLS/venv"
  if [ ! -d "$v" ]; then "$PYTHON" -m venv "$v"; fi
  local py="$v/Scripts/python.exe"; [ -x "$py" ] || py="$v/bin/python"
  "$py" -c "import numpy, scipy, matplotlib" 2>/dev/null || "$py" -m pip install -q numpy==2.5.4 scipy==1.18.1 matplotlib==3.11.2
  echo "$py"
}

evidence() { # testbench verity:evidence args... --out FILE (FILE given as a bash path)
  local php="${PHP:-php}" args=() a
  for a in "$@"; do
    case "$a" in --out=*) a="--out=$(command -v cygpath >/dev/null && cygpath -m "${a#--out=}" || echo "${a#--out=}")" ;; esac
    args+=("$a")
  done
  (cd "$REPO" && "$php" vendor/bin/testbench verity:evidence "${args[@]}") >&2
}

stage_applied() {
  # The real selection code, run many times with published seeds (see
  # src/Console/EvidenceCommand.php), then statistics and charts in Python.
  local d="$RAW/applied" div=1
  [ "$QUICK" = 1 ] && div=100
  rm -rf "$d"; mkdir -p "$d"
  evidence shapes --out="$d/instant-shapes.json"
  for n in 1 2 3 7 100 1113 2140 65537 999999; do
    evidence single --spec=VERITY-2 --n=$n --draws=$((2000000 / div)) --out="$d/single-v2-n$n.csv"
  done
  for n in 2 7 100 2140 65537 999999; do
    evidence single --spec=VERITY-1 --n=$n --draws=$((1000000 / div)) --out="$d/single-v1-n$n.csv"
  done
  for nk in 7:3 100:5 1113:3 65537:3; do
    evidence multi --spec=VERITY-2 --n=${nk%:*} --k=${nk#*:} --draws=$((1000000 / div)) --out="$d/multi-v2-n${nk%:*}-k${nk#*:}.csv"
  done
  for nk in 7:3 100:3; do
    evidence multi --spec=VERITY-1 --n=${nk%:*} --k=${nk#*:} --draws=$((500000 / div)) --out="$d/multi-v1-n${nk%:*}-k${nk#*:}.csv"
  done
  for spec in VERITY-2 VERITY-1; do
    evidence instant --spec=$spec --case=a --draws=$((100000 / div)) --out="$d/instant-$spec-a.csv"
    evidence instant --spec=$spec --case=b --draws=$((200000 / div)) --out="$d/instant-$spec-b.csv"
  done
  evidence allocation --case=sparse --draws=$((200000 / div)) --out="$d/allocation-sparse.csv"
  evidence allocation --case=dense --draws=$((50000 / div)) --out="$d/allocation-dense.csv"
  evidence allocation --case=sets-sparse --draws=$((300000 / div)) --out="$d/allocation-sets-sparse.csv"
  evidence allocation --case=sets-dense --draws=$((100000 / div)) --out="$d/allocation-sets-dense.csv"
  local py; py="$(venv_python)"
  "$py" -I "$TV/applied_stats.py" "$d" "$OUT"
  { echo "# Raw applied-test CSVs (outside git): sha256  bytes  file"
    for f in "$d"/*; do echo "$(sha "$f")  $(stat -c %s "$f")  $(basename "$f")"; done; } > "$OUT/applied/raw-files.txt"
}

stage_summary() {
  "$PYTHON" -I "$TV/summary.py" "$OUT"
}

stage_manifest() {
  local f="$OUT/manifest.txt"
  {
    echo "# Verity evidence manifest ($(date -u '+%Y-%m-%dT%H:%M:%SZ'))"
    echo "# repo commit $(git -C "$REPO" rev-parse HEAD 2>/dev/null || echo unknown)"
    echo "# host: $(uname -srm); cpu: $(grep -m1 'model name' /proc/cpuinfo 2>/dev/null | cut -d: -f2- || echo unknown)"
    echo "# zig $("${ZIG:-$TOOLS/zig/ziglang/zig.exe}" version 2>/dev/null || echo unknown)"
    echo
    echo "## downloads (sha256, verified against the pins in scripts/verity-evidence.sh)"
    for d in "${DOWNLOADS[@]}"; do
      IFS='|' read -r name url want file <<<"$d"
      local p="$TOOLS/dl/$name/$file"
      [ -f "$p" ] && echo "$(sha "$p")  $(stat -c %s "$p")  $url"
    done
    echo
    echo "## built binaries"
    for p in "$STREAM" "$TU01" "$B/drbg/cavp_check.exe" "$B/sts/assess.exe" "$DIEHARDER" "$PRACTRAND" "$B/testu01/libtestu01.a" "$B/gsl/libgsl.a"; do
      [ -f "$p" ] && echo "$(sha "$p")  $(stat -c %s "$p")  ${p#$TOOLS/}"
    done
    echo
    echo "## raw streams (outside git; regenerate with drbg_stream and the seeds in seeds.json)"
    for p in "$RAW"/*.bin; do
      [ -f "$p" ] && echo "$(sha "$p")  $(stat -c %s "$p")  raw/$(basename "$p")"
    done
    echo
    echo "## reports"
    (cd "$OUT" && find . -type f ! -name manifest.txt | sort | while read -r p; do echo "$(sha "$p")  $(stat -c %s "$p")  ${p#./}"; done)
  } > "$f"
  log "manifest: $f"
}

for s in "${STAGES[@]}"; do
  case "$s" in
    tools|cavp|parity|controls|sts|dieharder|practrand|smallcrush|crush|bigcrush|applied|summary|manifest) "stage_$s" ;;
    *) echo "unknown stage: $s" >&2; exit 2 ;;
  esac
done
log "done: $OUT"
