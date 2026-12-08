<?php

namespace App\Triage\Investigation\Tools;

use App\Models\Ticket;
use App\Triage\Docs\DocSearch;

final class SearchDocs implements InvestigationTool
{
    public function __construct(private readonly DocSearch $docs) {}

    public function name(): string
    {
        return 'search_docs';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Search the team\'s docs by keywords. The engineering wiki explains how each service works, error codes, feature flags and processes; the help centre says what customers are told, including behaviour that is intended. Returns up to 5 pages with a short extract. Pages show when they were last updated and can be out of date.',
            'strict' => true,
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'query' => ['type' => 'string', 'description' => 'A few keywords, e.g. "payout held bank details".'],
                    'section' => [
                        'anyOf' => [['type' => 'string', 'enum' => ['engineering', 'help']], ['type' => 'null']],
                        'description' => 'engineering, help, or null for both.',
                    ],
                ],
                'required' => ['query', 'section'],
                'additionalProperties' => false,
            ],
        ];
    }

    public function validate(array $input): array
    {
        $errors = [];
        $query = $input['query'] ?? null;
        if (! is_string($query) || trim($query) === '' || mb_strlen($query) > 200) {
            $errors[] = 'query must be 1 to 200 characters.';
        }
        if (! in_array($input['section'] ?? null, ['engineering', 'help', null], true)) {
            $errors[] = 'section must be engineering, help or null.';
        }

        return $errors;
    }

    public function run(array $input, Ticket $ticket): array
    {
        $results = array_map(fn ($r) => [
            'slug' => $r['slug'],
            'title' => $r['title'],
            'section' => $r['section'],
            'updated' => $r['updated_at'],
            'summary' => $r['summary'],
            'extract' => $r['snippet'],
        ], $this->docs->search($input['query'], $input['section'] ?? null));

        return [
            'result' => $results === [] ? ['note' => 'No pages matched. Try fewer or different words.'] : ['pages' => $results],
            'refs' => array_map(fn ($r) => 'doc:'.$r['slug'], $results),
        ];
    }
}
