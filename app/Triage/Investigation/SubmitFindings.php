<?php

namespace App\Triage\Investigation;

/** The tool that ends the investigation. Its input is checked against what the tools actually returned. */
final class SubmitFindings
{
    public const NAME = 'submit_findings';

    public const SOURCES = ['ticket', 'change', 'runbook', 'health', 'doc', 'code', 'error'];

    public static function definition(): array
    {
        return [
            'name' => self::NAME,
            'description' => 'Finish the investigation. Call this once, when you have enough to brief an engineer, or when you have learned that the records do not explain the problem.',
            'strict' => true,
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'likely_cause' => ['type' => 'string', 'description' => 'The most likely cause in one or two sentences, or what is still unknown.'],
                    'evidence' => [
                        'type' => 'array',
                        'description' => 'What supports the cause. Each item must be something a tool returned.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'source' => ['type' => 'string', 'enum' => self::SOURCES],
                                'ref' => ['type' => 'string', 'description' => 'Ticket key (LRK-1012), change ref (CHG-2141), component key for runbook and health, page slug for doc, error key (ERR-4120) for error, or path:line or path:start-end for code.'],
                                'note' => ['type' => 'string', 'description' => 'What this shows, in one short sentence.'],
                            ],
                            'required' => ['source', 'ref', 'note'],
                            'additionalProperties' => false,
                        ],
                    ],
                    'suggested_next_steps' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Up to four concrete things to check or do first.'],
                    'confidence' => ['type' => 'number', 'description' => 'From 0 to 1.'],
                    'needs_senior_review' => ['type' => 'boolean'],
                ],
                'required' => ['likely_cause', 'evidence', 'suggested_next_steps', 'confidence', 'needs_senior_review'],
                'additionalProperties' => false,
            ],
        ];
    }

    /** @return list<string> */
    public static function validate(array $input): array
    {
        $errors = [];
        if (! is_string($input['likely_cause'] ?? null) || trim($input['likely_cause']) === '') {
            $errors[] = 'likely_cause must be a non-empty sentence.';
        }
        if (! is_array($input['evidence'] ?? null)) {
            $errors[] = 'evidence must be a list.';
        } else {
            foreach ($input['evidence'] as $i => $item) {
                if (! is_array($item) || ! in_array($item['source'] ?? null, self::SOURCES, true) || ! is_string($item['ref'] ?? null)) {
                    $errors[] = "evidence[{$i}] needs a source (".implode(', ', self::SOURCES).') and a ref.';
                }
            }
        }
        if (! is_array($input['suggested_next_steps'] ?? null) || array_filter($input['suggested_next_steps'], fn ($s) => ! is_string($s))) {
            $errors[] = 'suggested_next_steps must be a list of strings.';
        }
        if (! is_numeric($input['confidence'] ?? null) || $input['confidence'] < 0 || $input['confidence'] > 1) {
            $errors[] = 'confidence must be a number from 0 to 1.';
        }
        if (! is_bool($input['needs_senior_review'] ?? null)) {
            $errors[] = 'needs_senior_review must be true or false.';
        }

        return $errors;
    }

    /**
     * Keep only evidence that points at something the tools returned.
     *
     * @param  list<string>  $seenRefs
     * @return array{0: list<array{source: string, ref: string, note: string}>, 1: int}
     */
    public static function checkEvidence(array $evidence, array $seenRefs): array
    {
        $kept = [];
        $dropped = 0;
        foreach ($evidence as $item) {
            $key = $item['source'].':'.trim($item['ref']);
            if (in_array($key, $seenRefs, true) || ($item['source'] === 'code' && self::codeWasSeen(trim($item['ref']), $seenRefs))) {
                $kept[] = ['source' => $item['source'], 'ref' => trim($item['ref']), 'note' => (string) $item['note']];
            } else {
                $dropped++;
            }
        }

        return [$kept, $dropped];
    }

    /**
     * A code citation counts if every line it names was shown by a tool:
     * "path:58" or "path:55-60" must sit inside a range some tool returned.
     */
    public static function codeWasSeen(string $ref, array $seenRefs): bool
    {
        $cited = self::parseCodeRef($ref);
        if (! $cited) {
            return false;
        }
        foreach ($seenRefs as $seen) {
            if (! str_starts_with($seen, 'code:')) {
                continue;
            }
            $shown = self::parseCodeRef(substr($seen, 5));
            if ($shown && $shown['path'] === $cited['path'] && $cited['start'] >= $shown['start'] && $cited['end'] <= $shown['end']) {
                return true;
            }
        }

        return false;
    }

    /** @return array{path: string, start: int, end: int}|null */
    public static function parseCodeRef(string $ref): ?array
    {
        if (! preg_match('/^([A-Za-z0-9_.\/-]+):(\d+)(?:-(\d+))?$/', $ref, $m)) {
            return null;
        }
        $start = (int) $m[2];
        $end = isset($m[3]) ? (int) $m[3] : $start;

        return $end >= $start ? ['path' => $m[1], 'start' => $start, 'end' => $end] : null;
    }
}
