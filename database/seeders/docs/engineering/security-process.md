---
title: Security process
summary: How Larkspur handles vulnerability reports, exposed keys, account takeovers and phishing.
component: 
updated: 20
---
## Vulnerability reports

Acknowledge within one business day. Reproduce it before anything else.

- **Confirmed and exploitable**: P1. Fix or mitigate within 72 hours.
- **Suspected, not yet reproduced**: P2 until someone has tried it.

## Exposed API keys

If a studio's API key is exposed, revoke it at once (Settings > API, or the admin panel) and help the studio create a new one. Check the API logs for use of the key since it was exposed. If there's no sign it was used, it stays P2.

## Account takeover

A login nobody recognises on an owner or manager account is P1: someone may be in the account now. Force a password reset, sign the account out everywhere, turn on two-factor, and check the access logs for what was viewed or changed.

## Phishing

Emails pretending to be Larkspur are P2. We can't stop them being sent, but we can warn studios, report the sending domain for takedown, and remind members we never ask for card details by email.
