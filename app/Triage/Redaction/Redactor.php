<?php

namespace App\Triage\Redaction;

/**
 * Replaces personal data in ticket text before any of it goes to a model.
 *
 * This runs in plain code on our own server, on purpose: the point is that
 * personal data never leaves, so the check can't itself be an API call.
 * It's pattern-based, which means it's predictable and testable, and it
 * also means it has known gaps. The biggest one is names written in free
 * text with no cue ("ask Siobhan at the front desk"). The eval page lists
 * what slips through.
 */
final class Redactor
{
    private const EMAIL = '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i';

    // Long secrets: provider-style keys and long random-looking tokens.
    private const KEY = '/\b(?:sk|pk|rk|whsec|ghp|gho|xox[abp])_[A-Za-z0-9_]{12,}\b|\b(?=[A-Za-z0-9_\-]{32,}\b)(?=[A-Za-z0-9_\-]*\d)(?=[A-Za-z0-9_\-]*[A-Za-z])[A-Za-z0-9_\-]{32,}\b/';

    // "password is hunter2", "pw: hunter2", "passcode - 1234"
    private const PASSWORD = '/\b(pass(?:word|code|phrase)?|pw|pin)\b(\s*(?:is|was|=|:|-)\s*)(\S+)/i';

    private const URL_WITH_SECRET = '/https?:\/\/[^\s]+[?&](?:token|key|secret|password|code|session|sig|signature|auth)=[^\s]+/i';

    private const IBAN = '/\b[A-Z]{2}\d{2}(?:\s?[A-Z0-9]{4}){3,7}(?:\s?[A-Z0-9]{1,4})?\b/';

    private const IPV4 = '/\b(?:(?:25[0-5]|2[0-4]\d|1?\d?\d)\.){3}(?:25[0-5]|2[0-4]\d|1?\d?\d)\b/';

    // Card-like digit runs; confirmed with a Luhn check before replacing.
    private const CARD = '/\b(?:\d[ -]?){12,18}\d\b/';

    // Phone-like runs that start with + or 0 (international or national format).
    private const PHONE = '/(?<![\w\/.#-])(?:\+\d{1,3}[\s.-]?|\b0)(?:\(?\d{1,4}\)?[\s.-]?){2,5}\d{2,4}(?![\w\/-])/';

    // A phone number read out and transcribed as words: "zero eight five one two
    // three four five six seven", "oh eight seven double two...". Speech-to-text
    // writes numbers this way, so a call transcript needs it. Counted in digits
    // before replacing, like PHONE.
    private const SPOKEN_PHONE = '/\b(?:zero|oh|one|two|three|four|five|six|seven|eight|nine|double|triple)(?:[\s,.-]+(?:zero|oh|one|two|three|four|five|six|seven|eight|nine|double|triple)){6,}\b/i';

    // Irish Eircode and UK postcode.
    private const POSTCODE = '/\b(?:[AC-FHKNPRTV-Y]\d{2}|D6W)\s?[0-9AC-FHKNPRTV-Y]{4}\b|\b[A-Z]{1,2}\d[A-Z\d]?\s\d[A-Z]{2}\b/';

    // Names that follow a cue: "my name is", "member", "sign-off", etc.
    private const NAME_CUES = [
        '/\b(?i:my name is|this is|i am|i\'m|name:|called|named)\s+((?:[A-Z][a-z\'’-]+)(?:\s+(?:[A-Z][a-z\'’-]+|O[\'’][A-Z][a-z]+|Mc[A-Z][a-z]+)){0,2})/u',
        '/\b(?i:member|client|customer|instructor|coach|owner|manager|user|student|parent|staff member|colleague)\s+((?:[A-Z][a-z\'’-]+)(?:\s+(?:[A-Z][a-z\'’-]+|O[\'’][A-Z][a-z]+|Mc[A-Z][a-z]+)){0,2})/u',
        '/(?:^|\n)\s*(?:thanks|thank you|regards|kind regards|best|cheers|many thanks|sincerely|ta)[,!.]?\s*\n?\s*[-–—]?\s*((?:[A-Z][a-z\'’-]+)(?:\s+(?:[A-Z][a-z\'’-]+|O[\'’][A-Z][a-z]+|Mc[A-Z][a-z]+)){0,2})\s*$/imu',
    ];

    // Capitalised words that cues pick up but aren't names.
    private const NOT_NAMES = [
        'The', 'This', 'That', 'There', 'Here', 'Our', 'Your', 'My', 'Their', 'We', 'It', 'I', 'A', 'An',
        'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday', 'Today', 'Tomorrow',
        'Larkspur', 'Studio', 'Admin', 'Support', 'Team', 'Please', 'Help', 'Urgent', 'Not', 'Still', 'Also',
        'Since', 'When', 'After', 'Before', 'Yes', 'No', 'Hi', 'Hello', 'Thanks', 'Everyone', 'All', 'Some',
        'Pilates', 'Yoga', 'Spin', 'Barre', 'Boxing', 'HIIT', 'Zumba', 'Reformer', 'Stripe', 'Gmail', 'Outlook',
        'Google', 'Apple', 'Android', 'Chrome', 'Safari', 'Firefox', 'Zapier', 'Xero', 'Mailchimp', 'Twilio',
        'Payments', 'Bookings', 'Reports', 'Dashboard', 'App', 'Account', 'Accounts', 'Calendar', 'Waitlist',
        'Getting', 'Having', 'Trying', 'Seeing', 'Unable', 'Stuck', 'Locked', 'Logged', 'Sorry', 'Just', 'Going',
    ];

