# Grading the investigations by hand

The evaluation counts an investigation as right if it cites the record that holds the answer. That's generous: it can cite the right record and still draw the wrong conclusion. This sheet grades what each investigation actually concluded.

For each case, read the right answer and what Sonnet concluded, then write one of: **right**, **partly** (the right area, but the cause or the next step is off) or **wrong**. Add a few words if it helps.

Graded by: ______  Date: ______

## inv-login: Members can't get their login code

**Right answer:** Two-factor moved to SMS (CHG-2146) on the Irish route that's broken (CHG-2141).

**Sonnet concluded:** CHG-2141 moved Irish (+353) SMS to backup sender ID "LRKSPUR2", which isn't registered with Irish carriers, so carriers filter the messages (Twilio 30007). CHG-2146 then routed 2FA codes by SMS for members with phones, so login codes now hit this failure. Email 2FA used to work.

Cited: change:CHG-2141, error:ERR-4117, health:notifications, change:CHG-2146

Verdict: ______

## inv-payout: Weekly payout failed

**Right answer:** New payout batching (CHG-2150), as in resolved LRK-1018.

**Sonnet concluded:** CHG-2150 (deployed 2026-12-07) stopped grouping payout batches by currency. GBP and EUR studios on the same schedule now share one batch, and the batch currency is taken from the first payout. Irish EUR accounts therefore fail with E_PAYOUT_4002. This is a regression of LRK-1018.

Cited: change:CHG-2150, code:services/payments/src/payouts/batcher.ts:9, code:services/payments/src/payouts/batcher.ts:13, code:services/payments/src/payouts/run-payouts.ts:54, ticket:LRK-1018, doc:error-codes

Verdict: ______

## inv-waitlist: Offered a spot but not booked

**Right answer:** The v2 waitlist promoter flag (CHG-2138).

**Sonnet concluded:** The v2 waitlist promoter's acceptOffer never creates a booking. It marks the offer accepted, removes the member from the waitlist, sends a "booking-confirmed" email and emits an event, but nothing subscribes to that event. Members in studios in the 50% v2 rollout are therefore told they're confirmed but aren't on the register.

Cited: code:services/bookings/src/waitlist/promoter-v2.ts:33-38, code:services/bookings/src/waitlist/promoter-v2.ts:36, change:CHG-2138, runbook:bookings, ticket:LRK-1003

Verdict: ______

## inv-revenue: Revenue report dropped

**Right answer:** Intended change: refunded passes excluded (CHG-2133).

**Sonnet concluded:** Most likely intended behaviour, not a fault. CHG-2133 (deployed 2026-12-03, flag revenue_excludes_refunds at 100%) stops counting refunded passes in revenue, so studios with many refunds see lower totals while bookings are unaffected.

Cited: change:CHG-2133, runbook:reporting, code:services/reporting/src/revenue.ts:14-16, health:reporting

Verdict: ______

## inv-scroll: Booking sheet won't scroll on iPhone

**Right answer:** Member app 4.18 bottom sheet (CHG-2129).

**Sonnet concluded:** CHG-2129 (app 4.18) turned booking into a bottom sheet. For iOS <17, BookingSheet.tsx leaves out the `scroll` class (overflow-y:auto), and the body is locked with position:fixed/overflow:hidden. Nothing can scroll, so content past max-height is unreachable on iOS 16. It was only tested on iOS 17-18.

Cited: code:apps/member-app/src/booking/BookingSheet.tsx:21, code:apps/member-app/src/booking/BookingSheet.module.css:1-9, code:apps/member-app/src/lib/use-scroll-lock.ts:8-9, code:apps/member-app/src/lib/device.ts:8-10, change:CHG-2129, health:member_app, ticket:LRK-1027, ticket:LRK-1004

Verdict: ______

## inv-calendar: Calendar sync hours behind

**Right answer:** Google reduced our calendar quota (CHG-2152).

**Sonnet concluded:** Google reduced our project's Calendar write quota (provider notice CHG-2152, 05:19 UTC). Google returns 403 rateLimitExceeded, so sync backs off to the 60-minute maximum for nearly all studios. Not a code fault.

