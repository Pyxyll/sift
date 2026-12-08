import * as v1 from './promoter-v1';

/** Called whenever a spot opens on a class. */
export async function spotOpened(classId: string, studioId: string, now: Date): Promise<void> {
  await v1.promoteNext(classId, now);
}
