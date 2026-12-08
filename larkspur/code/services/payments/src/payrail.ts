import type { Currency } from '../../../shared/src/money';

export interface PayrailRejection {
  reference: string;
  reason: 'account_invalid' | 'currency_mismatch' | 'timeout';
  batchCurrency: Currency;
  accountCurrency: Currency;
}

export interface PayoutBatchResult {
  accepted: { reference: string; payrailId: string }[];
  rejected: PayrailRejection[];
}

export interface PaymentIntent {
  amount: number;
  currency: Currency;
  memberId: string;
  description: string;
  idempotencyKey: string;
}

/** Thin client for PayRail's REST API. */
export const payrail = {
  createPayoutBatch: (body: { currency: Currency; items: { reference: string; accountId: string; amount: number }[] }) =>
    request<PayoutBatchResult>('POST', '/v2/payout-batches', body),
  charge: (intent: PaymentIntent) =>
    request<{ id: string; status: 'succeeded' | 'declined' }>('POST', '/v2/charges', intent, intent.idempotencyKey),
  refund: (chargeId: string, amount: number) => request<{ id: string }>('POST', `/v2/charges/${chargeId}/refunds`, { amount }),
};

declare function request<T>(method: string, path: string, body: unknown, idempotencyKey?: string): Promise<T>;
