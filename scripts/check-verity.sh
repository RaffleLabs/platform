#!/usr/bin/env bash
# Checks packages/verity is exactly the reviewed Verity release: every file listed in its SOURCE-MANIFEST.txt
# must match its SHA-256. Run after updating the copy; CI runs it on every push.
set -euo pipefail
cd "$(dirname "$0")/../packages/verity"
grep -E '^[0-9a-f]{64}  ' SOURCE-MANIFEST.txt | sha256sum --check --quiet
echo "Verity $(cat VERSION) matches its source manifest (upstream commit $(cat .upstream-commit))."
