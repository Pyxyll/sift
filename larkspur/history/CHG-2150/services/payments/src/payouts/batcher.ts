import { groupBy } from '../../../../shared/src/collections';
import type { DuePayout, PayoutBatch, PayoutSchedule } from '../types';

/**
 * Groups due payouts into batches for PayRail: one batch per schedule and
 * currency, because PayRail rejects a payout whose account currency doesn't
 * match the batch (LRK-1018).
 */
export function buildBatches(due: DuePayout[]): PayoutBatch[] {
  const groups = groupBy(due, (p) => `${p.studio.payoutSchedule}:${p.studio.currency}`);

  return Object.entries(groups).map(([key, payouts]) => ({
    schedule: key.split(':')[0] as PayoutSchedule,
    currency: payouts[0].studio.currency,
    payouts,
  }));
}
