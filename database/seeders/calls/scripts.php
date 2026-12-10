<?php

/*
 * Larkspur's support line: six calls, written by hand, each with the answer
 * triage should reach. `php artisan sift:calls:generate` voices them with
 * ElevenLabs Text to Dialogue and transcribes them with Scribe; the audio
 * goes to public/call-audio and what Scribe heard goes to ./generated.
 *
 * Every call opens with Larkspur's greeting, because code decides who's who
 * by who speaks first. Words in [square brackets] are ElevenLabs audio tags:
 * they shape the delivery and aren't counted in the word error rate.
 *
 * The callers, studios and phone numbers are made up. Three calls describe
 * the incidents planted in Larkspur's code (see evals/dataset.json,
 * investigations), so a phone call can end with Sonnet finding the faulty
 * line. The labels follow the priority definitions in config/sift.php and
 * match how evals/dataset.json labels the same kinds of ticket.
 *
 * Voices are ElevenLabs voice IDs, designed with Voice Design rather than
 * taken from the voice library, so no real person's voice is used: one
 * support rep for every call, one woman and one man for the callers.
 */

// Designed with ElevenLabs Voice Design for this demo (no real person's voice).
$rep = 'kKbNmSmYqGjuqFeA6K9D'; // Ciara, Larkspur support
$woman = 'A1XAi7drEMmu36pDJgR8';
$man = 'FCeDp7SGCsbSaS9XmRTL';
$voice = fn (string $id) => ['larkspur' => $rep, 'caller' => $id];

