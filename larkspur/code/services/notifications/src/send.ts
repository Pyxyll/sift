import { log } from '../../../shared/src/log';
import { sendEmail } from './email';
import { sendSms } from './sms';
import { render, type TemplateName } from './templates';

export interface Message {
  channel: 'email' | 'sms';
  to: string;
  template: TemplateName;
  data: Record<string, unknown>;
}

/** Every service sends through here. Notifications decides how, never whether. */
export async function send(message: Message): Promise<void> {
  const body = render(message.template, message.channel, message.data);
  if (message.channel === 'sms') {
    await sendSms(message.to, body);
  } else {
    await sendEmail(message.to, body);
  }
  log.info('notification.sent', { channel: message.channel, template: message.template });
}
