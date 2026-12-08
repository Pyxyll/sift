---
title: Notifications service
summary: How email and text messages are sent, the SMS routes and sender IDs for each country, and what to check when messages stop arriving.
component: notifications
updated: 30
---
Notifications sends everything: booking confirmations, reminders, waitlist offers, receipts, password resets, two-factor codes and studio marketing email. Other services ask it to send a message; it doesn't decide when messages are needed.

## Email

Email goes through PostLark. Delivery is usually under a minute. Unsubscribes take effect within 10 minutes.

## SMS

SMS goes through Twilio, using a **sender ID** for each country: the name members see as the sender.

| Country | Prefix | Primary sender ID | Backup sender ID |
|---|---|---|---|
| UK | +44 | LARKSPUR | LRKSPUR2 |
| Ireland | +353 | LARKSPUR | LRKSPUR2 (not yet registered) |

A sender ID has to be registered with the carriers in each country before use. In Ireland that takes 3 to 5 business days. Some Irish carriers silently drop messages from unregistered sender IDs: Twilio reports error 30007 ("message filtered") and the member gets nothing. **Never move a country to a sender ID that isn't registered there.**

All SMS to a country share its route: class reminders, waitlist texts and anything else sent by text. A problem with one country's route affects every kind of text to that country.

## Reminders

Reminders are queued 2 hours before each class, on their own queue since the reminder backlog in October. Delays of a few minutes on Monday mornings are normal.

## When messages stop arriving

1. Is it email, SMS or both? One channel points at its provider or route.
2. For SMS, is it one country? Check that country's delivery rate and sender ID, then recent routing changes.
3. Check the provider status pages (see [Providers](providers)).
