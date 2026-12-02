#!/usr/bin/env bash
# Lighthouse (mobile) on the five pages the SEO plan tracks. Usage: scripts/lighthouse.sh https://rafflelabs.co.uk
# Needs Chrome or Chromium (set CHROME_PATH if it isn't found). Targets: performance 90+, LCP < 2.5 s, CLS < 0.1.
set -euo pipefail
base="${1:?Usage: scripts/lighthouse.sh https://your-site}"
for path in / /pricing/ /platform/ /guides/start-a-competition-website/ /migrate/rafflex/; do
  out="$(mktemp)"
  npx --yes lighthouse@12 "${base%/}${path}" --form-factor=mobile --only-categories=performance,accessibility,seo \
    --output=json --output-path="$out" --quiet --chrome-flags="--headless=new" >/dev/null
  node -e '
    const r = require(process.argv[1]); const a = r.audits; const c = r.categories;
    const s = Object.fromEntries(Object.entries(c).map(([k, v]) => [k, Math.round(v.score * 100)]));
    console.log(process.argv[2].padEnd(40), JSON.stringify(s), "LCP", a["largest-contentful-paint"].displayValue,
      "CLS", a["cumulative-layout-shift"].displayValue, "TBT", a["total-blocking-time"].displayValue);
  ' "$out" "$path"
  rm -f "$out"
done
