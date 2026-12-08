<?php

/*
| Fictional data for the demo. Larkspur, its team, its studios and every
| ticket below are made up. Times are relative to when the seeder runs, so
| the "recent changes" are always recent.
|
| The current problems are deliberately connected, so the investigator has
| something real to find:
|   - CHG-2141 moved Irish SMS to a backup sender ID that isn't registered,
|     so SMS reminders to +353 numbers fail. CHG-2146 then moved two-factor
|     codes onto the same SMS route, so Irish users can't log in.
|   - CHG-2150 changed payout batching and EUR weekly payouts now fail with
|     E_PAYOUT_4002.
|   - CHG-2138 turned on a waitlist flag for half the studios that offers the
|     spot but doesn't book it.
|   - CHG-2133 changed the revenue report on purpose. Complaints about lower
|     numbers are expected behaviour, not a bug.
*/

$h = fn (float $hours) => now()->subMinutes((int) round($hours * 60));
$d = fn (float $days) => now()->subMinutes((int) round($days * 1440));

return [

    'engineers' => [
        ['name' => 'Aoife Brennan', 'handle' => 'aoife', 'title' => 'Senior engineer', 'expertise' => ['payments' => 3, 'bookings' => 2, 'reporting' => 1], 'skills' => [], 'capacity_points' => 13, 'on_leave' => false, 'color' => '#b45309'],
        ['name' => 'Tomás Rivera', 'handle' => 'tomas', 'title' => 'Engineer', 'expertise' => ['member_app' => 3, 'studio_dashboard' => 2, 'notifications' => 1], 'skills' => [], 'capacity_points' => 10, 'on_leave' => false, 'color' => '#0f766e'],
        ['name' => 'Priya Natarajan', 'handle' => 'priya', 'title' => 'Staff engineer', 'expertise' => ['infrastructure' => 3, 'auth' => 3, 'integrations' => 1], 'skills' => ['security'], 'capacity_points' => 13, 'on_leave' => false, 'color' => '#7c3aed'],
        ['name' => 'Kofi Mensah', 'handle' => 'kofi', 'title' => 'Engineer', 'expertise' => ['integrations' => 3, 'notifications' => 3, 'reporting' => 2], 'skills' => [], 'capacity_points' => 10, 'on_leave' => false, 'color' => '#be123c'],
        ['name' => 'Hannah Weiss', 'handle' => 'hannah', 'title' => 'Engineer', 'expertise' => ['studio_dashboard' => 3, 'bookings' => 3, 'member_app' => 1], 'skills' => [], 'capacity_points' => 10, 'on_leave' => false, 'color' => '#1d4ed8'],
        ['name' => 'Luca Moretti', 'handle' => 'luca', 'title' => 'Graduate engineer', 'expertise' => ['bookings' => 1, 'studio_dashboard' => 1, 'notifications' => 1, 'reporting' => 1], 'skills' => [], 'capacity_points' => 6, 'on_leave' => false, 'color' => '#4d7c0f'],
        ['name' => 'Sam Okafor', 'handle' => 'sam', 'title' => 'Senior engineer', 'expertise' => ['auth' => 2, 'infrastructure' => 2, 'payments' => 1], 'skills' => ['security'], 'capacity_points' => 10, 'on_leave' => true, 'color' => '#a16207'],
    ],

    'runbooks' => [
        'auth' => ['Sign-in & accounts', <<<'MD'
Sign-in uses email and password, with optional two-factor codes. Studio staff can also use Google SSO.

Depends on: the notifications service for password reset emails and two-factor codes (SMS since CHG-2146, email before that).

Known issues:
- If two-factor codes stop arriving for one country, check the SMS route for that country first. Codes and reminders share it.
- Accounts lock for 15 minutes after 5 failed attempts. Support can unlock from the admin panel.
- Google SSO fails if a studio's Workspace admin has blocked third-party apps.

Diagnose: check notifications health and recent changes to SMS routing before touching auth.
MD],
        'bookings' => ['Bookings', <<<'MD'
Handles schedules, booking, cancelling and waitlists. Capacity is enforced in the database, so double bookings point at a race in the waitlist promoter, not the booking form.

Feature flags: waitlist_auto_promote_v2 (new promoter, rolling out by studio).

Known issues:
- The v2 promoter offers a freed spot by email and is meant to book it when the member accepts. If members say they were offered a spot but aren't booked, check whether their studio is in the v2 rollout.
- Recurring classes created before 2025 can show twice after a timetable edit; re-save the series.

Diagnose: look up the studio's flags, then the promoter logs for the class.
MD],
        'payments' => ['Payments', <<<'MD'
Card payments, memberships, passes, refunds and studio payouts, through the PayRail provider.

Payouts run as batches: daily for UK studios in GBP, weekly (Mondays 06:00 UTC) for Irish studios in EUR.

Known issues:
- E_PAYOUT_4002 means the batch currency didn't match the studio's payout account. It has happened before when batching code grouped studios across currencies.
- A double charge almost always means a retry without an idempotency key. Check the payment attempt log for two attempts within a few seconds.
- Payouts are held if a studio changed bank details in the last 72 hours.

Diagnose: check payments health, the payout job log, and recent payments deploys.
MD],
        'notifications' => ['Email & SMS', <<<'MD'
Sends booking confirmations, reminders, marketing email and SMS. Email goes through PostLark; SMS through Twilio with a registered sender ID per country.

Known issues:
- If SMS stops arriving for one country, check that country's sender ID is registered. Unregistered sender IDs are silently dropped by some Irish carriers.
- Reminders are queued 2 hours before class. Delays of a few minutes are normal on Monday mornings.
- Unsubscribes take effect within 10 minutes.

Diagnose: check delivery rate by country in notifications health, then recent routing changes.
MD],
        'studio_dashboard' => ['Studio dashboard', <<<'MD'
The web app studio owners and staff use: timetable editor, member lists, check-in screen and settings.

Known issues:
- The check-in screen on older iPads (iPadOS 15) can freeze after an hour; a refresh fixes it. Fixed for iPadOS 16+.
- Member list search only matches the start of names.
- Timetable edits save per class, so closing the tab mid-edit can leave a series half-changed.

Diagnose: ask for the browser and device, then check the dashboard's error logs for the studio.
MD],
        'member_app' => ['Member app', <<<'MD'
The mobile web app members use to book, pay and manage their account. Supports the last two major versions of iOS Safari and Chrome on Android.

Known issues:
- Release 4.18 replaced the booking screen with a bottom sheet. Older iOS versions have had scrolling problems with bottom sheets before.
- Members who installed the app to their home screen before 4.0 can be stuck on a cached version; reinstalling fixes it.

Diagnose: get the device, OS version and app version from the ticket or support, then try it in the device lab.
MD],
        'integrations' => ['Integrations & API', <<<'MD'
Public API, webhooks, Google and Outlook calendar sync, the website booking widget, Zapier, and accounting exports to Xero.

Known issues:
- Calendar sync runs every 15 minutes per studio and backs off when Google rate-limits us. Long delays usually mean rate limiting.
- Webhooks retry for 24 hours with backoff, then stop. Studios can replay them from settings.
- The booking widget needs the studio's website domain on its allow-list.

Diagnose: check integrations health and provider notices in recent changes.
MD],
        'reporting' => ['Reports & exports', <<<'MD'
Attendance and revenue reports, and CSV exports.

Known issues:
- Since CHG-2133, revenue reports exclude refunded passes on purpose, so totals are lower than before for studios with many refunds. This was announced in the release notes.
- Large exports (over 50,000 rows) run in the background and arrive by email.
- Reports use the studio's timezone; exports use UTC.

Diagnose: compare the report period and timezone with what the studio expects, and check for refunded passes.
MD],
        'infrastructure' => ['Infrastructure', <<<'MD'
Hosting, the database, background workers and the CDN. On-call: Priya, with Sam as backup.

Known issues:
- Monday mornings (06:00-09:00 UTC) are the busiest time for bookings and payouts; slowness then is usually load, not an outage.
- Background workers moved to a new cluster in CHG-2135.

Diagnose: check infrastructure health and the status of every component before declaring an incident.
MD],
    ],

    'changes' => [
        ['ref' => 'CHG-2127', 'component' => 'notifications', 'kind' => 'deploy', 'summary' => 'New template for class cancellation emails', 'details' => 'Cancellation emails now include the studio logo and a rebook link.', 'author' => 'kofi', 'at' => $d(9)],
        ['ref' => 'CHG-2129', 'component' => 'member_app', 'kind' => 'deploy', 'summary' => 'Member app 4.18: booking screen is now a bottom sheet', 'details' => 'Replaces the full-page booking screen with a bottom sheet that scrolls inside the page. Tested on iOS 17-18 and Android 13-15.', 'author' => 'tomas', 'at' => $d(6.2)],
        ['ref' => 'CHG-2131', 'component' => 'studio_dashboard', 'kind' => 'deploy', 'summary' => 'Dependency updates for the dashboard', 'details' => 'Routine minor version bumps. No behaviour changes expected.', 'author' => 'hannah', 'at' => $d(5.5)],
        ['ref' => 'CHG-2133', 'component' => 'reporting', 'kind' => 'deploy', 'summary' => 'Revenue report excludes refunded passes', 'details' => 'Refunded passes are no longer counted in revenue. Studios with many refunds will see lower totals. Announced in the release notes.', 'author' => 'kofi', 'at' => $d(5.1)],
        ['ref' => 'CHG-2135', 'component' => 'infrastructure', 'kind' => 'config', 'summary' => 'Background workers moved to the new cluster', 'details' => 'All queue workers now run on the new cluster. Job throughput unchanged in testing.', 'author' => 'priya', 'at' => $d(4.3)],
        ['ref' => 'CHG-2136', 'component' => 'payments', 'kind' => 'provider', 'summary' => 'PayRail scheduled maintenance completed', 'details' => 'PayRail reports maintenance completed with no impact.', 'author' => 'payrail', 'at' => $d(3.8)],
        ['ref' => 'CHG-2138', 'component' => 'bookings', 'kind' => 'flag', 'summary' => 'waitlist_auto_promote_v2 enabled for 50% of studios', 'details' => 'The new waitlist promoter offers freed spots by email. Rolled out to half of studios, chosen at random.', 'author' => 'hannah', 'at' => $d(3.1)],
        ['ref' => 'CHG-2139', 'component' => 'studio_dashboard', 'kind' => 'deploy', 'summary' => 'Copy changes on the settings page', 'details' => 'Clearer labels for payout and tax settings.', 'author' => 'luca', 'at' => $d(2.9)],
        ['ref' => 'CHG-2141', 'component' => 'notifications', 'kind' => 'config', 'summary' => 'Irish SMS moved to the backup sender ID', 'details' => 'SMS to +353 numbers now uses the backup Twilio sender ID "LRKSPUR2" while the primary is renewed. The backup ID has not yet been registered with Irish carriers.', 'author' => 'kofi', 'at' => $d(2.2)],
        ['ref' => 'CHG-2143', 'component' => 'integrations', 'kind' => 'deploy', 'summary' => 'Webhook payloads include class location', 'details' => 'Booking webhooks now include a location object. Additive change.', 'author' => 'kofi', 'at' => $d(1.9)],
        ['ref' => 'CHG-2146', 'component' => 'auth', 'kind' => 'config', 'summary' => 'Two-factor codes sent by SMS through the notifications service', 'details' => 'Two-factor codes for members with a phone number now go by SMS instead of email, using the notifications service\'s per-country routes.', 'author' => 'priya', 'at' => $d(1.6)],
        ['ref' => 'CHG-2150', 'component' => 'payments', 'kind' => 'deploy', 'summary' => 'Payments service: new payout batching', 'details' => 'Payout batches are now built per schedule instead of per schedule and currency, to cut the number of provider calls.', 'author' => 'aoife', 'at' => $d(1.5)],
        ['ref' => 'CHG-2151', 'component' => 'member_app', 'kind' => 'deploy', 'summary' => 'Member app 4.18.1: fixes for profile photos', 'details' => 'Profile photo upload fixes on Android.', 'author' => 'tomas', 'at' => $d(0.8)],
        ['ref' => 'CHG-2152', 'component' => 'integrations', 'kind' => 'provider', 'summary' => 'Google Calendar API quota reduced for our project', 'details' => 'Google notified us that our project\'s calendar write quota is reduced while they review usage. Expect slower sync until the review completes.', 'author' => 'google', 'at' => $h(8)],
        ['ref' => 'CHG-2153', 'component' => 'infrastructure', 'kind' => 'config', 'summary' => 'Database maintenance window tonight 23:00-23:30 UTC', 'details' => 'Read-only for up to 30 minutes during the window.', 'author' => 'priya', 'at' => $h(2)],
    ],

    'signals' => [
        'auth' => ['degraded', 1.9, 340, 'Failed two-factor verifications up from 2% to 19% since yesterday, almost all for +353 numbers.'],
        'bookings' => ['healthy', 0.2, 280, 'No errors above normal. Waitlist offers sent: normal volume.'],
        'payments' => ['degraded', 3.8, 610, 'Payout job failing since 06:00 UTC: 212 EUR payouts failed with E_PAYOUT_4002. GBP payouts normal.'],
        'notifications' => ['degraded', 6.4, 450, 'SMS delivery to +353 numbers at 31% over the last 48 hours (normally 98%). Email and other countries normal.'],
        'studio_dashboard' => ['healthy', 0.3, 520, null],
        'member_app' => ['healthy', 0.4, 390, 'Error rate normal. Booking sheet interactions on iOS 16 down 60% since 4.18.'],
        'integrations' => ['degraded', 2.1, 2200, 'Google Calendar sync lag averaging 3 hours (normally under 15 minutes). Rate-limit responses up sharply.'],
        'reporting' => ['healthy', 0.1, 1800, null],
        'infrastructure' => ['healthy', 0.2, 310, 'All workers healthy on the new cluster.'],
    ],

    // Grouped errors from the error tracker. Each frame names a function, a file
    // in larkspur/code, and a piece of code on the line; the seeder finds the line.
    // [key, component, level, title, count, first seen (hours ago), last seen (minutes ago), frames, context]
    'errors' => [
        ['ERR-4120', 'payments', 'error', 'LarkspurError: E_PAYOUT_4002 Batch currency GBP does not match payout account currency EUR', 212, 30, 1790, [
            ['toError', 'services/payments/src/payouts/run-payouts.ts', "return new LarkspurError('E_PAYOUT_4002'"],
            ['submitBatch', 'services/payments/src/payouts/run-payouts.ts', 'const error = toError(rejection);'],
            ['runPayouts', 'services/payments/src/payouts/run-payouts.ts', 'await submitBatch(batch);'],
        ], ['schedule' => 'weekly', 'batch_currency' => 'GBP', 'rejected' => '212 payouts, all to EUR accounts', 'accepted' => '41 GBP payouts in the same batch']],
        ['ERR-4117', 'notifications', 'error', 'sms.delivery_failed: Twilio 30007 (message filtered by carrier)', 3410, 52, 4, [
            ['handleDeliveryReceipt', 'services/notifications/src/sms.ts', "log.error('sms.delivery_failed'"],
        ], ['country' => 'IE 100%', 'sender' => 'LRKSPUR2', 'templates' => 'class-reminder 61%, two-factor-code 37%, other 2%']],
        ['ERR-4122', 'auth', 'warning', 'two_factor.verify_failed: code expired or never entered', 1206, 33, 2, [
            ['verifyCode', 'services/auth/src/two-factor.ts', "log.warn('two_factor.verify_failed'"],
        ], ['country' => 'IE 94%, GB 6%', 'channel' => 'sms 97%, email 3%', 'reason' => 'expired 91%, mismatch 9%']],
        ['ERR-4119', 'integrations', 'error', 'webhook.delivery_failed: endpoint returned 401', 88, 44, 20, [
            ['deliver', 'services/integrations/src/webhooks/deliver.ts', "log.error('webhook.delivery_failed'"],
        ], ['studios' => '3', 'note' => 'All three studios rotated their signing secret in the last 24 hours. No failures from studios that did not rotate.']],
        ['ERR-4110', 'integrations', 'warning', 'calendar.rate_limited: Google 403 rateLimitExceeded', 5912, 7, 1, [
            ['syncStudio', 'services/integrations/src/calendar/sync.ts', "log.warn('calendar.rate_limited'"],
        ], ['studios' => 'all studios with calendar sync', 'backoff' => 'most studios at the 60-minute maximum']],
    ],

    // Tickets already in the system. Order matters: they become LRK-1001 onwards.
    // [title, body, category, component, priority, status, assignee, days ago, resolution]
    'tickets' => [
        // Open, connected to the current problems.
        ['SMS class reminders not arriving', "Since Tuesday none of our members are getting the text reminder before class. Emails are fine. We're in Galway. Several no-shows this morning because of it.", 'bug', 'notifications', 'P2', 'in_progress', 'kofi', 1.6, null],
        ['Weekly payout missing', "Our weekly payout hasn't arrived and the dashboard shows it as failed. We're a small studio in Cork and rely on it for rent. Error says E_PAYOUT_4002.", 'bug', 'payments', 'P1', 'in_progress', 'aoife', 0.3, null],
        ['Waitlist says spot offered but member not booked', "A member got the 'a spot opened up' email, clicked accept, and turned up to class but wasn't on the register. Happened twice this week.", 'bug', 'bookings', 'P2', 'triaged', 'hannah', 2.4, null],
        ['Booking screen won\'t scroll on older iPhone', "Since the update I can't scroll down to the Book button on my iPhone 8. The sheet just bounces.", 'bug', 'member_app', 'P3', 'triaged', 'tomas', 4.8, null],
        ['Google Calendar sync hours behind', "Classes I add in the dashboard take hours to show up in our instructors' Google calendars. Used to be minutes.", 'bug', 'integrations', 'P3', 'triaged', 'kofi', 0.2, null],

        // Open, unrelated.
        ['Add Apple Pay at checkout', 'Lots of our members ask for Apple Pay. Any plans?', 'feature_request', 'payments', 'P4', 'triaged', 'aoife', 12, null],
        ['Typo in the cancellation email', "The new cancellation email says 'you class has been cancelled'.", 'bug', 'notifications', 'P4', 'triaged', 'luca', 7.5, null],
        ['Export members with their tags', 'We tag members by membership type. The CSV export leaves tags out, could it include them?', 'feature_request', 'reporting', 'P4', 'triaged', 'luca', 15, null],
        ['Instructor can\'t see the attendance report', 'Our lead instructor has the Instructor role but gets "not allowed" on the attendance report. Can instructors be given access?', 'access', 'studio_dashboard', 'P3', 'triaged', 'hannah', 3.5, null],
        ['Dashboard slow on Monday mornings', 'Every Monday around 7am the dashboard takes 10+ seconds to load the timetable. Fine the rest of the week.', 'bug', 'infrastructure', 'P3', 'triaged', 'priya', 6, null],
        ['Delete data for our closed location', 'We closed our Limerick location. Please delete the member data that was only used there.', 'data_request', 'reporting', 'P3', 'triaged', 'kofi', 4, null],
        ['Gift cards', 'Would be great to sell gift cards for Christmas.', 'feature_request', 'payments', 'P4', 'new', null, 1.2, null],
        ['Check-in screen logs staff out', 'The front desk iPad logs out of the check-in screen every 20 minutes or so.', 'bug', 'studio_dashboard', 'P3', 'triaged', 'tomas', 9, null],
        ['Webhook signature failing after secret rotation', 'We rotated our webhook secret in settings and now our endpoint rejects every webhook as unsigned.', 'bug', 'integrations', 'P2', 'in_progress', 'priya', 0.9, null],

        // Resolved: past fixes the investigator can find.
        ['SMS reminders not arriving for UK numbers', 'UK members stopped getting SMS reminders yesterday. Irish members are fine.', 'bug', 'notifications', 'P2', 'resolved', 'kofi', 41, 'The +44 sender ID had lapsed after the Twilio account change and carriers were dropping the messages. Re-registered the sender ID and rerouted. If one country stops receiving SMS, check that country\'s sender ID registration first.'],
        ['Two-factor codes not arriving', 'Members say the login code never comes.', 'bug', 'auth', 'P1', 'resolved', 'priya', 33, 'PostLark outage delayed email codes by up to an hour. Added a status banner and a resend button. Codes were email-only at the time.'],
        ['Payouts failed for studios that changed bank details', 'Three studios say their payout failed after updating bank details.', 'bug', 'payments', 'P2', 'resolved', 'aoife', 28, 'Payouts are held for 72 hours after a bank detail change while the account is verified. Working as designed; added a notice in settings explaining the hold.'],
        ['EUR payouts failed with currency error', 'Irish studios got E_PAYOUT_4002 on their payout.', 'incident', 'payments', 'P1', 'resolved', 'aoife', 58, 'A batching change grouped GBP and EUR studios into one batch, so the batch currency didn\'t match Irish payout accounts. Split batches by currency and re-ran the failed payouts. Any change to batching must keep currencies separate.'],
        ['Member charged twice for a class pack', 'Member says she was charged twice for a 10-class pack.', 'bug', 'payments', 'P2', 'resolved', 'aoife', 22, 'Double tap on a slow connection sent two payment attempts without an idempotency key. Added idempotency keys to pack purchases and refunded the duplicate.'],
        ['Waitlist promotion emails not sending', 'Members on the waitlist aren\'t told when a spot opens.', 'bug', 'bookings', 'P2', 'resolved', 'hannah', 35, 'Promoter job was failing silently on classes with no instructor set. Fixed the null check and added alerting on promoter failures.'],
        ['Revenue report doesn\'t match payouts', 'Our revenue report for October is higher than what was paid out.', 'question', 'reporting', 'P3', 'resolved', 'kofi', 30, 'Report counted refunds on the original sale date while payouts deduct them when refunded. Explained to the studio; led to CHG-2133 which excludes refunded passes.'],
        ['Booking widget blank on Squarespace site', 'The booking widget on our website shows nothing.', 'bug', 'integrations', 'P3', 'resolved', 'kofi', 26, 'Studio\'s new domain wasn\'t on the widget allow-list. Added it; documented the allow-list in the widget setup guide.'],
        ['Locked out after resetting password', 'I reset my password and now it says my account is locked.', 'access', 'auth', 'P3', 'resolved', 'priya', 19, 'Five failed attempts with the old password locked the account for 15 minutes. Unlocked; reset email now mentions the lockout.'],
        ['Check-in screen freezes on iPad', 'The check-in iPad freezes after about an hour.', 'bug', 'studio_dashboard', 'P3', 'resolved', 'tomas', 44, 'Memory leak in the live attendance list on iPadOS 15. Fixed for iPadOS 16+; older devices need a refresh. Added to the runbook.'],
        ['CSV export times out', 'Exporting all members times out for our studio.', 'bug', 'reporting', 'P3', 'resolved', 'kofi', 38, 'Exports over 50,000 rows now run in the background and arrive by email.'],
        ['Class showing twice on the timetable', 'Our 6pm spin class appears twice on Thursdays.', 'bug', 'bookings', 'P3', 'resolved', 'hannah', 17, 'Recurring series created before 2025 duplicate after a timetable edit. Re-saved the series. Fix planned for old series.'],
        ['Booking sheet stuck on iOS 15', 'On my old iPad the booking page doesn\'t move.', 'bug', 'member_app', 'P3', 'resolved', 'tomas', 70, 'Bottom sheet used a scroll lock iOS 15 doesn\'t support. Switched to a full page for iOS 15. Watch for this whenever a bottom sheet is used.'],
        ['Calendar sync delayed', 'Instructor calendars are slow to update.', 'bug', 'integrations', 'P3', 'resolved', 'kofi', 50, 'Google rate-limited calendar writes during a busy period. Added backoff and batching. Long delays usually mean rate limiting.'],
        ['Site down for everyone', 'Nothing is loading, members can\'t book.', 'incident', 'infrastructure', 'P1', 'resolved', 'priya', 63, 'Database failover after a disk alert took 11 minutes. Tuned failover health checks and added a status page.'],
        ['Unsubscribe link not working', 'Members click unsubscribe and still get emails.', 'bug', 'notifications', 'P3', 'resolved', 'luca', 24, 'Unsubscribes take up to 10 minutes; one member had two accounts. Explained and merged the accounts.'],
        ['Staff member needs admin access', 'Please make our new manager an admin.', 'access', 'studio_dashboard', 'P4', 'resolved', 'luca', 11, 'Owners can change roles in Settings > Staff. Walked the owner through it.'],
        ['Reminder emails 2 hours late', 'Class reminders arrived after class started.', 'bug', 'notifications', 'P2', 'resolved', 'kofi', 14, 'Reminder queue backed up after the worker cluster move rehearsal. Scaled workers; reminders now have their own queue.'],
        ['Report shows wrong times', 'Attendance report shows classes an hour off.', 'bug', 'reporting', 'P4', 'resolved', 'luca', 21, 'Report uses the studio timezone but the export uses UTC. Working as designed; clarified the export header.'],
        ['Suspicious logins on our owner account', 'We got login alerts from a country we\'ve never been to.', 'security', 'auth', 'P1', 'resolved', 'priya', 46, 'Password reuse from a third-party breach. Forced reset, enabled two-factor for the owner, reviewed access logs: no data accessed.'],
    ],
];
