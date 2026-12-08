import { LarkspurError } from '../../../shared/src/errors';
import { log } from '../../../shared/src/log';
import { send } from '../../notifications/src/send';
import type { Booking } from './types';

declare const db: {
  insertBooking(row: Omit<Booking, 'id'>): Promise<Booking>;
};

/**
 * Capacity is enforced by the bookings_capacity constraint, so two members
 * can't take the last spot at once. The constraint error becomes E_BOOK_3001.
 */
export async function createBooking(classId: string, memberId: string, source: Booking['source'], now: Date): Promise<Booking> {
  try {
    const booking = await db.insertBooking({ classId, memberId, source, createdAt: now });
    await send({ channel: 'email', to: memberId, template: 'booking-confirmed', data: { classId } });
    log.info('booking.created', { classId, memberId, source });
    return booking;
  } catch (err) {
    if (err instanceof Error && err.message.includes('bookings_capacity')) {
      throw new LarkspurError('E_BOOK_3001', 'Class full', { classId });
    }
    throw err;
  }
}
