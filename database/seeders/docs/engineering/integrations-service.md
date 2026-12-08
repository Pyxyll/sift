---
title: Integrations service
summary: The public API, webhooks and signing secrets, calendar sync, the booking widget and the Xero export.
component: integrations
updated: 18
---
## Public API

REST API for studios and their developers. Keys are per studio and created in Settings > API. Each key is limited to 120 requests a minute. Revoking a key takes effect immediately.

## Webhooks

Studios can send booking, payment and member events to their own endpoint. Each event is signed with HMAC-SHA256 in the `Larkspur-Signature` header, using the studio's signing secret.

When a studio rotates its secret, we sign every event with **both** the old and the new secret for 24 hours, so their endpoint keeps working while they update it. After 24 hours only the new secret is used. An endpoint that rejects every event straight after a rotation means the overlap isn't being applied.

Failed deliveries are retried with backoff for 24 hours, then dropped. Studios can replay events from Settings > Webhooks.

## Calendar sync

Google and Outlook calendars sync every 15 minutes per studio. If Google rate-limits us, sync backs off and catches up later. Google sets the quota for our whole project, so a quota cut slows every studio at once. Long delays almost always mean rate limiting, not a bug in the sync.

## Booking widget

Studios embed the widget on their own website. It only loads on domains on the studio's allow-list (Settings > Integrations > Website widget). A studio that moves to a new domain has to add it, or the widget shows a blank box.

## Xero

A nightly export sends the previous day's sales and refunds to the studio's Xero account.
