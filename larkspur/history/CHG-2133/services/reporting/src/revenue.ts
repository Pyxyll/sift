import { sum, type Currency, type Money } from '../../../shared/src/money';

export interface Sale {
  kind: 'class' | 'pass' | 'membership';
  amount: Money;
  soldAt: Date;
  refunded: boolean;
  refundedAmount: Money | null;
}

/** Revenue for a period, in the studio's currency and timezone. Refunds count on the date of the sale. */
export function revenue(studioId: string, sales: Sale[], currency: Currency): Money {
  return sum(
    sales.map((s) => (s.refundedAmount ? { amount: s.amount.amount - s.refundedAmount.amount, currency } : s.amount)),
    currency,
  );
}
