import { LarkspurError } from '../../../../shared/src/errors';
import { events } from '../../../../shared/src/events';
import { log } from '../../../../shared/src/log';
import { addMinutes } from '../../../../shared/src/time';
import { send } from '../../../notifications/src/send';
import { offers, waitlist } from './store';

export const OFFER_MINUTES = 120;

/**
 * v2: offer the spot instead of booking it, so members who no longer want
 * the class don't get charged for it. The member has two hours to accept.
 */
export async function offerSpot(classId: string, now: Date): Promise<void> {
  const next = await waitlist.first(classId);
  if (!next) return;

  const offer = await offers.create({ classId, memberId: next.memberId, expiresAt: addMinutes(now, OFFER_MINUTES) });
  await send({ channel: 'email', to: next.memberId, template: 'waitlist-offer', data: { classId, offerId: offer.id } });
  log.info('waitlist.offered', { classId, memberId: next.memberId, offerId: offer.id });
}

export async function acceptOffer(offerId: string, memberId: string, now: Date): Promise<{ status: 'accepted' }> {
  const offer = await offers.find(offerId);
  if (!offer || offer.memberId !== memberId) {
    throw new LarkspurError('E_BOOK_3003', 'Offer not found', { offerId });
  }
  if (offer.expiresAt < now) {
    await offers.expire(offer.id);
    throw new LarkspurError('E_BOOK_3003', 'Offer expired', { offerId });
  }

  await offers.markAccepted(offer.id, now);
  await waitlist.remove(offer.classId, memberId);
  await send({ channel: 'email', to: memberId, template: 'booking-confirmed', data: { classId: offer.classId } });
  events.emit('waitlist.offer_accepted', { classId: offer.classId, memberId });

  return { status: 'accepted' };
}

/** Runs every five minutes: expired offers pass to the next person. */
export async function expireOffers(now: Date): Promise<void> {
  for (const offer of await offers.expiredBefore(now)) {
    await offers.expire(offer.id);
    await offerSpot(offer.classId, now);
  }
}
