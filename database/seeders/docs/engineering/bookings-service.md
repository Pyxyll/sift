---
title: Bookings service
summary: Timetables, booking and cancelling, capacity, recurring classes and the two waitlist promoters.
component: bookings
updated: 9
---
## Capacity

Capacity is enforced by a database constraint on each class, not by the booking form. Two people can't take the last spot at the same moment. If a class shows more bookings than its capacity, something wrote past the constraint: look at the waitlist promoter and at staff adding members by hand, which is allowed to overbook.

## Cancelling

Each studio sets a late-cancellation window (12 hours by default). Cancelling before the window is free. Cancelling inside it, or not turning up, can charge the studio's late fee. Fees are charged by a job at the start of the class, so a fee appears a few hours after a late cancellation, not straight away.

## Waitlists

There are two promoters, chosen per studio by the `waitlist_auto_promote_v2` flag.

- **v1 (default).** When a spot opens, the first person on the waitlist is booked straight in and gets a confirmation email.
- **v2.** When a spot opens, the first person gets an offer email and has 2 hours to accept. Accepting should create the booking. If they don't accept, the offer moves to the next person.

The offer email is sent by Notifications, but whether to send it, and what happens on accept, is Bookings' job.

## Recurring classes

A recurring class is a series. Editing one class asks whether to change just that one or the rest of the series. Series created before 2025 use an older format that can show a class twice after an edit; re-saving the series fixes it.
