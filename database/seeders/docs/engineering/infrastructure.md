---
title: Infrastructure
summary: Hosting, the database, the worker cluster, maintenance windows and normal load patterns.
component: infrastructure
updated: 4
---
## Hosting

Everything runs in one cloud region in Western Europe. The web tier scales on load. Postgres has a primary and a streaming replica; failover is automatic and took 11 minutes the one time it happened, after a disk alert.

## Workers

Background jobs (payouts, reminders, calendar sync, exports, the waitlist promoter) run on the worker cluster. Workers moved to a new cluster in CHG-2135. Reminders have their own queue.

## Load

Monday mornings between 06:00 and 09:00 UTC are the busiest time of the week: studios open their timetables, members book the week's classes, and the EUR payout batch runs. Some slowness then is normal and isn't an outage.

## Maintenance

Database maintenance runs in announced windows, usually at night. During a window the app is read-only: members can see their bookings but can't book or pay.

## Is it an outage?

Before declaring an incident, check the health of every component. If only one is unhealthy, start there. If everything is slow at once, start here.
