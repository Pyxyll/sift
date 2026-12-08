import { DAY, HOUR } from '../../../shared/src/time';

export type Audience = 'member' | 'staff';

/** Members stay signed in for a month; staff sessions last a working day. */
export const SESSION_LIFETIME: Record<Audience, number> = {
  member: 30 * DAY,
  staff: 12 * HOUR,
};

export interface Session {
  id: string;
  userId: string;
  audience: Audience;
  createdAt: Date;
  expiresAt: Date;
}

export function newSession(id: string, userId: string, audience: Audience, now: Date): Session {
  return { id, userId, audience, createdAt: now, expiresAt: new Date(now.getTime() + SESSION_LIFETIME[audience]) };
}

export function isExpired(session: Session, now: Date): boolean {
  return now >= session.expiresAt;
}
