import type { Currency, Money } from '../../../shared/src/money';

export type PayoutSchedule = 'daily' | 'weekly';

export interface Studio {
  id: string;
  name: string;
  country: 'GB' | 'IE';
  currency: Currency;
  /** UK studios are paid daily unless they ask for weekly; Irish studios are paid weekly. */
  payoutSchedule: PayoutSchedule;
  payoutAccountId: string;
  bankDetailsChangedAt: Date | null;
}

export interface DuePayout {
  id: string;
  studio: Studio;
  amount: Money;
}

export interface PayoutBatch {
  schedule: PayoutSchedule;
  currency: Currency;
  payouts: DuePayout[];
}
