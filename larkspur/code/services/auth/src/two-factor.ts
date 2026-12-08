import { randomInt, createHash } from 'node:crypto';
import { LarkspurError } from '../../../shared/src/errors';
import { isEnabled } from '../../../shared/src/flags';
import { log } from '../../../shared/src/log';
import { addMinutes } from '../../../shared/src/time';
import { send } from '../../notifications/src/send';
import { codes } from './store';

export const CODE_TTL_MINUTES = 10;

export interface User {
  id: string;
  studioId: string;
  email: string;
  phone: string | null;
}

export async function sendCode(user: User, now: Date): Promise<void> {
  const code = String(randomInt(0, 1_000_000)).padStart(6, '0');
  await codes.replace(user.id, hash(code), addMinutes(now, CODE_TTL_MINUTES));

  const channel = user.phone && isEnabled('sms_two_factor', user.studioId) ? 'sms' : 'email';
  await send({
    channel,
    to: channel === 'sms' ? user.phone! : user.email,
    template: 'two-factor-code',
    data: { code },
  });
  log.info('two_factor.sent', { userId: user.id, channel });
}

export async function verifyCode(user: User, code: string, now: Date): Promise<void> {
  const stored = await codes.find(user.id);
  if (!stored || stored.expiresAt < now || stored.hash !== hash(code)) {
    log.warn('two_factor.verify_failed', { userId: user.id, reason: !stored ? 'none' : stored.expiresAt < now ? 'expired' : 'mismatch' });
    throw new LarkspurError('E_AUTH_1002', 'Code expired or incorrect');
  }
  await codes.remove(user.id);
}

function hash(code: string): string {
  return createHash('sha256').update(code).digest('hex');
}
