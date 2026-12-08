<?php

namespace App\Triage\Investigation\Tools;

use App\Models\Ticket;
use App\Triage\Docs\DocSearch;

final class ReadDoc implements InvestigationTool
{
    private const MAX_CHARS = 6000;

    public function __construct(private readonly DocSearch $docs) {}

    public function name(): string
    {
        return 'read_doc';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Read one page of the docs in full, by the slug search_docs returned.',
            'strict' => true,
            'inputSchema' => [
                'type' => 'object',
                'properties' => ['slug' => ['type' => 'string', 'description' => 'The page slug, e.g. "payments-service".']],
                'required' => ['slug'],
                'additionalProperties' => false,
            ],
        ];
    }

    public function validate(array $input): array
    {
        return is_string($input['slug'] ?? null) && preg_match('/^[a-z0-9-]{1,64}$/', $input['slug'])
            ? []
            : ['slug must be a page slug: lower-case letters, digits and hyphens.'];
    }

    public function run(array $input, Ticket $ticket): array
    {
        $doc = $this->docs->find($input['slug']);
        if (! $doc) {
            return ['result' => ['note' => 'There is no page with that slug. Use search_docs to find one.'], 'refs' => []];
        }

        return [
            'result' => [
                'title' => $doc->title,
                'section' => $doc->section,
                'updated' => $doc->updated_at->toDateString(),
                'body' => mb_strimwidth($doc->body, 0, self::MAX_CHARS, '…'),
            ],
            'refs' => ['doc:'.$doc->slug],
        ];
    }
}
