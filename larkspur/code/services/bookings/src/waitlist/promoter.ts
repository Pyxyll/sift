import { isEnabled } from '../../../../shared/src/flags';
import * as v1 from './promoter-v1';
import * as v2 from './promoter-v2';

/** Called whenever a spot opens on a class. */
export async function spotOpened(classId: string, studioId: string, now: Date): Promise<void> {
  if (isEnabled('waitlist_auto_promote_v2', studioId)) {
    await v2.offerSpot(classId, now);
  } else {
    await v1.promoteNext(classId, now);
  }
}
