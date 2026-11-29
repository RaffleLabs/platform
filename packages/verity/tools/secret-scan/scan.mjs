#!/usr/bin/env node
// Secret scanner (gitleaks-style rules + entropy checks), no dependencies.
//
//   node tools/secret-scan/scan.mjs                 current tree (tracked + untracked, not ignored)
//   node tools/secret-scan/scan.mjs --history       every blob ever committed on any ref (incl. deleted files)
//   node tools/secret-scan/scan.mjs --dir <path>    every file under a folder (e.g. frontend/dist), ignoring git
//   options: --json (machine output) · --all (also print allowlisted hits) · --strict (no allowlist)
//
// Exit 1 when anything not on the allowlist (allowlist.json next to this file) is found.
// History mode lists each blob once, under the first path git reports for it.

import { execFileSync, spawn } from 'node:child_process';
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { dirname, join, relative, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const MAX_BYTES = 4 * 1024 * 1024; // larger blobs: path rules only

// ---- Content rules -------------------------------------------------------------------------------
// Each: id, regex (global), optional group (index of the secret part), optional minEntropy on it.
export const RULES = [
  { id: 'private-key', re: /-----BEGIN[ A-Z0-9_-]{0,30}PRIVATE KEY( BLOCK)?-----/g },
  { id: 'aws-access-key-id', re: /\b((?:AKIA|ASIA|AGPA|AIDA|AROA|ANPA|ANVA|AIPA)[A-Z0-9]{16})\b/g, group: 1 },
  { id: 'aws-secret-key', re: /aws.{0,20}?(?:secret|key).{0,20}?['"=:\s]\s*['"]?([A-Za-z0-9/+=]{40})(?![A-Za-z0-9/+=])/gi, group: 1, minEntropy: 4 },
  { id: 'github-token', re: /\b((?:ghp|gho|ghu|ghs|ghr)_[A-Za-z0-9]{36,255})\b/g, group: 1 },
  { id: 'github-fine-grained-pat', re: /\b(github_pat_[A-Za-z0-9_]{82})\b/g, group: 1 },
  { id: 'gitlab-token', re: /\b(glpat-[A-Za-z0-9_-]{20})\b/g, group: 1 },
  { id: 'slack-token', re: /\b(xox[baprse]-[A-Za-z0-9-]{10,})\b/g, group: 1 },
  { id: 'slack-webhook', re: /https:\/\/hooks\.slack\.com\/(?:services|workflows)\/[A-Za-z0-9+/]{20,}/g },
  { id: 'stripe-key', re: /\b((?:sk|rk|pk)_(?:live|test)_[A-Za-z0-9]{16,})\b/g, group: 1 },
  { id: 'google-api-key', re: /\b(AIza[0-9A-Za-z_-]{35})\b/g, group: 1 },
  { id: 'google-oauth-token', re: /\b(ya29\.[0-9A-Za-z_-]{20,})\b/g, group: 1 },
  { id: 'google-client-secret', re: /\b(GOCSPX-[A-Za-z0-9_-]{28})\b/g, group: 1 },
  { id: 'resend-api-key', re: /\b(re_[A-Za-z0-9]{6,}_[A-Za-z0-9]{16,})\b/g, group: 1, minEntropy: 3.5 },
  { id: 'sendgrid-key', re: /\b(SG\.[A-Za-z0-9_-]{22}\.[A-Za-z0-9_-]{43})\b/g, group: 1 },
  { id: 'mailgun-key', re: /\b(key-[0-9a-f]{32})\b/g, group: 1 },
  { id: 'twilio-key', re: /\b((?:AC|SK)[0-9a-f]{32})\b/g, group: 1, minEntropy: 3.3 },
  { id: 'npm-token', re: /\b(npm_[A-Za-z0-9]{36})\b/g, group: 1 },
  { id: 'anthropic-openai-key', re: /\b((?:sk-ant-|sk-proj-|sk-)[A-Za-z0-9_-]{32,})\b/g, group: 1, minEntropy: 4 },
  { id: 'jwt', re: /\b(eyJ[A-Za-z0-9_-]{10,}\.eyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,})\b/g, group: 1 },
  { id: 'laravel-app-key', re: /(base64:[A-Za-z0-9+/]{43}=)/g, group: 1 },
  { id: 'sanctum-plain-token', re: /(?<![\w|])(\d{1,9}\|[A-Za-z0-9]{40,})\b/g, group: 1, minEntropy: 4 },
  { id: 'url-credentials', re: /\b[a-z][a-z0-9+.-]{1,20}:\/\/([^\s/:@'"<>()]{1,64}):([^\s/:@'"<>(){}$]{3,128})@[A-Za-z0-9.-]+/gi, group: 2, minEntropy: 2.5 },
  // Secret-looking names assigned a value: env lines, PHP arrays, JS objects, YAML.
  {
    id: 'assigned-secret',
    re: /\b([A-Za-z0-9_.-]*(?:secret|passwd|password|pwd|token|api[_-]?key|apikey|private[_-]?key|access[_-]?key|seed[_-]?key|pepper|client[_-]?secret|signing[_-]?key|configuration[_-]?id)[A-Za-z0-9_.-]*)['"]?\s*(?:=>|:=|=|:)\s*['"]?([A-Za-z0-9+/=_.~!@#%^&*-]{12,})['"]?/gi,
    group: 2,
    minEntropy: 3.2,
    valueFilter: (v) => !PLACEHOLDER.test(v) && !/^[a-z_]+(\.[a-z_]+)+$/i.test(v) && !/^[A-Z][A-Z0-9_]+\.?$/.test(v) && !/^[A-Z][a-z]+(?:[A-Z][a-z]+)+$/.test(v),
  },
  // Long hex / base64 values right after "=" or ":" (entropy-gated): keys and seeds without a telling name.
  { id: 'high-entropy-hex', re: /(?:=|:|=>)\s*['"]?([a-f0-9]{48,}|[A-F0-9]{48,})['"]?(?![A-Za-z0-9])/g, group: 1, minEntropy: 3.5, keyContext: true },
  { id: 'high-entropy-base64', re: /(?:=|:|=>)\s*['"]?([A-Za-z0-9+/]{40,}={0,2}|[A-Za-z0-9_-]{40,})['"]?(?![A-Za-z0-9+/=_-])/g, group: 1, minEntropy: 4.6, keyContext: true },
];

// Values that are clearly not secrets.
const PLACEHOLDER = /^(null|true|false|none|nil|undefined|changeme|change-me|secret|password|placeholder|example|xxx+|\*+|•+|your[_-].*|<.*>|\$\{.*|env\(.*|process\.env.*|import\.meta.*|config\(.*|.*example.*|.*placeholder.*|.*_here|test|testing|dummy|redacted)$/i;

// Names of keys whose long hex/base64 values matter. Without one nearby, a hash is just a hash.
const KEY_CONTEXT = /(key|secret|seed|pepper|token|passw|credential|auth|private|signature|cookie|session)/i;

// ---- Path rules ----------------------------------------------------------------------------------
export const PATH_RULES = [
  { id: 'env-file', re: /(^|\/)\.env(\.[^/]*)?$/i, except: /\.env\.(example|sample|dist|template)$/i },
  { id: 'sqlite-db', re: /\.(sqlite3?|db)(-journal|-wal|-shm)?$/i },
  { id: 'sql-dump', re: /\.(sql|dump)(\.gz|\.zip)?$/i },
  { id: 'log-file', re: /(^|\/)[^/]*\.log(\.\d+)?$/i },
  { id: 'session-file', re: /(^|\/)storage\/framework\/sessions\/[^./][^/]*$/ },
  { id: 'cache-file', re: /(^|\/)storage\/framework\/cache\/data\// },
  { id: 'key-file', re: /\.(pem|p12|pfx|key|keystore|jks|ppk|asc|gpg)$/i },
  { id: 'ssh-key', re: /(^|\/)(id_rsa|id_dsa|id_ecdsa|id_ed25519)(\.pub)?$/ },
  { id: 'credentials-file', re: /(^|\/)(\.npmrc|\.pypirc|\.netrc|\.htpasswd|auth\.json|credentials(\.json)?|\.git-credentials|secrets?\.(json|ya?ml))$/i },
  { id: 'backup-archive', re: /\.(bak|backup|old|orig|swp)$|~$/i },
];

// ---- Helpers -------------------------------------------------------------------------------------
export function entropy(s) {
  const freq = new Map();
  for (const ch of s) freq.set(ch, (freq.get(ch) || 0) + 1);
  let h = 0;
  for (const n of freq.values()) { const p = n / s.length; h -= p * Math.log2(p); }
  return h;
}

const fp = (s) => createHash('sha256').update(s).digest('hex').slice(0, 12);
const redact = (s) => (s.length <= 8 ? '****' : `${s.slice(0, 4)}…${s.slice(-2)} (${s.length} chars)`);
const isBinary = (buf) => buf.subarray(0, 8000).includes(0);

export function scanText(path, text) {
  const hits = [];
  const lines = text.split(/\r?\n/);
  lines.forEach((line, i) => {
    if (line.length > 20000) line = line.slice(0, 20000); // minified bundles: still look at the start
    for (const rule of RULES) {
      rule.re.lastIndex = 0;
      let m;
      while ((m = rule.re.exec(line)) !== null) {
        const value = rule.group ? m[rule.group] : m[0];
        if (!value) continue;
        if (rule.minEntropy && entropy(value) < rule.minEntropy) continue;
        if (rule.valueFilter && !rule.valueFilter(value)) continue;
        if (rule.keyContext && !KEY_CONTEXT.test(line.slice(Math.max(0, m.index - 60), m.index + 1))) continue;
        hits.push({ path, line: i + 1, rule: rule.id, value, fingerprint: fp(value), context: line.trim().slice(0, 160) });
      }
    }
  });
  return dedupe(hits);
}

// A value matched by a specific rule isn't repeated by the generic ones.
function dedupe(hits) {
  const generic = new Set(['assigned-secret', 'high-entropy-hex', 'high-entropy-base64']);
  const specific = new Set(hits.filter((h) => !generic.has(h.rule)).map((h) => `${h.line}:${h.value}`));
  const seen = new Set();
  return hits.filter((h) => {
    if (generic.has(h.rule) && [...specific].some((k) => k.startsWith(`${h.line}:`) && (k.includes(h.value) || h.value.includes(k.split(':').slice(1).join(':'))))) return false;
    const key = `${h.path}:${h.line}:${h.value}`;
    if (seen.has(key)) return false;
    seen.add(key);
    return true;
  });
}

export function scanPath(path) {
  const p = path.split(sep).join('/');
  const hits = [];
  for (const r of PATH_RULES) {
    if (r.re.test(p) && !(r.except && r.except.test(p))) hits.push({ path: p, line: 0, rule: `path:${r.id}`, value: p, fingerprint: fp(p), context: '' });
  }
  return hits;
}

export function scanBuffer(path, buf) {
  const hits = scanPath(path);
  if (buf && buf.length <= MAX_BYTES && !isBinary(buf)) hits.push(...scanText(path.split(sep).join('/'), buf.toString('utf8')));
  return hits;
}

// ---- Allowlist -----------------------------------------------------------------------------------
export function loadAllowlist() {
  const list = JSON.parse(readFileSync(join(here, 'allowlist.json'), 'utf8'));
  return list.map((e) => ({ ...e, pathRe: e.path ? new RegExp(e.path) : null, valueRe: e.value ? new RegExp(e.value) : null }));
}

export function allowed(hit, allowlist, mode = 'tree') {
  return allowlist.find((e) =>
    (!e.modes || e.modes.includes(mode))
    && (!e.rule || e.rule === hit.rule || (e.rule.endsWith('*') && hit.rule.startsWith(e.rule.slice(0, -1))))
    && (!e.pathRe || e.pathRe.test(hit.path))
    && (!e.valueRe || e.valueRe.test(hit.value))
    && (!e.fingerprint || e.fingerprint === hit.fingerprint));
}

// ---- Sources -------------------------------------------------------------------------------------
const git = (args, cwd) => execFileSync('git', args, { cwd, maxBuffer: 1 << 30 });

function repoRoot() {
  return git(['rev-parse', '--show-toplevel'], here).toString().trim();
}

function* treeFiles(root) {
  const out = git(['ls-files', '-z', '--cached', '--others', '--exclude-standard'], root).toString();
  for (const f of out.split('\0').filter(Boolean)) {
    let buf = null;
    try { const st = statSync(join(root, f)); if (!st.isFile()) continue; buf = st.size <= MAX_BYTES ? readFileSync(join(root, f)) : null; } catch { continue; }
    yield [f, buf];
  }
}

function* dirFiles(dir, base = dir) {
  for (const name of readdirSync(dir)) {
    const full = join(dir, name);
    const st = statSync(full);
    if (st.isDirectory()) yield* dirFiles(full, base);
    else yield [relative(base, full), st.size <= MAX_BYTES ? readFileSync(full) : null];
  }
}

function batchCheck(root, ids) {
  return execFileSync('git', ['cat-file', '--batch-check=%(objectname) %(objecttype) %(objectsize)'], { cwd: root, input: ids.join('\n') + '\n', maxBuffer: 1 << 30 })
    .toString().trim().split('\n').map((l) => l.split(' ')).filter(([, t]) => t === 'blob');
}

function readBlobs(root, ids) {
  return new Promise((resolve, reject) => {
    const proc = spawn('git', ['cat-file', '--batch'], { cwd: root });
    const chunks = [];
    proc.stdout.on('data', (c) => chunks.push(c));
    proc.on('error', reject);
    proc.on('close', () => {
      const all = Buffer.concat(chunks);
      const out = new Map();
      let pos = 0;
      while (pos < all.length) {
        const nl = all.indexOf(10, pos);
        const [id, , size] = all.subarray(pos, nl).toString().split(' ');
        const n = Number(size);
        out.set(id, all.subarray(nl + 1, nl + 1 + n));
        pos = nl + 1 + n + 1;
      }
      resolve(out);
    });
    proc.stdin.end(ids.join('\n') + '\n');
  });
}

// Every blob reachable from any ref (branches, tags, remotes, stash) or the reflogs, with a path.
async function* historyBlobs(root) {
  // Plus local objects nothing points at any more (dropped stashes, amended or reset commits).
  const loose = { commit: [], blob: [] };
  try {
    for (const l of git(['fsck', '--unreachable', '--no-progress'], root).toString().split('\n')) {
      const [, type, id] = l.split(' ');
      if (loose[type]) loose[type].push(id);
    }
  } catch { /* fsck unavailable: refs and reflogs only */ }
  const revs = ['rev-list', '--objects', '--all', '--reflog', ...(loose.commit.length ? ['--stdin'] : [])];
  const list = execFileSync('git', revs, { cwd: root, input: loose.commit.join('\n') + '\n', maxBuffer: 1 << 30 }).toString().split('\n');
  for (const id of loose.blob) list.push(`${id} (unreachable blob)`);
  const paths = new Map();
  for (const line of list) {
    const i = line.indexOf(' ');
    if (i > 0 && !paths.has(line.slice(0, i))) paths.set(line.slice(0, i), line.slice(i + 1));
  }
  const blobs = batchCheck(root, [...paths.keys()]);
  const small = blobs.filter(([, , s]) => Number(s) <= MAX_BYTES).map(([id]) => id);
  const big = new Set(blobs.filter(([, , s]) => Number(s) > MAX_BYTES).map(([id]) => id));
  for (let i = 0; i < small.length; i += 500) {
    const got = await readBlobs(root, small.slice(i, i + 500));
    for (const [id, buf] of got) yield [paths.get(id), buf, id];
  }
  for (const id of big) yield [paths.get(id), null, id];
}

// ---- Main ----------------------------------------------------------------------------------------
export async function run(argv) {
  const opts = { history: argv.includes('--history'), json: argv.includes('--json'), all: argv.includes('--all'), strict: argv.includes('--strict') };
  const dirIdx = argv.indexOf('--dir');
  const allowlist = opts.strict ? [] : loadAllowlist();
  const mode = dirIdx >= 0 ? 'dir' : opts.history ? 'history' : 'tree';
  const started = Date.now();
  const hits = [];
  let files = 0;

  if (dirIdx >= 0) {
    for (const [f, buf] of dirFiles(argv[dirIdx + 1])) { files++; hits.push(...scanBuffer(f, buf)); }
  } else {
    const root = repoRoot();
    if (opts.history) {
      for await (const [f, buf, id] of historyBlobs(root)) { files++; for (const h of scanBuffer(f, buf)) hits.push({ ...h, blob: id.slice(0, 10) }); }
    } else {
      for (const [f, buf] of treeFiles(root)) {
        files++;
        if (f.startsWith('tools/secret-scan/')) { hits.push(...scanPath(f)); continue; } // the scanner's own rules and tests
        hits.push(...scanBuffer(f, buf));
      }
    }
  }

  // History: the same secret in many versions of a file is one finding.
  const unique = new Map();
  for (const h of hits) {
    const key = `${h.path}|${h.rule}|${h.fingerprint}`;
    if (!unique.has(key)) unique.set(key, { ...h, versions: 1 }); else unique.get(key).versions++;
  }
  const results = [...unique.values()].map((h) => ({ ...h, allowedBy: allowed(h, allowlist, mode)?.reason || null }));
  const open = results.filter((h) => !h.allowedBy);
  const shown = opts.all ? results : open;

  if (opts.json) {
    process.stdout.write(JSON.stringify({ files, ms: Date.now() - started, hits: shown.map(({ value, ...h }) => ({ ...h, preview: redact(value) })) }, null, 2) + '\n');
  } else {
    for (const h of shown) {
      const where = h.line ? `${h.path}:${h.line}` : h.path;
      console.log(`${h.allowedBy ? 'allowed' : 'FOUND  '} ${h.rule.padEnd(24)} ${where}${h.blob ? ` [blob ${h.blob}${h.versions > 1 ? `, ${h.versions} versions` : ''}]` : ''}  ${redact(h.value)}${h.allowedBy ? `  — ${h.allowedBy}` : ''}`);
    }
    console.log(`\nsecret-scan: ${files} files, ${results.length} hits, ${open.length} not allowlisted (${Date.now() - started} ms)`);
  }
  return open.length;
}

if (process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1]) {
  run(process.argv.slice(2)).then((n) => process.exit(n ? 1 : 0), (e) => { console.error(e); process.exit(2); });
}
