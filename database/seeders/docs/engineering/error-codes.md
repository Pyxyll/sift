---
title: Error codes
summary: Every error code Larkspur shows studios and members, what it means and where to look.
component: 
updated: 15
---
## Payouts

| Code | Meaning | Look at |
|---|---|---|
| E_PAYOUT_4001 | The studio's bank rejected the payout account | The studio's bank details |
| E_PAYOUT_4002 | The payout batch currency didn't match the studio's payout account | How batches were built (payments service) |
| E_PAYOUT_4003 | Payout held after a bank detail change. Not a failure | Nothing; released after 72 hours |
| E_PAYOUT_4004 | PayRail timed out. Retried automatically | PayRail status |

## Payments

| Code | Meaning |
|---|---|
| E_PAY_2001 | Card declined by the member's bank |
| E_PAY_2004 | A duplicate payment was blocked by its idempotency key |

## Bookings

| Code | Meaning |
|---|---|
| E_BOOK_3001 | Class full |
| E_BOOK_3002 | Booking window closed |
| E_BOOK_3003 | Waitlist offer expired |

## Sign-in

| Code | Meaning |
|---|---|
| E_AUTH_1001 | Account locked after 5 failed attempts |
| E_AUTH_1002 | Two-factor code expired |
| E_AUTH_1003 | Google SSO blocked by the studio's Workspace admin |

## HTTP errors

- **500**: an error in our code. Check the service's error logs for the time of the report.
- **502 or 503**: a service couldn't be reached. Usually infrastructure, or a deploy in progress.

## Provider errors

- **Twilio 30007**: the carrier filtered the message, often because the sender ID isn't registered in that country.
- **Google 403 rateLimitExceeded**: calendar writes are being rate-limited.
