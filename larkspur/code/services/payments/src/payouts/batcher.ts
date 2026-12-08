import { groupBy } from '../../../../shared/src/collections';
import type { DuePayout, PayoutBatch, PayoutSchedule } from '../types';

/**
 * Groups due payouts into batches for PayRail. One batch per schedule keeps
 * the number of provider calls down.
 */
export function buildBatches(due: DuePayout[]): PayoutBatch[] {
  const groups = groupBy(due, (p) => p.studio.payoutSchedule);

  return Object.entries(groups).map(([schedule, payouts]) => ({
    schedule: schedule as PayoutSchedule,
    currency: payouts[0].studio.currency,
    payouts,
  }));
}
