---
title: Reporting service
summary: What the attendance and revenue reports count, timezones, and how exports run.
component: reporting
updated: 5
---
Reports read from the database replica, so they can be a few seconds behind the dashboard.

## Revenue report

Revenue is money taken for classes, passes and memberships, minus refunds. Since CHG-2133, refunded passes are left out of revenue entirely, so studios with a lot of refunds see lower totals than before. This was announced in the release notes. Before that change the report counted a refund on the date of the original sale, which made it disagree with payouts.

## Attendance report

Counts members marked as attended, whether they were checked in at the desk or ticked on the register in the app. Bookings that were never marked aren't counted.

## Timezones

Reports use the studio's timezone. CSV exports use UTC, and say so in the header. A report and an export can disagree by an hour or two around midnight for that reason.

## Exports

Exports of up to 50,000 rows download straight away. Larger ones run in the background and arrive by email.
