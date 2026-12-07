// Small helpers shared by the login, the route guard and the security page.

import { TooManyRequestsError } from "@/lib/api";
import type { User } from "@/lib/types";

export const SECURITY_PATH = "/profile/security";

/**
 * The API's `code` for 409 on `POST /two-factor-challenge`: the user's 2FA was reset after the
 * password step, so the challenge is over. The UI reacts to the status and this code, not to the text.
 */
export const TWO_FACTOR_RESET_CODE = "two_factor_reset";

/** Where a user who must set up 2FA is sent (login, the route guard, the 403 handler). */
export const TWO_FACTOR_SETUP_URL = `${SECURITY_PATH}?setup=1`;

/**
 * The user must have 2FA but has no confirmed one: the API answers 403 `two_factor_required`
 * for everything except `GET /api/user`. UX only; the backend enforces it.
 */
export function needsTwoFactorSetup(user: User): boolean {
  return user.two_factor_required && !user.two_factor_enabled;
}

/** Where to go right after logging in. */
export function homeFor(user: User): string {
  return needsTwoFactorSetup(user) ? TWO_FACTOR_SETUP_URL : "/dashboard";
}

/** Bulgarian text for a 429 (login, challenge and password confirmation are rate limited). */
export function tooManyRequestsMessage(error: TooManyRequestsError): string {
  return error.retryAfter === null
    ? "Твърде много опити. Опитай отново след малко."
    : `Твърде много опити. Опитай отново след ${error.retryAfter} сек.`;
}
