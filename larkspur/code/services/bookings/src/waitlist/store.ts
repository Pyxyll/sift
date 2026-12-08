export interface WaitlistEntry {
  classId: string;
  memberId: string;
  joinedAt: Date;
}

export interface Offer {
  id: string;
  classId: string;
  memberId: string;
  expiresAt: Date;
  acceptedAt: Date | null;
}

declare const db: {
  one<T>(sql: string, params: unknown[]): Promise<T | null>;
  many<T>(sql: string, params: unknown[]): Promise<T[]>;
  exec(sql: string, params: unknown[]): Promise<void>;
};

export const waitlist = {
  first: (classId: string) =>
    db.one<WaitlistEntry>('select * from waitlist where class_id = $1 order by joined_at limit 1', [classId]),
  remove: (classId: string, memberId: string) =>
    db.exec('delete from waitlist where class_id = $1 and member_id = $2', [classId, memberId]),
};

export const offers = {
  create: (o: Omit<Offer, 'id' | 'acceptedAt'>) =>
    db.one<Offer>('insert into waitlist_offers (class_id, member_id, expires_at) values ($1, $2, $3) returning *', [o.classId, o.memberId, o.expiresAt]) as Promise<Offer>,
  find: (id: string) => db.one<Offer>('select * from waitlist_offers where id = $1', [id]),
  markAccepted: (id: string, at: Date) => db.exec('update waitlist_offers set accepted_at = $2 where id = $1', [id, at]),
  expire: (id: string) => db.exec('update waitlist_offers set expired = true where id = $1', [id]),
  expiredBefore: (now: Date) =>
    db.many<Offer>('select * from waitlist_offers where expires_at < $1 and accepted_at is null and not expired', [now]),
};
