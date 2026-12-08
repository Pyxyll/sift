import { log } from '../../../../shared/src/log';
import { MINUTE } from '../../../../shared/src/time';

export const SYNC_INTERVAL = 15 * MINUTE;
const MAX_BACKOFF = 60 * MINUTE;

declare const google: { events: { upsert(calendarId: string, event: object): Promise<void> } };

export interface SyncState {
  studioId: string;
  backoff: number;
  nextRunAt: Date;
}

/** Writes timetable changes to instructors' calendars. Google limits writes per project, not per studio. */
export async function syncStudio(state: SyncState, changes: { calendarId: string; event: object }[], now: Date): Promise<SyncState> {
  try {
    for (const change of changes) {
      await google.events.upsert(change.calendarId, change.event);
    }
    return { ...state, backoff: 0, nextRunAt: new Date(now.getTime() + SYNC_INTERVAL) };
  } catch (err) {
    if (isRateLimited(err)) {
      const backoff = Math.min(Math.max(state.backoff * 2, SYNC_INTERVAL), MAX_BACKOFF);
      log.warn('calendar.rate_limited', { studioId: state.studioId, backoffMinutes: backoff / MINUTE });
      return { ...state, backoff, nextRunAt: new Date(now.getTime() + backoff) };
    }
    throw err;
  }
}

function isRateLimited(err: unknown): boolean {
  return typeof err === 'object' && err !== null && (err as { status?: number }).status === 403 && String((err as Error).message).includes('rateLimitExceeded');
}
