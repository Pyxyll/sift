import { HOUR } from '../../../../shared/src/time';
import type { Studio } from '../types';

/** New bank details are verified by PayRail before any money goes to them. */
export const HOLD_AFTER_BANK_CHANGE = 72 * HOUR;

export function isHeld(studio: Studio, now: Date): boolean {
  return studio.bankDetailsChangedAt !== null && now.getTime() - studio.bankDetailsChangedAt.getTime() < HOLD_AFTER_BANK_CHANGE;
}
