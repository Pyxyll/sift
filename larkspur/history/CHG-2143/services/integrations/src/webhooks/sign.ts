import { createHmac } from 'node:crypto';
import { DAY } from '../../../../shared/src/time';

export interface SigningSecret {
  current: string;
  previous: string | null;
  rotatedAt: Date | null;
}

/** After a rotation, events are signed with both secrets for a day. */
export const ROTATION_OVERLAP = DAY;

export function signatureHeader(body: string, secret: SigningSecret, now: Date): string {
  const signatures = [hmac(secret.current, body)];
  if (secret.previous && withinOverlap(secret, now)) {
    signatures.push(hmac(secret.previous, body));
  }
  return signatures.map((s) => `v1=${s}`).join(',');
}

function withinOverlap(secret: SigningSecret, now: Date): boolean {
  return secret.rotatedAt !== null && now.getTime() - secret.rotatedAt.getTime() < ROTATION_OVERLAP;
}

function hmac(key: string, body: string): string {
  return createHmac('sha256', key).update(body).digest('hex');
}
