export interface StoredCode {
  hash: string;
  expiresAt: Date;
}

/** Two-factor codes, one per user. A new code replaces the last. */
export const codes = {
  async find(userId: string): Promise<StoredCode | null> {
    return db.one('select hash, expires_at as "expiresAt" from two_factor_codes where user_id = $1', [userId]);
  },
  async replace(userId: string, hash: string, expiresAt: Date): Promise<void> {
    await db.exec(
      'insert into two_factor_codes (user_id, hash, expires_at) values ($1, $2, $3) on conflict (user_id) do update set hash = $2, expires_at = $3',
      [userId, hash, expiresAt],
    );
  },
  async remove(userId: string): Promise<void> {
    await db.exec('delete from two_factor_codes where user_id = $1', [userId]);
  },
};

declare const db: {
  one<T>(sql: string, params: unknown[]): Promise<T | null>;
  exec(sql: string, params: unknown[]): Promise<void>;
};
