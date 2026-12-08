/**
 * SMS routes by country prefix. Every text to a country uses its route:
 * reminders, waitlist texts and two-factor codes alike.
 *
 * A sender ID must be registered with the carriers in a country before use.
 */
export interface SmsRoute {
  country: string;
  senderId: string;
  twilioMessagingService: string;
}

export const SMS_ROUTES: Record<string, SmsRoute> = {
  '+44': { country: 'GB', senderId: 'LARKSPUR', twilioMessagingService: 'MG-gb-primary' },
  // Primary IE sender ID is up for renewal; route through the backup until it's done.
  '+353': { country: 'IE', senderId: 'LRKSPUR2', twilioMessagingService: 'MG-ie-backup' },
};

export function routeFor(phone: string): SmsRoute | null {
  const prefix = Object.keys(SMS_ROUTES).find((p) => phone.startsWith(p));
  return prefix ? SMS_ROUTES[prefix] : null;
}
