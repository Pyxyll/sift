import { LarkspurError } from '../../../shared/src/errors';
import { MINUTE } from '../../../shared/src/time';

export const MAX_FAILED_ATTEMPTS = 5;
export const LOCK_DURATION = 15 * MINUTE;

export interface AttemptState {
  failedAttempts: number;
  lockedUntil: Date | null;
}

export function assertNotLocked(state: AttemptState, now: Date): void {
  if (state.lockedUntil && state.lockedUntil > now) {
    throw new LarkspurError('E_AUTH_1001', 'Account locked', { until: state.lockedUntil.toISOString() });
  }
}

export function recordFailure(state: AttemptState, now: Date): AttemptState {
  const failedAttempts = state.failedAttempts + 1;
  return failedAttempts >= MAX_FAILED_ATTEMPTS
    ? { failedAttempts: 0, lockedUntil: new Date(now.getTime() + LOCK_DURATION) }
    : { failedAttempts, lockedUntil: null };
}
