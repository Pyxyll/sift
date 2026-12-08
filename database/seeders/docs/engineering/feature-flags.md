---
title: Feature flags
summary: The flags currently rolling out, who they apply to, and how to check a studio.
component: 
updated: 3
---
New behaviour usually ships behind a flag and rolls out a share of studios at a time, chosen at random.

| Flag | Area | Rollout | Since |
|---|---|---|---|
| waitlist_auto_promote_v2 | Bookings | 50% of studios | CHG-2138 |
| revenue_excludes_refunds | Reporting | All studios | CHG-2133 |
| sms_two_factor | Auth | All members with a phone number | CHG-2146 |

## Checking a studio

Admin panel > Studios > the studio > Flags shows every flag and whether it's on for that studio. When a problem only affects some studios, compare their flags first.

## Turning a flag off

Any engineer can turn a flag off for one studio or everyone. Turning it off takes effect within a minute and needs no deploy. Say so in #eng-changes.
