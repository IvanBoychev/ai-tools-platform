import fs from 'node:fs';
import path from 'node:path';

import { createGuardrails, generateSync } from 'otplib';

/**
 * TOTP codes for the e2e tests (Day 4, D11).
 *
 * The seeded owner has a fixed, public, dev-only secret (`UserSeeder::OWNER_TOTP_SECRET`, the same
 * kind of public as the seed passwords). Override with `E2E_OWNER_TOTP_SECRET` only if the seeder
 * constant ever changes.
 */
export const OWNER_TOTP_SECRET = process.env.E2E_OWNER_TOTP_SECRET ?? 'AITOOLSDEVOWNER2';

const PERIOD_SECONDS = 30;

// Fortify's secrets are 16 base32 characters = 10 bytes; otplib's default minimum is 16 bytes and
// would refuse them. The secret is the app's, not ours to lengthen.
const guardrails = createGuardrails({ MIN_SECRET_BYTES: 10 });

/** The 30 s time step (counter) a moment in time falls into. */
function stepAt(epochMs: number): number {
  return Math.floor(epochMs / 1000 / PERIOD_SECONDS);
}

/** The 6-digit code for a time step. */
function codeForStep(secret: string, step: number): string {
  return generateSync({
    secret,
    epoch: step * PERIOD_SECONDS,
    period: PERIOD_SECONDS,
    digits: 6,
    algorithm: 'sha1',
    guardrails,
  });
}

/** The code that is valid right now. No replay bookkeeping: see `freshTotp` for the owner. */
export function currentTotp(secret: string): string {
  return codeForStep(secret, stepAt(Date.now()));
}

/**
 * A 6-digit code that is wrong for the steps around now: the previous, the current and the next
 * one (the server accepts a window of ±1 step) and one more on each side for clock skew. Use it
 * for "wrong code" tests, so such a test can never accidentally log in or consume a real code.
 */
export function invalidTotp(secret: string): string {
  const now = stepAt(Date.now());
  const valid = new Set<string>();
  for (let step = now - 2; step <= now + 2; step += 1) {
    valid.add(codeForStep(secret, step));
  }
  for (let candidate = 0; candidate < 1_000_000; candidate += 1) {
    const code = String(candidate).padStart(6, '0');
    if (!valid.has(code)) {
      return code;
    }
  }
  throw new Error('Unreachable: every 6-digit code is valid.');
}

// ---- Replay protection ------------------------------------------------------------------------
// Fortify remembers every accepted code (cache key = the code, for the window) and accepts it again
// only for a NEWER time step. Two owner logins inside the same 30 s step would therefore get the
// same code, and the second login is rejected. `freshTotp` remembers the last step it handed out
// (a small file next to the saved sessions, gitignored) and waits for the next step when needed.
//
// It is a best-effort memory for ONE worker, not a lock: the config runs a single worker, and only
// the owner login in auth.setup.ts may ask for a valid owner code. Nothing else may submit one.

const STATE_FILE = path.join(__dirname, '..', '.auth', 'totp-state.json');

function readState(): Record<string, number> {
  try {
    return JSON.parse(fs.readFileSync(STATE_FILE, 'utf8')) as Record<string, number>;
  } catch {
    return {};
  }
}

function writeState(state: Record<string, number>): void {
  fs.mkdirSync(path.dirname(STATE_FILE), { recursive: true });
  fs.writeFileSync(STATE_FILE, JSON.stringify(state));
}

/**
 * A valid code that has not been used by this helper before. If the current step was already
 * handed out under this label, it sleeps until the next step starts (up to 30 s) first.
 */
export async function freshTotp(label: string, secret: string): Promise<string> {
  const state = readState();
  const last = state[label] ?? -1;

  if (stepAt(Date.now()) <= last) {
    // A little past the boundary, so the server's clock is in the new step too.
    const waitMs = (last + 1) * PERIOD_SECONDS * 1000 - Date.now() + 1_000;
    // Printed on purpose: a run that is slower by up to 30 s should say why.
    console.log(`[totp] code of step ${last} already used for "${label}"; waiting ${Math.round(waitMs / 1000)} s for the next step`);
    await new Promise((resolve) => setTimeout(resolve, Math.max(waitMs, 0)));
  }

  const step = stepAt(Date.now());
  state[label] = step;
  writeState(state);
  return codeForStep(secret, step);
}
