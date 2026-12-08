<?php

namespace App\Triage\Investigation;

/** The tool that ends the investigation. Its input is checked against what the tools actually returned. */
final class SubmitFindings
{
    public const NAME = 'submit_findings';

    public const SOURCES = ['ticket', 'change', 'runbook', 'health', 'doc'];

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
                                'ref' => ['type' => 'string', 'description' => 'Ticket key (LRK-1012), change ref (CHG-214), component key for runbook and health, or page slug for doc.'],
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
            if (in_array($key, $seenRefs, true)) {
                $kept[] = ['source' => $item['source'], 'ref' => trim($item['ref']), 'note' => (string) $item['note']];
            } else {
                $dropped++;
            }
        }

        return [$kept, $dropped];
    }
}
