<?php

namespace App\Calls;

/**
 * What Scribe heard, as turns. Scribe labels each speaker "agent" or
 * "customer" (detect_speaker_roles); if it ever doesn't, code falls back to
 * a rule it can test: whoever speaks first is Larkspur, because every call
 * opens with the greeting. `$roles` says which of the two was used.
 */
final class Transcript
{
    /** @param list<array{speaker: string, text: string, start: float, end: float}> $turns */
    public function __construct(public readonly array $turns, public readonly string $roles = 'scribe') {}

    /** @param list<array<string, mixed>> $words Scribe's words, with speaker_id when diarized */
    public static function fromWords(array $words): self
    {
        $spoken = array_values(array_filter($words, fn ($w) => ($w['type'] ?? 'word') === 'word' && trim((string) ($w['text'] ?? '')) !== ''));
        $ids = array_unique(array_map(fn ($w) => (string) ($w['speaker_id'] ?? ''), $spoken));
        $labelled = $ids !== [] && array_diff($ids, ['agent', 'customer']) === [];
        $first = $spoken === [] ? null : (string) ($spoken[0]['speaker_id'] ?? 'speaker_0');

        $turns = [];
        foreach ($spoken as $w) {
            $id = (string) ($w['speaker_id'] ?? 'speaker_0');
            $speaker = $labelled ? ($id === 'agent' ? 'larkspur' : 'caller') : ($id === $first ? 'larkspur' : 'caller');
            $last = array_key_last($turns);
            if ($last !== null && $turns[$last]['speaker'] === $speaker) {
                $turns[$last]['text'] .= ' '.trim($w['text']);
                $turns[$last]['end'] = (float) ($w['end'] ?? $turns[$last]['end']);
            } else {
                $turns[] = ['speaker' => $speaker, 'text' => trim($w['text']), 'start' => (float) ($w['start'] ?? 0), 'end' => (float) ($w['end'] ?? 0)];
            }
        }

        return new self($turns, $labelled ? 'scribe' : 'first_speaker');
    }

    /** @param list<array{speaker: string, text: string, start?: float, end?: float}> $turns */
    public static function fromArray(array $turns, string $roles = 'scribe'): self
    {
        return new self(array_map(fn ($t) => ['speaker' => $t['speaker'], 'text' => $t['text'], 'start' => (float) ($t['start'] ?? 0), 'end' => (float) ($t['end'] ?? 0)], $turns), $roles);
    }

    public function duration(): float
    {
        return $this->turns === [] ? 0.0 : round($this->turns[array_key_last($this->turns)]['end'], 1);
    }

    /** Everything said, in order, for the word error rate. */
    public function text(): string
    {
        return implode(' ', array_column($this->turns, 'text'));
    }

    /**
     * Whether the speakers came out in the script's order: the same number
     * of turns, each given to the right person.
     *
     * @param  list<array{0: string, 1: string}>  $lines
     */
    public function rolesMatch(array $lines): bool
    {
        $expected = [];
        foreach ($lines as [$speaker]) {
            if (end($expected) !== $speaker) {
                $expected[] = $speaker;
            }
        }

        return array_column($this->turns, 'speaker') === $expected;
    }

    /** The ticket body: the whole call, each turn labelled. */
    public function ticketBody(): string
    {
        return implode("\n\n", array_map(
            fn ($t) => ($t['speaker'] === 'larkspur' ? 'Larkspur: ' : 'Caller: ').$t['text'],
            $this->turns,
        ));
    }

    /**
     * The ticket title: the caller's first real sentence, skipping the
     * greeting and the introduction ("Hi Ciara", "It's Siobhán", "I run a
     * studio in Kilkenny"), which is where callers say what's wrong.
     */
    public function ticketTitle(): string
    {
        $caller = array_values(array_filter($this->turns, fn ($t) => $t['speaker'] === 'caller'));
        $first = null;
        foreach (array_slice($caller, 0, 2) as $turn) {
            foreach (preg_split('/(?<=[.!?])\s+/u', trim($turn['text'])) as $s) {
                $s = trim($s);
                $first ??= $s;
                if (count(preg_split('/\s+/u', $s)) >= 4 && ! preg_match(self::INTRODUCTION, $s)) {
                    return self::title($s);
                }
            }
        }

        return self::title($first ?? 'Support call');
    }

    /** Greetings and introductions, which say who's calling, not what's wrong. */
    private const INTRODUCTION = '/^(hi|hello|hey|howya|how are (ya|you)|good (morning|afternoon|evening)|thanks|thank you|it\'?s |this is |i\'?m |i am |my name|i run |i own |i manage |i opened |i work )|\b[\p{Lu}][\p{L}\']+ here\b/iu';

    private static function title(string $sentence): string
    {
        return 'Phone call: '.mb_strimwidth(rtrim($sentence, '.'), 0, 110, '…');
    }

    public function toArray(): array
    {
        return $this->turns;
    }
}
