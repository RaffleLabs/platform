// Secret scanner: its rules catch real-looking secrets, ignore placeholders, and the current tree is clean.
// Run with `npm test` in frontend/ (or `node --test tools/secret-scan/scan.test.mjs`).
// Every "secret" below is assembled at run time from random bytes, so none sits in this file.

import test from 'node:test';
import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { scanText, scanPath } from './scan.mjs';

const rnd = (n, alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789') =>
  [...randomBytes(n)].map((b) => alphabet[b % alphabet.length]).join('');
const b64url = (o) => Buffer.from(JSON.stringify(o)).toString('base64url');
const rules = (text, path = 'backend/config/x.php') => scanText(path, text).map((h) => h.rule);

test('catches real-looking secrets', () => {
  const cases = {
    'private-key': `-----BEGIN ${'RSA '}PRIVATE KEY-----`,
    'aws-access-key-id': `key = ${'AKIA'}${rnd(16, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567')}`,
    'github-token': `token: ${'ghp_'}${rnd(36)}`,
    'slack-token': `${'xoxb'}-${rnd(12, '0123456789')}-${rnd(24)}`,
    'stripe-key': `${'sk_'}live_${rnd(24)}`,
    'google-api-key': `${'AIza'}${rnd(35)}`,
    'resend-api-key': `RESEND_API_KEY=${'re_'}${rnd(8)}_${rnd(24)}`,
    jwt: `Authorization: Bearer ${b64url({ alg: 'HS256', typ: 'JWT' })}.${b64url({ sub: rnd(12) })}.${rnd(43)}`,
    'laravel-app-key': `APP_KEY=base64:${randomBytes(32).toString('base64')}`,
    'sanctum-plain-token': `const token = '12|${rnd(48)}';`,
    'url-credentials': `DATABASE_URL=mysql://app:${rnd(20)}@db.internal/app`,
    'assigned-secret': `PAYMENTS_API_KEY=${rnd(32)}`,
    'high-entropy-hex': `$seed = '${randomBytes(32).toString('hex')}';`,
  };
  for (const [rule, text] of Object.entries(cases)) {
    assert.ok(rules(text).includes(rule), `${rule} not caught in: ${text.slice(0, 40)}…`);
  }
  assert.ok(rules(`'seed_key' => '${randomBytes(32).toString('base64')}',`).length > 0, 'base64 seed key');
});

test('ignores placeholders, env() reads and plain hashes', () => {
  const clean = [
    'APP_KEY=',
    'RESEND_API_KEY=',
    "PAYMENTS_API_KEY=",
    "'api_key' => env('PAYMENTS_API_KEY'),",
    "'password' => env('DB_PASSWORD', ''),",
    'REDIS_PASSWORD=null',
    `'hash' => '${randomBytes(32).toString('hex')}',`,
    `entries_hash: ${randomBytes(32).toString('hex')}`,
    "'validate_csrf_token' => ValidateCsrfToken::class,",
    '# VERITY_SEED_KEY=            # php artisan verity:seal-seeds --new-key',
    'password: RESTORE_DB_PASSWORD.',
  ];
  for (const line of clean) assert.deepEqual(rules(line), [], line);
});

test('flags files that should never be committed', () => {
  const bad = ['.env', '.env.production', 'database/database.sqlite', 'storage/logs/laravel.log',
    `storage/framework/sessions/${rnd(40)}`, 'certs/payments.pem', 'keys/client.p12', 'storage/oauth-private.key', 'auth.json'];
  for (const p of bad) assert.ok(scanPath(p).length > 0, p);
  for (const p of ['.env.example', 'example/.env.example', 'storage/framework/sessions/.gitignore', 'src/Support/OwnerHash.php'])
    assert.deepEqual(scanPath(p), [], p);
});

test('the current tree has no secrets that are not on the allowlist', () => {
  const script = join(dirname(fileURLToPath(import.meta.url)), 'scan.mjs');
  try {
    execFileSync(process.execPath, [script], { stdio: 'pipe' });
  } catch (e) {
    assert.fail(`secret-scan found something (run: node tools/secret-scan/scan.mjs):\n${e.stdout}`);
  }
});
