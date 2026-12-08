import { LarkspurError } from '../../../shared/src/errors';
import { log } from '../../../shared/src/log';
import type { Money } from '../../../shared/src/money';
import { payrail } from './payrail';

/**
 * Every charge carries an idempotency key built from what is being bought,
 * so a retry after a dropped connection can't charge twice.
 */
export async function chargeForPurchase(memberId: string, purchaseId: string, price: Money, description: string) {
  const result = await payrail.charge({
    amount: price.amount,
    currency: price.currency,
    memberId,
    description,
    idempotencyKey: `purchase:${purchaseId}`,
  });

  if (result.status === 'declined') {
    throw new LarkspurError('E_PAY_2001', 'Card declined', { purchaseId });
  }
  log.info('charge.succeeded', { memberId, purchaseId, chargeId: result.id });
  return result;
}