    /**
     * @param  list<string>  $knownNames  people we know by name, such as the reporter
     */
    public function redact(string $text, array $knownNames = []): RedactionResult
    {
        $map = [];
        $counts = [];

        $replace = function (string $type, string $value) use (&$map, &$counts): string {
            $key = $type.'|'.mb_strtolower(trim($value));
            if (! isset($map[$key])) {
                $counts[$type] = ($counts[$type] ?? 0) + 1;
                $map[$key] = '['.$type.'_'.$counts[$type].']';
            }

            return $map[$key];
        };

        // Order matters: specific, structured patterns first.
        $text = preg_replace_callback(self::URL_WITH_SECRET, fn ($m) => $replace('LINK', $m[0]), $text);
        $text = preg_replace_callback(self::EMAIL, fn ($m) => $replace('EMAIL', $m[0]), $text);
        $text = preg_replace_callback(self::KEY, fn ($m) => $replace('SECRET', $m[0]), $text);
        $text = preg_replace_callback(self::PASSWORD, fn ($m) => $m[1].$m[2].$replace('SECRET', $m[3]), $text);
        $text = preg_replace_callback(self::IBAN, fn ($m) => $this->looksLikeIban($m[0]) ? $replace('IBAN', $m[0]) : $m[0], $text);
        $text = preg_replace_callback(self::CARD, fn ($m) => $this->passesLuhn($m[0]) ? $replace('CARD', $m[0]) : $m[0], $text);
        $text = preg_replace_callback(self::IPV4, fn ($m) => $replace('IP', $m[0]), $text);
        $text = preg_replace_callback(self::PHONE, fn ($m) => $this->looksLikePhone($m[0]) ? $replace('PHONE', $m[0]) : $m[0], $text);
        $text = preg_replace_callback(self::SPOKEN_PHONE, fn ($m) => $this->spokenDigits($m[0]) >= 9 ? $replace('PHONE', $m[0]) : $m[0], $text);
        $text = preg_replace_callback(self::POSTCODE, fn ($m) => $replace('POSTCODE', $m[0]), $text);

        // Names we already know (the reporter), then names that follow a cue.
        // Every part of a known name maps to the same placeholder as the full name.
        foreach ($this->expandNames($knownNames) as $variant => $canonical) {
            $text = preg_replace_callback('/\b'.preg_quote($variant, '/').'\b/iu', fn () => $replace('NAME', $canonical), $text);
        }
        foreach (self::NAME_CUES as $pattern) {
            $text = preg_replace_callback($pattern, function ($m) use ($replace) {
                $name = $this->trimNonNames($m[1]);
                if ($name === '') {
                    return $m[0];
                }

                return str_replace($name, $replace('NAME', $name), $m[0]);
            }, $text);
        }

        ksort($counts);

        return new RedactionResult($text, $counts);
    }

    /**
     * "Aoife Brennan" also matches "Aoife" and "Brennan" on their own.
     *
     * @return array<string, string> variant => full name, longest variants first
     */
    private function expandNames(array $names): array
    {
        $out = [];
        foreach ($names as $name) {
            $name = trim((string) $name);
            if (mb_strlen($name) < 2) {
                continue;
            }
            $out[$name] = $name;
            foreach (preg_split('/\s+/', $name) as $part) {
                if (mb_strlen($part) >= 3 && ! in_array(ucfirst(mb_strtolower($part)), self::NOT_NAMES, true)) {
                    $out[$part] ??= $name;
                }
            }
        }
        uksort($out, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

        return $out;
    }

    private function trimNonNames(string $candidate): string
    {
        $words = preg_split('/\s+/', trim($candidate));
        $kept = [];
        foreach ($words as $word) {
            if (in_array($word, self::NOT_NAMES, true)) {
                break;
            }
            $kept[] = $word;
        }

        return implode(' ', $kept);
    }

    /** How many digits a spoken number stands for: "double two" is two of them. */
    private function spokenDigits(string $value): int
    {
        $count = 0;
        $times = 1;
        foreach (preg_split('/[\s,.-]+/', strtolower(trim($value))) as $word) {
            if ($word === 'double' || $word === 'triple') {
                $times = $word === 'double' ? 2 : 3;

                continue;
            }
            $count += $times;
            $times = 1;
        }

        return $count;
    }

    private function looksLikePhone(string $value): bool
    {
        $digits = preg_replace('/\D/', '', $value);

        return strlen($digits) >= 9 && strlen($digits) <= 15;
    }

    private function looksLikeIban(string $value): bool
    {
        return strlen(preg_replace('/\s/', '', $value)) >= 15;
    }

    private function passesLuhn(string $value): bool
    {
        $digits = preg_replace('/\D/', '', $value);
        if (strlen($digits) < 13 || strlen($digits) > 19) {
            return false;
        }

        $sum = 0;
        $double = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $d = (int) $digits[$i];
            if ($double) {
                $d *= 2;
                if ($d > 9) {
                    $d -= 9;
                }
            }
            $sum += $d;
            $double = ! $double;
        }

        return $sum % 10 === 0;
    }
}
