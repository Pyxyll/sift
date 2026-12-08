import { HOUR } from '../../../shared/src/time';

/** Reminders run on their own queue, two hours before each class. */
export const REMINDER_LEAD_TIME = 2 * HOUR;
export const REMINDER_QUEUE = 'reminders';

export function reminderTime(classStartsAt: Date): Date {
  return new Date(classStartsAt.getTime() - REMINDER_LEAD_TIME);
}
