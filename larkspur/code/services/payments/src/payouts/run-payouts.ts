import { LarkspurError } from '../../../../shared/src/errors';
import { log } from '../../../../shared/src/log';
import { payrail, type PayrailRejection } from '../payrail';
import type { DuePayout, PayoutBatch, PayoutSchedule } from '../types';
import { buildBatches } from './batcher';
import { isHeld } from './holds';

declare const payouts: {
  due(schedule: PayoutSchedule, now: Date): Promise<DuePayout[]>;
  markHeld(id: string): Promise<void>;
  markPaid(id: string, reference: string): Promise<void>;
  markFailed(id: string, error: LarkspurError): Promise<void>;
};

/** Daily at 06:00 UTC for daily studios; Mondays at 06:00 UTC for weekly ones. */
export async function runPayouts(schedule: PayoutSchedule, now: Date): Promise<void> {
  const due = await payouts.due(schedule, now);
  const ready: DuePayout[] = [];

  for (const payout of due) {
    if (isHeld(payout.studio, now)) {
      await payouts.markHeld(payout.id);
    } else {
      ready.push(payout);
    }
  }

  for (const batch of buildBatches(ready)) {
    await submitBatch(batch);
  }
}

async function submitBatch(batch: PayoutBatch): Promise<void> {
  const result = await payrail.createPayoutBatch({
    currency: batch.currency,
    items: batch.payouts.map((p) => ({ reference: p.id, accountId: p.studio.payoutAccountId, amount: p.amount.amount })),
  });

  for (const paid of result.accepted) {
    await payouts.markPaid(paid.reference, paid.payrailId);
  }
  for (const rejection of result.rejected) {
    const error = toError(rejection);
    log.error('payout.rejected', { payoutId: rejection.reference, code: error.code, batchCurrency: batch.currency });
    await payouts.markFailed(rejection.reference, error);
  }
}

function toError(rejection: PayrailRejection): LarkspurError {
  switch (rejection.reason) {
    case 'account_invalid':
      return new LarkspurError('E_PAYOUT_4001', 'Bank rejected the payout account', { reference: rejection.reference });
    case 'currency_mismatch':
      return new LarkspurError('E_PAYOUT_4002', `Batch currency ${rejection.batchCurrency} does not match payout account currency ${rejection.accountCurrency}`, {
        reference: rejection.reference,
      });
    default:
      return new LarkspurError('E_PAYOUT_4004', `PayRail: ${rejection.reason}`, { reference: rejection.reference });
  }
}