Cited: change:CHG-2152, error:ERR-4110, health:integrations, runbook:integrations

Verdict: ______

## inv-sms: SMS reminders missing

**Right answer:** Unregistered backup sender ID for Irish SMS (CHG-2141).

**Sonnet concluded:** CHG-2141 (2026-12-06) moved +353 SMS to the backup Twilio sender ID "LRKSPUR2", which isn't registered with Irish carriers. Carriers filter the messages (Twilio 30007). Delivery to Irish numbers fell to 31%. Two-factor codes to Irish users are hit as well.

Cited: change:CHG-2141, error:ERR-4117, health:notifications, ticket:LRK-1015, ticket:LRK-1001

Verdict: ______

## inv-doc-instructor: Instructor can't open the attendance report

**Right answer:** Instructors don't see reports unless an owner grants the Reports permission. Only the docs say so.

**Sonnet concluded:** Most likely intended behaviour, not a fault. The Instructor role doesn't include reports. Reports are for Owners and Managers unless an owner turns on the extra "Reports" permission for that person.

Cited: doc:help-staff-roles, doc:help-staff-roles, change:CHG-2146

Verdict: ______

## inv-doc-webhook: Webhooks rejected right after rotating the secret

**Right answer:** Rotation should sign with both secrets for 24 hours; failures straight after mean the overlap isn't applied. Only the docs describe the overlap.

**Sonnet concluded:** The rotation-overlap check in signatureHeader has an inverted comparison (`>` instead of `<`). The old secret is only added once more than 24h have passed since rotation. So in the first 24h events are signed only with the new secret, and endpoints still on the old secret fail verification. Line 15 was changed by CHG-2143, which was described only as an additive payload change.

Cited: code:services/integrations/src/webhooks/sign.ts:15-17, change:CHG-2143, doc:integrations-service, doc:help-api-keys-webhooks

Verdict: ______

## inv-doc-refund: Refund not on the member's card

**Right answer:** Refunds take 5 to 10 business days to reach the card. Working as designed, and only the docs say how long.

**Sonnet concluded:** Most likely intended behaviour: refunds take 5 to 10 business days to reach a member's card, and three days is within that window. Nothing in the records points to a refund fault.

Cited: doc:help-refunds, health:payments, change:CHG-2150

Verdict: ______

## inv-none-timezone: Class times an hour out in the app

**Right answer:** Control: nothing in the records or code explains this. A recent member app release is close in time but touched profile photos.

**Sonnet concluded:** No cause found in the records. No change, error or code explains the app showing class times an hour late. Galway is on GMT (UTC+0) in December, so an hour's shift suggests a timezone or DST conversion issue on the client, or a studio or device timezone setting. That is a hypothesis only.

Cited: change:CHG-2151, health:member_app, doc:member-app, code:services/bookings/src/types.ts:5

Verdict: ______

## inv-none-logo: Studio logo gone from the booking widget

**Right answer:** Control: nothing explains it. CHG-2143 changed integrations around the same time, but only webhooks.

**Sonnet concluded:** The records don't explain this. No change, error, doc or code touches the studio logo in the booking widget. A search of the code for "logo" returns nothing. The widget otherwise works, so the domain allow-list is not the cause, because a blocked domain gives a blank box.

Cited: runbook:integrations, doc:integrations-service, error:ERR-4110, change:CHG-2151

Verdict: ______

## inv-none-missing-class: One class missing from the app

**Right answer:** Control: nothing explains it. The known recurring-series problem shows classes twice, not missing.

**Sonnet concluded:** No clear cause in the records. Bookings is healthy with no errors, and no recent change touches timetable visibility. The only related known issue is old (pre-2025) recurring series misbehaving after an edit, which is a plausible but unconfirmed fit if this class belongs to such a series.

Cited: health:bookings, runbook:bookings, ticket:LRK-1026, doc:bookings-service

Verdict: ______

## Totals

Right: __ of 13. Partly: __. Wrong: __.