return [
    [
        'slug' => 'payout-before-payday',
        'title' => 'Payout failed before payday',
        'caller' => ['name' => 'Siobhán', 'about' => 'Runs a two-person yoga studio in Kilkenny'],
        'voices' => $voice($woman),
        'expect' => ['category' => 'bug', 'component' => 'payments', 'priority' => 'P1'],
        'why' => 'Same fault as inv-payout: the new payout batching (CHG-2150).',
        'lines' => [
            ['larkspur', 'Larkspur support, this is Ciara. How can I help?'],
            ['caller', "Hi Ciara. [sighs] It's Siobhán, I run a small yoga studio in Kilkenny. Our weekly payout has failed again."],
            ['larkspur', "Sorry to hear that. Is there an error showing on the dashboard?"],
            ['caller', "There is, it says E underscore PAYOUT 4002. It happened last week as well and we only got paid when someone retried it."],
            ['larkspur', 'Okay. And when do you need the money?'],
            ['caller', "That's the thing, there's only two of us and wages go out on Friday. A friend with a studio in Waterford said hers failed too."],
            ['larkspur', "Right, so it might not be just you. I'll log it as urgent and get the payments team on it."],
            ['caller', 'Thanks, Ciara. I really need it sorted before Friday.'],
        ],
    ],
    [
        'slug' => 'login-codes',
        'title' => 'Login codes not arriving',
        'caller' => ['name' => 'Declan', 'about' => 'Manages the front desk at a gym in Galway'],
        'voices' => $voice($man),
        'expect' => ['category' => 'bug', 'component' => 'auth', 'priority' => 'P1'],
        'why' => 'Same fault as inv-login: two-factor moved to SMS (CHG-2146) on the broken Irish route (CHG-2141).',
        'lines' => [
            ['larkspur', 'Larkspur support, this is Ciara. How can I help?'],
            ['caller', "Howya. This is Declan at the front desk in a gym in Galway. Since yesterday our members can't log in to book, the code never arrives on their phone."],
            ['larkspur', 'Is that everyone, or just some members?'],
            ['caller', "Everyone with an Irish number, as far as I can tell. One member, her number's 085 123 4567, tried four times this morning. The ones who get the code by email are grand."],
            ['larkspur', 'Okay, so text messages are failing but email is working.'],
            ['caller', "Exactly. [laughs] There was a queue out the door at six this morning, nobody could book in for the early class."],
            ['larkspur', "That's a lot of people locked out. I'll flag it as urgent now."],
        ],
    ],
    [
        'slug' => 'waitlist-not-booked',
        'title' => 'Waitlist spot not booked',
        'caller' => ['name' => 'Aoife', 'about' => 'Runs a spin studio in Cork'],
        'voices' => $voice($woman),
        'expect' => ['category' => 'bug', 'component' => 'bookings', 'priority' => 'P2'],
        'why' => 'Same fault as inv-waitlist: the v2 waitlist promoter (CHG-2138).',
        'lines' => [
            ['larkspur', 'Larkspur support, this is Ciara. How can I help?'],
            ['caller', "Hi, it's Aoife from a spin studio in Cork. Something's wrong with the waitlist. Members get the text saying a spot opened up, they tap accept, and then they arrive and they're not on the register."],
            ['larkspur', 'Oh no. How long has that been happening?'],
            ['caller', "Since the start of the week. We had three people turn up for the seven o'clock class with nowhere to sit. [sighs] I had to send one of them home."],
            ['larkspur', "I'm sorry. Are members being charged when this happens?"],
            ['caller', "No, they're not charged, they just never get booked in. For now I'm checking the waitlist by hand before every class."],
            ['larkspur', "Thanks, that helps. I'll pass it to the bookings team today."],
        ],
    ],
    [
        'slug' => 'remove-former-instructor',
        'title' => 'Remove an instructor who left',
        'caller' => ['name' => 'Mark', 'about' => 'Owns a studio in Limerick'],
        'voices' => $voice($man),
        'expect' => ['category' => 'access', 'component' => 'auth', 'priority' => 'P2'],
        'why' => 'Like the dataset case "Remove access for someone who left": a credential to close, not a bug.',
        'lines' => [
            ['larkspur', 'Larkspur support, this is Ciara. How can I help?'],
            ['caller', "Hi Ciara, Mark here, I own a studio in Limerick. One of our instructors left last week, and it didn't end well. She still has a login to our dashboard."],
            ['larkspur', 'Okay. Has she logged in since she left?'],
            ['caller', "I don't know, that's what worries me. She can see the member list and their phone numbers. I'd like her access gone today."],
            ['larkspur', 'Have you tried removing her under staff settings?'],
            ['caller', "I tried, but I can't find where to do it, and I'm not sure I have the right permissions myself."],
            ['larkspur', "No problem, I'll get that done for you and check if she's logged in recently."],
        ],
    ],
    [
        'slug' => 'recurring-class',
        'title' => 'How do I make a class repeat?',
        'caller' => ['name' => 'Róisín', 'about' => 'Opened a pilates studio in Sligo last month'],
        'voices' => $voice($woman),
        'expect' => ['category' => 'question', 'component' => 'bookings', 'priority' => 'P4'],
        'why' => 'Like the dataset case "How do I set up a recurring class?": a how-to question.',
        'lines' => [
            ['larkspur', 'Larkspur support, this is Ciara. How can I help?'],
            ['caller', "Hi, I'm Róisín, I opened a pilates studio in Sligo last month. [laughs] This is probably a silly question."],
            ['larkspur', 'Not at all, go ahead.'],
            ['caller', "I've been adding my Tuesday evening class one week at a time. Is there a way to make it repeat every week so I don't have to keep doing it?"],
            ['larkspur', "There is, you can set it as a recurring class. I'll send you the steps by email."],
            ['caller', "Brilliant, thanks a million. There's no rush on it at all."],
        ],
    ],
    [
        'slug' => 'xero-export',
        'title' => 'Can it export to Xero?',
        'caller' => ['name' => 'Tom', 'about' => 'Treasurer of a boxing club in Wexford'],
        'voices' => $voice($man),
        'expect' => ['category' => 'feature_request', 'component' => 'integrations', 'priority' => 'P4'],
        'why' => 'A request for a new accounting export; integrations covers exports to other tools.',
        'lines' => [
            ['larkspur', 'Larkspur support, this is Ciara. How can I help?'],
            ['caller', "Hello there, Tom here, I'm the treasurer of a boxing club in Wexford. Our accountant uses Xero, and every month I'm copying our membership payments across by hand."],
            ['larkspur', 'That sounds slow. Are you exporting a CSV at the moment?'],
            ['caller', "I am, and then I'm fixing the columns in a spreadsheet. Would Larkspur ever send them straight into Xero? I'd say plenty of clubs would use it."],
            ['larkspur', "It's not something we do yet, but I'll pass it on to the product team as a request."],
            ['caller', "Grand, that'd be great. No hurry, it's just a nice to have."],
        ],
    ],
];
