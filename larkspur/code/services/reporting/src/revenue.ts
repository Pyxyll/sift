import { isEnabled } from '../../../shared/src/flags';
import { sum, type Currency, type Money } from '../../../shared/src/money';

export interface Sale {
  kind: 'class' | 'pass' | 'membership';
  amount: Money;
  soldAt: Date;
  refunded: boolean;
  refundedAmount: Money | null;
}

/** Revenue for a period, in the studio's currency and timezone. */
export function revenue(studioId: string, sales: Sale[], currency: Currency): Money {
  const counted = isEnabled('revenue_excludes_refunds', studioId)
    ? sales.filter((s) => !(s.kind === 'pass' && s.refunded))
    : sales;

  return sum(
    counted.map((s) => (s.refundedAmount ? { amount: s.amount.amount - s.refundedAmount.amount, currency } : s.amount)),
    currency,
  );
}
