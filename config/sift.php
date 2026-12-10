<?php

/*
| Sift: an AI triage layer for an engineering team's ticket queue.
|
| The organisation, team and data in this demo are fictional. Larkspur is a
| made-up company that sells booking and payments software to small fitness
| studios. Everything here is configuration so the pipeline itself stays
| generic: swap these lists and it triages someone else's queue.
*/

return [

    'org' => [
        'name' => 'Larkspur',
        'ticket_prefix' => 'LRK',
        'about' => 'Booking and payments software for independent fitness studios.',
    ],

    // Parts of the product a ticket can belong to. The descriptions go into
    // the classifier's prompt, so they say what belongs where.
    'components' => [
        'auth' => ['name' => 'Sign-in & accounts', 'description' => 'Logging in, passwords, two-factor codes, SSO, account lockouts, staff roles and permissions.'],
        'bookings' => ['name' => 'Bookings', 'description' => 'Class schedules, booking and cancelling, waitlists, capacity, recurring classes, double bookings.'],
        'payments' => ['name' => 'Payments', 'description' => 'Card payments, memberships and passes, refunds, failed charges, studio payouts, invoices, VAT.'],
        'notifications' => ['name' => 'Email & SMS', 'description' => 'Booking confirmations, reminders, marketing emails, SMS delivery, unsubscribes, email templates.'],
        'studio_dashboard' => ['name' => 'Studio dashboard', 'description' => 'The web app studio owners and staff use: timetable editor, member lists, check-in screen, settings.'],
        'member_app' => ['name' => 'Member app', 'description' => 'The mobile web app members use to book, pay and manage their account. Layout and device-specific problems.'],
        'integrations' => ['name' => 'Integrations & API', 'description' => 'Public API, webhooks, calendar sync, website booking widget, Zapier, accounting exports to other tools.'],
        'reporting' => ['name' => 'Reports & exports', 'description' => 'Attendance and revenue reports, CSV exports, copies of the data held about a member, data accuracy in reports.'],
        'infrastructure' => ['name' => 'Infrastructure', 'description' => 'Whole-site outages, slowness everywhere, hosting, background jobs, anything not tied to one feature.'],
    ],

    'categories' => [
        'bug' => 'Something that used to work, or should work, is broken for some users.',
        'incident' => 'Something is down or badly degraded for many users or studios right now.',
        'feature_request' => 'A request for new behaviour or a change to how something works.',
        'question' => 'A how-to question, or confusion about how something works.',
        'access' => 'Account access, permissions or role changes for a specific person.',
        'security' => 'A possible vulnerability, suspicious activity, or exposed personal data.',
        'data_request' => 'A privacy request: export, correct or delete someone\'s data.',
        'spam' => 'Spam, abuse, or nothing to act on.',
    ],

    // Points measure workload; SLA hours set the due time an action applies.
    'priorities' => [
        'P1' => ['label' => 'Urgent', 'points' => 5, 'sla_hours' => 4, 'description' => 'Down or broken for many studios or members at once with no workaround, or someone may be getting into an account or data right now.'],
        'P2' => ['label' => 'High', 'points' => 3, 'sla_hours' => 24, 'description' => 'A major feature is broken for one studio or some members with no good workaround, a member has been charged wrongly, or a credential is exposed but not known to be misused.'],
        'P3' => ['label' => 'Normal', 'points' => 2, 'sla_hours' => 120, 'description' => 'A bug with a reasonable workaround, or one that affects a few people a little.'],
        'P4' => ['label' => 'Low', 'points' => 1, 'sla_hours' => 336, 'description' => 'Cosmetic issues, questions, routine requests a studio owner could do themselves, feature requests, spam.'],
    ],

    'models' => [
        'classify' => env('SIFT_MODEL_CLASSIFY', 'claude-haiku-5-5'),
        'investigate' => env('SIFT_MODEL_INVESTIGATE', 'claude-sonnet-5-5'),
        'review' => env('SIFT_MODEL_REVIEW', 'claude-opus-5-5'),
    ],

    // US dollars per million tokens, from Anthropic's published prices
    // (checked 2026-12-08). Cache writes are the 5-minute rate (1.25x input).
    'pricing' => [
        'claude-haiku-5-5' => ['input' => 0.10, 'output' => 0.50, 'cache_read' => 0.01, 'cache_write' => 0.125],
        'claude-sonnet-5-5' => ['input' => 2.00, 'output' => 10.00, 'cache_read' => 0.10, 'cache_write' => 2.50],
        'claude-sonnet-5' => ['input' => 2.00, 'output' => 10.00, 'cache_read' => 0.20, 'cache_write' => 2.50],
        'claude-opus-5-5' => ['input' => 4.00, 'output' => 20.00, 'cache_read' => 0.20, 'cache_write' => 5.00],
        'claude-opus-4-8' => ['input' => 5.00, 'output' => 25.00, 'cache_read' => 0.50, 'cache_write' => 6.25],
    ],

    // In production only the worker holds the API key. The web container sets this so
    // its status line can say Claude is on without having the key itself.
    'ai_on_worker' => (bool) env('SIFT_AI_ON_WORKER', false),

    'budget' => [
        'daily_usd' => (float) env('SIFT_DAILY_BUDGET_USD', 2.00),
        'ticket_usd' => (float) env('SIFT_TICKET_BUDGET_USD', 0.25),
    ],

    // Hard limits on the investigation loop. The loop stops at whichever
    // comes first and records why.
    'investigation' => [
        // Following a trail into the code (error, file, blame, diff) takes more steps than reading records.
        'max_turns' => 8,
        'max_input_tokens' => 120000,
        'max_seconds' => 180,
        'request_timeout_seconds' => 60,
    ],

    // When a ticket goes beyond the first tier.
    'escalation' => [
        'investigate_priorities' => ['P1', 'P2'],
        'investigate_categories' => ['incident', 'security'],
        'investigate_below_confidence' => 0.6,
        'review_below_confidence' => 0.6,
        'review_priorities' => ['P1'],
        'review_categories' => ['security'],
    ],

    // Duplicates are only linked automatically when both the model and the
    // text similarity agree. Otherwise they're shown as a suggestion.
    // Larkspur's docs. Sonnet can always search and read them. Passing the closest pages to the
    // sorting step is off: it made Haiku worse on every test set (evals/ITERATIONS.md, run 3).
    'docs' => [
        'classify_with_docs' => (bool) env('SIFT_CLASSIFY_WITH_DOCS', false),
        'related' => 3,
        'min_rank' => (float) env('SIFT_DOCS_MIN_RANK', 0.3),
    ],

    'duplicates' => [
        'candidates' => 5,
        'min_similarity' => 0.12,
        'auto_link_confidence' => 0.85,
        'auto_link_similarity' => 0.25,
    ],

    'demo' => [
        'enabled' => (bool) env('SIFT_DEMO_MODE', true),
        'intake_per_ip_per_hour' => 6,
    ],

    // Phone calls: support calls generated with ElevenLabs, transcribed with
    // speakers separated, and turned into tickets by code. The scripts live in
    // database/seeders/calls/scripts.php; generating them needs an ElevenLabs
    // key, importing them doesn't.
    'calls' => [
        'dialogue_model' => env('SIFT_CALLS_DIALOGUE_MODEL', 'eleven_v4'),
        'transcribe_model' => env('SIFT_CALLS_TRANSCRIBE_MODEL', 'scribe_v2'),
        'output_format' => 'mp3_44100_64',
        // Triage imported calls straight away. Off in tests.
        'triage_on_import' => (bool) env('SIFT_CALLS_TRIAGE', true),
        // "Start call" on the calls page: how many a visitor may put through an hour.
        'starts_per_ip_per_hour' => 6,
    ],
];
