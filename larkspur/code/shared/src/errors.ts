/** Error codes shown to studios and members. See the error codes page in the wiki. */
export type ErrorCode =
  | 'E_AUTH_1001'
  | 'E_AUTH_1002'
  | 'E_AUTH_1003'
  | 'E_PAY_2001'
  | 'E_PAY_2004'
  | 'E_BOOK_3001'
  | 'E_BOOK_3002'
  | 'E_BOOK_3003'
  | 'E_PAYOUT_4001'
  | 'E_PAYOUT_4002'
  | 'E_PAYOUT_4003'
  | 'E_PAYOUT_4004';

export class LarkspurError extends Error {
  constructor(
    public readonly code: ErrorCode,
    message: string,
    public readonly context: Record<string, unknown> = {},
  ) {
    super(`${code} ${message}`);
    this.name = 'LarkspurError';
  }
}
