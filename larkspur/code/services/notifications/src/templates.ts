import { readFileSync } from 'node:fs';
import { join } from 'node:path';

export type TemplateName = 'booking-confirmed' | 'class-cancelled' | 'waitlist-offer' | 'two-factor-code' | 'class-reminder';

export function render(name: TemplateName, channel: 'email' | 'sms', data: Record<string, unknown>): string {
  const file = join(__dirname, '..', 'templates', `${name}.${channel === 'sms' ? 'sms' : 'txt'}`);
  return readFileSync(file, 'utf8').replace(/{{\s*(\w+)\s*}}/g, (_, key) => String(data[key] ?? ''));
}
