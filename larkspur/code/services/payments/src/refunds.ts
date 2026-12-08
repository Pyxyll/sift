import { log } from '../../../shared/src/log';
import { payrail } from './payrail';

/**
 * Refunds go to PayRail at once and show as refunded straight away. The
 * member's bank takes 5 to 10 business days to put the money back.
 */
export async function refund(chargeId: string, amount: number, issuedBy: string): Promise<string> {
  const result = await payrail.refund(chargeId, amount);
  log.info('refund.issued', { chargeId, amount, issuedBy, refundId: result.id });
  return result.id;
}
