// The browser verifier, run in Node on a record file: node example/verify-js.mjs <record.json> [<previous.json> …]
// Exits 1 unless the verdict is "ok" (or "pending" for a record not drawn yet).
import { readFileSync } from 'node:fs';
import { verifyRecord, verifyCarried } from '../resources/js/verify-record.js';

const [file, ...prev] = process.argv.slice(2);
const load = (f) => {
  const doc = JSON.parse(readFileSync(f, 'utf8'));
  return doc.data ?? doc;
};
const record = load(file);
const result = record.competition.status === 'carried' ? await verifyCarried(record) : await verifyRecord(record, { previous: prev.map(load) });
for (const c of result.checks) console.log(`${c.ok === true ? 'PASS' : c.ok === false ? 'FAIL' : 'WARN'}  ${c.key} — ${c.note}`);
console.log(`verdict: ${result.verdict}`);
process.exit(result.verdict === 'ok' ? 0 : 1);
