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
     * Postgres narrows the field to tickets that share words or look alike by
     * title; the score is then title similarity plus how many content words
     * the two tickets share. One shared common word ("members") scores low.
     *
     * @return list<array{id: int, key: string, title: string, excerpt: string, status: string, priority: ?string, component: ?string, created_at: string, similarity: float}>
     */
    public function candidates(Ticket $ticket, ?int $limit = null): array
    {
        $limit ??= (int) config('sift.duplicates.candidates');
        $mine = $this->terms($ticket->titleForAi().' '.$ticket->textForAi(), 40);
        if ($mine === []) {
            return [];
        }

        $query = implode(' | ', array_slice($mine, 0, 20));

        $rows = DB::select(<<<'SQL'
            SELECT id, key, title_redacted AS title, body_redacted AS body, status, priority, component, created_at,
                   similarity(title_redacted, :title) AS title_similarity
            FROM tickets
            WHERE id <> :id
              AND status IN ('new', 'triaging', 'triaged', 'in_progress')
              AND duplicate_of_id IS NULL
              AND created_at > now() - interval '45 days'
              AND (search @@ to_tsquery('english', :query) OR similarity(title_redacted, :title2) > 0.2)
            ORDER BY ts_rank_cd(search, to_tsquery('english', :query2), 32) DESC
            LIMIT 25
        SQL, [
            'title' => $ticket->titleForAi(),
            'title2' => $ticket->titleForAi(),
            'query' => $query,
            'query2' => $query,
            'id' => $ticket->id ?? 0,
        ]);

        $min = (float) config('sift.duplicates.min_similarity');
        $scored = [];
        foreach ($rows as $r) {
            $theirs = $this->terms($r->title.' '.$r->body, 40);
            $shared = count(array_intersect($mine, $theirs));
            $union = count(array_unique(array_merge($mine, $theirs))) ?: 1;
            $score = round(0.5 * (float) $r->title_similarity + 0.5 * min(1, 2.5 * $shared / $union), 3);
            if ($score >= $min) {
                $scored[] = [
                    'id' => (int) $r->id,
                    'key' => $r->key,
                    'title' => $r->title,
                    // Titles alone hide the detail that makes two reports one problem, like a shared error code.
                    'excerpt' => $this->excerpt($r->body),
                    'status' => $r->status,
                    'priority' => $r->priority,
                    'component' => $r->component,
                    'created_at' => (string) $r->created_at,
                    'similarity' => $score,
                ];
            }
        }

        usort($scored, fn ($a, $b) => [$b['similarity'], $b['id']] <=> [$a['similarity'], $a['id']]);

        return array_slice($scored, 0, $limit);
    }

    private function excerpt(string $body, int $max = 240): string
    {
        $flat = trim(preg_replace('/\s+/', ' ', $body));

        return mb_strlen($flat) > $max ? rtrim(mb_substr($flat, 0, $max - 1)).'…' : $flat;
    }

    /** Distinct content words, safe to put in a tsquery. @return list<string> */
    public function terms(string $text, int $max = 14): array
    {
        $text = preg_replace('/\[[A-Z]+_\d+\]/', ' ', $text);
        preg_match_all('/[a-z][a-z0-9]{3,}/', mb_strtolower($text), $m);
        $words = array_map(fn ($w) => preg_replace('/(ing|ed|es|s)$/', '', $w), $m[0]);
        $words = array_values(array_unique(array_filter(array_diff($words, self::STOPWORDS), fn ($w) => strlen($w) >= 3)));

        return array_slice($words, 0, $max);
    }
}
