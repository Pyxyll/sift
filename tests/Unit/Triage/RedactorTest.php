<?php

namespace Tests\Unit\Triage;

use App\Triage\Redaction\Redactor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RedactorTest extends TestCase
{
    private function redact(string $text, array $names = []): string
    {
        return (new Redactor)->redact($text, $names)->text;
    }

    #[DataProvider('personalData')]
    public function test_it_removes_personal_data(string $text, string $mustNotContain): void
    {
        $out = $this->redact($text);

        $this->assertStringNotContainsString($mustNotContain, $out, "Leaked: {$out}");
    }

    public static function personalData(): array
    {
        return [
            'email' => ['Contact me at jane.doe+studio@example.ie please', 'jane.doe'],
            'irish mobile' => ['Call me on 087 123 4567 after 5', '123 4567'],
            'international mobile' => ['My number is +353 87 765 4321', '765 4321'],
            'mobile read out on a call' => ["One member, her number's zero eight five one two three four five six seven, tried four times", 'four five six seven'],
            'mobile read out with a double' => ['Ring me on oh eight seven double two three four five six one', 'five six one'],
            'uk mobile' => ['ring +44 7700 900123', '900123'],
            'dublin landline' => ['Front desk: (01) 234 5678', '234 5678'],
            'card number' => ['charged twice on 4242 4242 4242 4242 yesterday', '4242 4242'],
            'card no spaces' => ['card 4111111111111111 was declined', '4111111111111111'],
            'iban' => ['payouts should go to IE29 AIBK 9311 5212 3456 78', 'AIBK'],
            'ip address' => ['logins from 203.0.113.42 look odd', '203.0.113.42'],
            'password' => ['my password is Hunter2!! and it fails', 'Hunter2'],
            'api key' => ['our key sk_live_51Hxyzabcdefghijklmnop stopped working', 'sk_live_51H'],
            'reset link' => ['the link https://app.larkspur.example/reset?token=abc123def456 expired', 'abc123def456'],
            'eircode' => ['studio is at D02 X285 Dublin', 'X285'],
            'uk postcode' => ['we moved to SW1A 1AA last month', 'SW1A 1AA'],
            'name after cue' => ['My name is Siobhan Kelly and I run the studio', 'Siobhan'],
            'member name' => ['member Tadhg O\'Brien was charged twice', 'Tadhg'],
            'sign off' => ["The waitlist is broken.\n\nThanks,\nMairead", 'Mairead'],
            'instructor name' => ['instructor Fiona Walsh cannot see her classes', 'Fiona'],
        ];
    }

    public function test_it_replaces_the_reporters_known_name_everywhere(): void
    {
        $out = $this->redact('Hi, Niamh here. Niamh Doyle from Core Studio. Please email Niamh.', ['Niamh Doyle']);

        $this->assertStringNotContainsString('Niamh', $out);
        $this->assertStringNotContainsString('Doyle', $out);
    }

    public function test_the_same_value_gets_the_same_placeholder(): void
    {
        $out = $this->redact('Email a@b.ie or A@B.ie, not c@d.ie');

        $this->assertSame('Email [EMAIL_1] or [EMAIL_1], not [EMAIL_2]', $out);
    }

    #[DataProvider('ordinaryText')]
    public function test_it_leaves_ordinary_ticket_text_alone(string $text): void
    {
        $this->assertSame($text, $this->redact($text));
    }

    public static function ordinaryText(): array
    {
        return [
            'dates and times' => ['Since 2026-12-03 at 18:30 the 07:00 spin class shows twice'],
            'money' => ['We were charged €1,249.50 instead of €124.95'],
            'versions' => ['After v2026.12.3 the app on iOS 18.2 is blank'],
            'order numbers' => ['Booking #482913 and payout PO-77812 both failed'],
            'error codes' => ['Error 502 then E_PAYOUT_4002 in the logs'],
            'numbers said out loud' => ['It says E_payout four oh oh two, and two or three of us saw it at six this morning'],
            'percentages' => ['About 30% of reminders arrive 2 hours late'],
            'class names' => ['The Reformer Pilates class at 6pm is full but the Waitlist is empty'],
            'short numbers' => ['Only 12 of 40 spots are bookable'],
        ];
    }

    public function test_it_counts_what_it_replaced(): void
    {
        $result = (new Redactor)->redact('a@b.ie, c@d.ie and 087 123 4567');

        $this->assertSame(['EMAIL' => 2, 'PHONE' => 1], $result->counts);
        $this->assertSame(3, $result->total());
    }

    public function test_known_gap_free_text_names_without_a_cue_are_not_caught(): void
    {
        // Documented limitation, kept as a test so a fix shows up as a change.
        $out = $this->redact('ask Siobhan at the front desk about it');

        $this->assertStringContainsString('Siobhan', $out);
    }
}
