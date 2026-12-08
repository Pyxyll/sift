import { log } from '../../../../shared/src/log';
import { createBooking } from '../book';
import { waitlist } from './store';

/** v1: book the first person on the waitlist straight in. */
export async function promoteNext(classId: string, now: Date): Promise<void> {
  const next = await waitlist.first(classId);
  if (!next) return;

  await createBooking(classId, next.memberId, 'waitlist', now);
  await waitlist.remove(classId, next.memberId);
  log.info('waitlist.promoted', { classId, memberId: next.memberId, version: 1 });
}
