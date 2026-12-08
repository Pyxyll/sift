---
title: Providers
summary: The outside companies Larkspur depends on, what each one does, and their known limits.
component: 
updated: 25
---
| Provider | Used for | Status page | Known limits |
|---|---|---|---|
| PayRail | Card payments, refunds, payouts | status.payrail.example | Payout files cut off at 05:30 UTC |
| Twilio | SMS | Twilio status page | Sender IDs must be registered per country |
| PostLark | Email | status.postlark.example | Throttles bulk marketing sends |
| Google | Calendar sync, staff SSO | Google Workspace status | Calendar write quota is per project |
| Microsoft | Outlook calendar sync | Microsoft 365 status | |
| Xero | Accounting export | Xero status page | |

## Provider notices

Providers tell us about maintenance, quota changes and incidents by email. Whoever reads one logs it as a change of kind "provider", so it shows up next to our own deploys when someone is investigating.

## Outages

Before blaming a provider, check their status page and whether the problem is limited to what that provider does for us.
