export type Currency = 'GBP' | 'EUR';

/** Amounts are always in minor units: pence or cent. */
export interface Money {
  amount: number;
  currency: Currency;
}

export function money(amount: number, currency: Currency): Money {
  if (!Number.isInteger(amount)) throw new Error(`Money must be in minor units, got ${amount}`);
  return { amount, currency };
}

export function add(a: Money, b: Money): Money {
  if (a.currency !== b.currency) throw new Error(`Cannot add ${a.currency} to ${b.currency}`);
  return { amount: a.amount + b.amount, currency: a.currency };
}

export function sum(items: Money[], currency: Currency): Money {
  return items.reduce((total, m) => add(total, m), money(0, currency));
}
