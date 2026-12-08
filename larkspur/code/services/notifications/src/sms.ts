import { log } from '../../../shared/src/log';
import { routeFor } from '../config/sms-routes';

declare const twilio: {
  messages: { create(m: { to: string; body: string; from: string; messagingServiceSid: string }): Promise<{ sid: string }> };
};

export async function sendSms(to: string, body: string): Promise<void> {
  const route = routeFor(to);
  if (!route) {
    log.warn('sms.no_route', { to: to.slice(0, 4) });
    return;
  }
  const message = await twilio.messages.create({ to, body, from: route.senderId, messagingServiceSid: route.twilioMessagingService });
  log.info('sms.queued', { sid: message.sid, country: route.country, sender: route.senderId });
}

/** Twilio calls back with the final status of every message. */
export function handleDeliveryReceipt(receipt: { sid: string; status: string; errorCode?: number; to: string }): void {
  if (receipt.status === 'undelivered' || receipt.status === 'failed') {
    const route = routeFor(receipt.to);
    log.error('sms.delivery_failed', { sid: receipt.sid, errorCode: receipt.errorCode, country: route?.country, sender: route?.senderId });
  }
}
