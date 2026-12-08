<?php

namespace App\Triage\Docs;

use App\Models\Doc;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

/**
 * Keyword search over Larkspur's docs, in Postgres.
 *
 * Words are OR-ed together and ranked by how closely they cluster, with
 * titles counting most. For 34 short pages this is enough; embeddings
 * would add a second provider without a measured need.
 */
final class DocSearch
{
    private const STOPWORDS = ['the', 'and', 'for', 'that', 'this', 'with', 'have', 'has', 'from', 'they', 'when', 'what', 'just', 'been', 'were', 'will', 'into', 'your', 'our', 'some', 'there', 'their', 'them', 'than', 'then', 'also', 'only', 'very', 'about', 'after', 'again', 'still', 'please', 'thanks', 'hello', 'can', 'cannot', 'doesnt', 'isnt', 'dont', 'since', 'today', 'yesterday', 'anyone', 'could', 'would', 'should', 'get', 'got', 'any', 'all', 'not', 'are', 'was', 'but', 'you', 'its', 'it\'s', 'say', 'says', 'said', 'now', 'one', 'two'];

    /**
     * @return list<array{slug: string, title: string, section: string, component: ?string, summary: string, updated_at: string, snippet: string, rank: float}>
     */
    public function search(string $text, ?string $section = null, int $limit = 5, float $minRank = 0.0): array
    {
        $query = $this->query($text);
        if ($query === null) {
            return [];
        }

        $rows = DB::select(<<<'SQL'
            SELECT slug, title, section, component, summary, updated_at,
                   ts_headline('english', body, to_tsquery('english', :q1),
                       'MaxFragments=1, MaxWords=40, MinWords=20, StartSel="", StopSel=""') AS snippet,
                   ts_rank_cd('{0.1, 0.2, 0.6, 1.0}', search, to_tsquery('english', :q2), 1) AS rank
            FROM docs
            WHERE search @@ to_tsquery('english', :q3)
              AND (CAST(:section AS text) IS NULL OR section = :section2)
            ORDER BY rank DESC, slug
            LIMIT :limit
        SQL, ['q1' => $query, 'q2' => $query, 'q3' => $query, 'section' => $section, 'section2' => $section, 'limit' => $limit]);

        return array_values(array_filter(array_map(fn ($r) => [
            'slug' => $r->slug,
            'title' => $r->title,
            'section' => $r->section,
            'component' => $r->component,
            'summary' => $r->summary,
            'updated_at' => substr((string) $r->updated_at, 0, 10),
            'snippet' => trim(preg_replace('/\s+/', ' ', $r->snippet)),
            'rank' => round((float) $r->rank, 4),
        ], $rows), fn ($r) => $r['rank'] >= $minRank));
    }

    /** The pages most likely to help with a ticket, using only its redacted text. */
    public function forTicket(Ticket $ticket, int $limit = 3): array
    {
        return $this->search($ticket->titleForAi().' '.$ticket->textForAi(), limit: $limit, minRank: (float) config('sift.docs.min_rank'));
    }

    public function find(string $slug): ?Doc
    {
        return Doc::where('slug', $slug)->first();
    }

    /** OR of the distinct content words, or null if there are none. Postgres does the stemming. */
    public function query(string $text): ?string
    {
        $text = preg_replace('/\[[A-Z]+_\d+\]/', ' ', $text);
        preg_match_all('/[a-z0-9]{3,}/', mb_strtolower($text), $m);
        $words = array_values(array_unique(array_diff($m[0], self::STOPWORDS)));

        return $words === [] ? null : implode(' | ', array_slice($words, 0, 40));
    }
}
