import flags from '../flags.json';
import { createHash } from 'node:crypto';

type FlagName = keyof typeof flags;

/**
 * Percentage rollouts by studio. A studio's bucket is stable, so raising the
 * percentage only ever adds studios.
 */
export function isEnabled(flag: FlagName, studioId: string): boolean {
  const percent = flags[flag]?.percent ?? 0;
  if (percent >= 100) return true;
  if (percent <= 0) return false;
  return bucket(`${flag}:${studioId}`) < percent;
}

function bucket(key: string): number {
  const hash = createHash('sha1').update(key).digest();
  return hash.readUInt32BE(0) % 100;
}
