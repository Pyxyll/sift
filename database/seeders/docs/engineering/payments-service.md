---
title: Payments service
summary: Card payments, refunds, idempotency, payout batches and payout holds, through PayRail.
component: payments
updated: 12
---
All card payments go through PayRail. We never see full card numbers.

## Payment attempts

Every charge is a payment attempt with an idempotency key. If the member's connection drops and the app retries, PayRail sees the same key and doesn't charge twice. A double charge almost always means an attempt went out without a key: check the attempt log for two attempts a few seconds apart.

## Refunds

Refunds are sent to PayRail straight away and show as "refunded" in the dashboard at once. The money takes 5 to 10 business days to reach the member's card, depending on their bank. We can't speed that up.

## Payouts

| Studio | Schedule | Arrives |
|---|---|---|
| UK, GBP | Daily at 06:00 UTC, for the previous day's takings. Studios can ask for weekly instead | Next business day |
| Ireland, EUR | Weekly, Mondays at 06:00 UTC | 1 to 2 business days |

Payouts are built as batches and sent to PayRail. A batch must contain a single currency, and it must match the payout account of every studio in it. Because some UK studios are paid weekly too, the weekly run has both GBP and EUR studios in it. If it doesn't, PayRail rejects the payout for those studios with E_PAYOUT_4002 (see [Error codes](error-codes)).

Payout statuses: scheduled, held, paid, failed.

## Holds

When a studio changes its bank details, its payouts are held for 72 hours while PayRail verifies the new account. The payout shows as "held", not failed, and is released automatically. This is by design.
