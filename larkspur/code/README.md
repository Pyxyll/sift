# Larkspur

Booking and payments for independent fitness studios.

| Path | What |
|---|---|
| `services/auth` | Sign-in, sessions, two-factor codes, lockouts, staff roles |
| `services/bookings` | Booking, cancelling, capacity, waitlists |
| `services/payments` | Charges, refunds, payouts through PayRail |
| `services/notifications` | Email (PostLark) and SMS (Twilio) |
| `services/integrations` | Public API, webhooks, calendar sync, booking widget |
| `services/reporting` | Revenue and attendance reports, exports |
| `apps/member-app` | The app members book and pay with |
| `apps/dashboard` | The studio dashboard |
| `shared` | Flags, money, errors, logging |
| `infra` | Worker and maintenance config |

Every change gets a CHG number in the change log and at the start of its commit message.
