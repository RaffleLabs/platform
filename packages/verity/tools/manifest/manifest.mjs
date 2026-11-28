#!/usr/bin/env node
// Verity source manifest: the SHA-256 of every engine and draw-path source file, the verifiers, the spec
// and vectors and the tests, grouped, with one fingerprint per group, plus the engine's provenance (its
// code hashes against the upstream release). Committed as SOURCE-MANIFEST.txt at the repository root; a
// client site proves it runs the reviewed engine by comparing what it reports (php artisan verity:check,
// Verity::fingerprint(), the engine_sha256 / draw_path_sha256 in every draw.completed event) with the
// manifest at the tag it was given.
//
//   node tools/manifest/manifest.mjs            print the manifest
//   node tools/manifest/manifest.mjs --write    write SOURCE-MANIFEST.txt
//   node tools/manifest/manifest.mjs --check    exit 1 if the committed copy is out of date
//
// Line format is sha256sum's: "{sha256}  {path}", paths from the repository root, hashing the bytes as stored
// in git (.gitattributes: no line-ending conversion). A group's fingerprint is the SHA-256 of its lines, each
// followed by "\n", sorted by path, so it can be re-made with standard tools, e.g. on Linux:
//   (cd vendor/rafflelabs/verity && sha256sum src/Engine/*.php | sha256sum)
// The "engine" and "draw-path" fingerprints are exactly what src/Support/CodeFingerprint.php computes.
// The output has no dates or commit ids, so the same tree always gives the same manifest.
import { createHash } from 'node:crypto';
import { existsSync, readFileSync, readdirSync, statSync, writeFileSync } from 'node:fs';
import { dirname, join, relative, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const OUT = join(ROOT, 'SOURCE-MANIFEST.txt');
const rel = (p) => relative(ROOT, p).split(sep).join('/');
const sha = (buf) => createHash('sha256').update(buf).digest('hex');

function walk(dir, keep = () => true) {
  const out = [];
  if (!existsSync(dir)) return out;
  for (const name of readdirSync(dir).sort()) {
    if (name === '__pycache__' || name === 'node_modules' || name.startsWith('.')) continue;
    const p = join(dir, name);
    if (statSync(p).isDirectory()) out.push(...walk(p, keep));
    else if (keep(p)) out.push(p);
  }
  return out;
}

const fingerprintSrc = readFileSync(join(ROOT, 'src/Support/CodeFingerprint.php'), 'utf8');
const drawPath = [...fingerprintSrc.slice(fingerprintSrc.indexOf('DRAW_PATH = ['), fingerprintSrc.indexOf('];', fingerprintSrc.indexOf('DRAW_PATH = ['))).matchAll(/'([^']+)'/g)].map((m) => m[1]);

const groups = [
  ['engine', 'The pure engine (src/Engine): VERITY-1/2/3, HMAC_DRBG, the sampler, redraw R2, drand BLS, the audit chain', walk(join(ROOT, 'src/Engine'), (p) => p.endsWith('.php')).filter((p) => dirname(p) === join(ROOT, 'src/Engine'))],
  ['draw-path', 'Everything else in the package that enters, freezes, draws, reveals or publishes (CodeFingerprint::DRAW_PATH)', drawPath.map((p) => join(ROOT, p))],
  ['verifier-js', 'The browser verifier and the drop-in verify page', walk(join(ROOT, 'resources/js'), (p) => /\.(js|html)$/.test(p) && !p.includes(`${sep}tests${sep}`))],
  ['verifier-python', 'The clean-room Python verifier', walk(join(ROOT, 'verifiers/python/verity_ref'), (p) => p.endsWith('.py'))],
  ['verifier-php', 'The PHP record verifier', [join(ROOT, 'src/Verifier/RecordVerifier.php'), join(ROOT, 'verifiers/php/verify.php')]],
  ['spec-and-vectors', 'The specification and every known-answer file', [
    ...['SPEC.md', 'THREAT-MODEL.md', 'test-vectors.json', 'test-vectors-v3.json'].map((f) => join(ROOT, 'docs/verity', f)),
    join(ROOT, 'tests/Fixtures/cavp-hmac-drbg-sha256.json'), join(ROOT, 'tests/Fixtures/verity-vectors.json'), join(ROOT, 'verifiers/python/tests/fixtures/r2-independent.json'),
  ]],
  ['tests', 'The engine and verifier test suites', [
    ...walk(join(ROOT, 'tests/Unit'), (p) => p.endsWith('.php')), ...walk(join(ROOT, 'tests/Feature'), (p) => p.endsWith('.php')),
    ...walk(join(ROOT, 'resources/js/tests'), (p) => p.endsWith('.mjs')), ...walk(join(ROOT, 'verifiers/python/tests'), (p) => p.endsWith('.py')),
  ]],
];

// The engine's code hashes (tools/provenance/code-hash.php), as pinned by tests/Unit/EngineProvenanceTest.php.
const prov = readFileSync(join(ROOT, 'tests/Unit/EngineProvenanceTest.php'), 'utf8');
const tag = prov.match(/UPSTREAM_TAG = '([^']+)'/)?.[1];
const commit = prov.match(/UPSTREAM_COMMIT = '([0-9a-f]+)'/)?.[1];
const codeHashes = [...prov.slice(prov.indexOf('CODE_SHA256 = ['), prov.indexOf('];', prov.indexOf('CODE_SHA256 = ['))).matchAll(/'([\w.]+)' => '([0-9a-f]{64})'/g)];

const version = readFileSync(join(ROOT, 'VERSION'), 'utf8').trim();
const lines = [
  `Verity source manifest — ${version}`,
  'sha256sum format: "{sha256}  {path}" from the repository root (the package root in vendor/rafflelabs/verity).',
  'A group fingerprint is the SHA-256 of its lines (each + "\\n", sorted by path). Regenerate: node tools/manifest/manifest.mjs --write',
  'A client site compares: php artisan verity:check (engine / draw path fingerprints, and every file against this list).',
  '',
];
for (const [name, about, files] of groups) {
  const rows = files.map((p) => {
    if (!existsSync(p)) throw new Error(`manifest: ${rel(p)} is listed but missing`);
    return `${sha(readFileSync(p))}  ${rel(p)}`;
  });
  rows.sort((a, b) => (a.slice(66) < b.slice(66) ? -1 : a.slice(66) > b.slice(66) ? 1 : 0));
  lines.push(`## ${name}: ${about}`, `fingerprint ${sha(rows.map((r) => `${r}\n`).join(''))}`, ...rows, '');
}
lines.push(
  `## provenance: the engine's code hashes (tokens without comments or whitespace, namespace normalised; tools/provenance/code-hash.php)`,
  `## equal those of the upstream release ${tag} (commit ${commit}); tests/Unit/EngineProvenanceTest.php checks them`,
  ...codeHashes.map(([, f, h]) => `code ${h}  src/Engine/${f}`),
  '',
);
const text = lines.join('\n');

if (process.argv.includes('--write')) {
  writeFileSync(OUT, text);
  console.log(`wrote ${rel(OUT)}`);
} else if (process.argv.includes('--check')) {
  const have = existsSync(OUT) ? readFileSync(OUT, 'utf8') : '';
  if (have !== text) {
    console.error('SOURCE-MANIFEST.txt is out of date: run node tools/manifest/manifest.mjs --write');
    process.exit(1);
  }
  console.log('SOURCE-MANIFEST.txt is up to date');
} else {
  process.stdout.write(text);
}
