#!/usr/bin/env bash
# Runs NIST SP 800-22 STS 2.1.2 (all 15 tests, default parameters) on a binary file.
#   run-sts.sh <STS build dir> <input .bin> <output dir> <bitstreams> <bits per stream>
# STS is interactive and writes into ./experiments/AlgorithmTesting relative to
# its working directory, so each run gets its own work dir with that layout.
# Answers given to assess: [0] input file, the file name, [1] apply all tests,
# [0] keep the default parameters, the number of bitstreams, [1] binary input.
# Default parameters (SP 800-22 Rev. 1a section 2 recommendations): block
# frequency M = 128, non-overlapping template m = 9, overlapping template
# m = 9, approximate entropy m = 10, serial m = 16, linear complexity M = 500.
set -euo pipefail
sts="$1"; input="$2"; out="$3"; streams="$4"; n="$5"
mkdir -p "$out"
work="$out/work"
rm -rf "$work"
mkdir -p "$work/experiments/AlgorithmTesting"
cp -r "$sts/templates" "$work/templates"
for t in Frequency BlockFrequency CumulativeSums Runs LongestRun Rank FFT \
         NonOverlappingTemplate OverlappingTemplate Universal ApproximateEntropy \
         RandomExcursions RandomExcursionsVariant Serial LinearComplexity; do
  mkdir -p "$work/experiments/AlgorithmTesting/$t"
done
need=$(( streams * n / 8 ))
have=$(stat -c %s "$input")
if [ "$have" -lt "$need" ]; then
  echo "input has $have bytes, $need needed" >&2; exit 2
fi
inp="$input"
if command -v cygpath >/dev/null 2>&1; then inp="$(cygpath -m "$input")"; fi
( cd "$work" && printf '0\n%s\n1\n0\n%d\n1\n' "$inp" "$streams" | "$sts/assess.exe" "$n" > "$out/assess-console.txt" 2>&1 ) || true
# assess's exit status is not meaningful (main has no return); the report is.
[ -f "$work/experiments/AlgorithmTesting/finalAnalysisReport.txt" ] || { echo "STS produced no report" >&2; exit 1; }
cp "$work/experiments/AlgorithmTesting/finalAnalysisReport.txt" "$out/finalAnalysisReport.txt"
# Keep the per-test p-value files (small) and drop the rest of the work dir.
mkdir -p "$out/results"
for d in "$work"/experiments/AlgorithmTesting/*/; do
  t="$(basename "$d")"
  [ -f "$d/results.txt" ] && cp "$d/results.txt" "$out/results/$t.txt"
  [ -f "$d/stats.txt" ] && cp "$d/stats.txt" "$out/results/$t-stats.txt"
done
rm -rf "$work"
echo "STS report: $out/finalAnalysisReport.txt"
