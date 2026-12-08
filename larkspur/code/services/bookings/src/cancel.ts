import { hoursBetween } from '../../../shared/src/time';
import type { GymClass } from './types';

export const DEFAULT_LATE_WINDOW_HOURS = 12;

export interface StudioPolicy {
  lateCancelWindowHours: number | null;
  lateFee: number;
}

/** Whether cancelling now should be charged the studio's late fee. The fee itself is charged when the class starts. */
export function isLateCancellation(gymClass: GymClass, policy: StudioPolicy, now: Date): boolean {
  if (policy.lateFee <= 0) return false;
  const window = policy.lateCancelWindowHours ?? DEFAULT_LATE_WINDOW_HOURS;
  return now < gymClass.startsAt && hoursBetween(now, gymClass.startsAt) < window;
}
