<?php

namespace App\Triage\Duplicates;

use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

/**
 * Finds open tickets that might describe the same problem, in Postgres.
 *
 * Code narrows the field and the model judges. Haiku only ever sees these
 * candidates, so it can't invent a ticket to link to.
 */
final class DuplicateFinder
{
    private const STOPWORDS = ['the', 'and', 'for', 'that', 'this', 'with', 'have', 'from', 'they', 'when', 'what', 'just', 'been', 'were', 'will', 'into', 'your', 'some', 'there', 'their', 'them', 'than', 'then', 'also', 'only', 'very', 'about', 'after', 'again', 'still', 'please', 'thanks', 'hello', 'cannot', 'doesnt', 'isnt', 'dont', 'since', 'today', 'yesterday', 'anyone', 'could', 'would', 'should'];

    /**
     * @return list<array{id: int, key: string, title: string, status: string, component: ?string, created_at: string, similarity: float}>
     */
    public function candidates(Ticket $ticket, ?int $limit = null): array
    {
        $limit ??= (int) config('sift.duplicates.candidates');
        $terms = $this->terms($ticket->titleForAi().' '.$ticket->textForAi());
        if ($terms === []) {
            return [];
        }

        $query = implode(' | ', $terms);

        $rows = DB::select(<<<'SQL'
            SELECT id, key, title_redacted AS title, status, component, created_at,
                   round((0.6 * similarity(title_redacted, :title) + 0.4 * ts_rank_cd(search, to_tsquery('english', :query), 32))::numeric, 3) AS similarity
            FROM tickets
            WHERE id <> :id
              AND status IN ('new', 'triaging', 'triaged', 'in_progress')
              AND duplicate_of_id IS NULL
              AND created_at > now() - interval '45 days'
              AND (search @@ to_tsquery('english', :query2) OR similarity(title_redacted, :title2) > 0.2)
            ORDER BY similarity DESC, id DESC
            LIMIT :limit
        SQL, [
            'title' => $ticket->titleForAi(),
            'title2' => $ticket->titleForAi(),
            'query' => $query,
            'query2' => $query,
            'id' => $ticket->id ?? 0,
            'limit' => $limit,
        ]);

        $min = (float) config('sift.duplicates.min_similarity');

        return array_values(array_map(fn ($r) => [
            'id' => (int) $r->id,
            'key' => $r->key,
            'title' => $r->title,
            'status' => $r->status,
            'component' => $r->component,
            'created_at' => (string) $r->created_at,
            'similarity' => (float) $r->similarity,
        ], array_filter($rows, fn ($r) => (float) $r->similarity >= $min)));
    }

    /** Distinct content words, safe to put in a tsquery. @return list<string> */
    public function terms(string $text, int $max = 14): array
    {
        $text = preg_replace('/\[[A-Z]+_\d+\]/', ' ', $text);
        preg_match_all('/[a-z][a-z0-9]{3,}/', mb_strtolower($text), $m);
        $words = array_values(array_unique(array_diff($m[0], self::STOPWORDS)));

        return array_slice($words, 0, $max);
    }
}
