import { log } from '../../../shared/src/log';

declare const postlark: { send(m: { to: string; subject: string; text: string }): Promise<{ id: string }> };

export async function sendEmail(to: string, rendered: string): Promise<void> {
  const [subject, ...rest] = rendered.split('\n');
  const result = await postlark.send({ to, subject: subject.replace(/^Subject: /, ''), text: rest.join('\n').trim() });
  log.info('email.queued', { id: result.id });
}
