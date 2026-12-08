export interface WaitlistEntry {
  classId: string;
  memberId: string;
  joinedAt: Date;
}

declare const db: {
  one<T>(sql: string, params: unknown[]): Promise<T | null>;
  exec(sql: string, params: unknown[]): Promise<void>;
};

export const waitlist = {
  first: (classId: string) =>
    db.one<WaitlistEntry>('select * from waitlist where class_id = $1 order by joined_at limit 1', [classId]),
  remove: (classId: string, memberId: string) =>
    db.exec('delete from waitlist where class_id = $1 and member_id = $2', [classId, memberId]),
};
