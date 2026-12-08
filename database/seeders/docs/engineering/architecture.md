---
title: Architecture overview
summary: The services that make up Larkspur, what each one owns, and which outside providers they depend on.
component: 
updated: 21
---
Larkspur is one main application split into services that share a Postgres database, plus a member app and a public API on top.

## Services

| Service | Owns | Main dependencies |
|---|---|---|
| Auth | Accounts, sessions, two-factor codes, staff roles | Notifications (codes, password resets), Google (SSO) |
| Bookings | Timetables, bookings, cancellations, waitlists | Notifications (confirmations, reminders, waitlist offers), Payments (late fees) |
| Payments | Card payments, passes, memberships, refunds, payouts | PayRail |
| Notifications | Every email and text message we send | PostLark (email), Twilio (SMS) |
| Integrations | Public API, webhooks, calendar sync, booking widget, Xero export | Google and Microsoft calendar APIs |
| Reporting | Attendance and revenue reports, CSV exports | Read replica of the main database |

The studio dashboard and the member app are front ends. Neither holds data of its own: a problem that shows up in the app usually lives in one of the services above.

## Who calls whom

Most customer-facing problems cross a service boundary. The common paths:

- A member books a class: **Bookings** creates the booking, **Payments** takes the payment if the class isn't covered by a pass, **Notifications** sends the confirmation.
- A spot opens on a waitlist: **Bookings** runs the waitlist promoter, which asks **Notifications** to send the offer. The email is sent by Notifications but decided by Bookings.
- A member logs in with two-factor: **Auth** creates the code and asks **Notifications** to deliver it.
- A studio gets paid: **Payments** builds payout batches and sends them to PayRail.

## Data

One Postgres primary with a streaming replica. Reporting reads from the replica, so reports can lag the dashboard by a few seconds. Background jobs run on the worker cluster (see [Infrastructure](infrastructure)).
