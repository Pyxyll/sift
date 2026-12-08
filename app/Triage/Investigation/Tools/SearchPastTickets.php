<?php

namespace App\Triage\Investigation\Tools;

use App\Models\Ticket;
use App\Triage\Duplicates\DuplicateFinder;
use Illuminate\Support\Facades\DB;

final class SearchPastTickets implements InvestigationTool
{
    public function __construct(private readonly DuplicateFinder $finder) {}

    public function name(): string
    {
        return 'search_past_tickets';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Search earlier tickets, open and resolved, by keywords. Returns up to 5 matches with their status and, for resolved ones, how they were fixed. Use it to find known problems and past fixes.',
            'strict' => true,
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'query' => ['type' => 'string', 'description' => 'A few keywords, e.g. "payout failed EUR".'],
                    'component' => Schema::component(nullable: true) + ['description' => 'Limit to one component, or null for all.'],
                ],
                'required' => ['query', 'component'],
                'additionalProperties' => false,
            ],
        ];
    }

    public function validate(array $input): array
    {
        $errors = [];
        if (! is_string($input['query'] ?? null) || $this->finder->terms($input['query']) === []) {
            $errors[] = 'query needs at least one keyword of four or more letters.';
        }
        if (! Schema::validComponent($input['component'] ?? null, nullable: true)) {
            $errors[] = 'component must be a known component or null.';
        }

        return $errors;
    }

    public function run(array $input, Ticket $ticket): array
    {
        $query = implode(' | ', $this->finder->terms($input['query']));

        $rows = DB::table('tickets')
            ->select(['key', 'title_redacted as title', 'status', 'component', 'summary', 'resolution', 'created_at', 'resolved_at'])
            ->selectRaw("ts_rank_cd(search, to_tsquery('english', ?), 32) as rank", [$query])
            ->where('id', '<>', $ticket->id)
            ->whereRaw("search @@ to_tsquery('english', ?)", [$query])
            ->when($input['component'], fn ($q, $c) => $q->where('component', $c))
            ->orderByDesc('rank')
            ->limit(5)
            ->get();

        $results = $rows->map(fn ($r) => [
            'key' => $r->key,
            'title' => $r->title,
            'status' => $r->status,
            'component' => $r->component,
            'opened' => substr((string) $r->created_at, 0, 10),
            'summary' => $r->summary,
            'resolution' => $r->resolution ? mb_strimwidth($r->resolution, 0, 400, '…') : null,
        ])->all();

        return [
            'result' => ['matches' => $results, 'note' => $results ? null : 'No tickets matched. Try fewer or different keywords.'],
            'refs' => array_map(fn ($r) => 'ticket:'.$r['key'], $results),
        ];
    }
}
