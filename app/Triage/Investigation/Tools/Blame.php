<?php

namespace App\Triage\Investigation\Tools;

use App\Models\Change;
use App\Models\Ticket;
use App\Triage\Code\CodeRepo;

final class Blame implements InvestigationTool
{
    public function __construct(private readonly CodeRepo $code) {}

    public function name(): string
    {
        return 'blame';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Which commit last changed each line in a range of a file: the change ref, author and date. Use it to connect a suspicious line to the change that introduced it.',
            'strict' => true,
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'path' => ['type' => 'string'],
                    'start_line' => ['type' => 'integer'],
                    'end_line' => ['type' => 'integer'],
                ],
                'required' => ['path', 'start_line', 'end_line'],
                'additionalProperties' => false,
            ],
        ];
    }

    public function validate(array $input): array
    {
        $errors = [];
        if (! is_string($input['path'] ?? null) || ! $this->code->exists($input['path'])) {
            $errors[] = 'path must be a file in the repository.';
        }
        $start = $input['start_line'] ?? null;
        $end = $input['end_line'] ?? null;
        if (! is_int($start) || ! is_int($end) || $start < 1 || $end < $start || $end - $start >= CodeRepo::MAX_LINES) {
            $errors[] = 'start_line and end_line must be a range of at most '.CodeRepo::MAX_LINES.' lines.';
        }

        return $errors;
    }

    public function run(array $input, Ticket $ticket): array
    {
        $runs = $this->code->blame($input['path'], $input['start_line'], $input['end_line']);
        $known = Change::whereIn('ref', array_filter(array_column($runs, 'ref')))->pluck('ref')->all();

        return [
            'result' => ['path' => $input['path'], 'blame' => array_map(fn ($r) => [
                'lines' => $r['start'] === $r['end'] ? (string) $r['start'] : "{$r['start']}-{$r['end']}",
                'change' => $r['ref'],
                'author' => $r['author'],
                'date' => $r['date'],
                'summary' => $r['summary'],
            ], $runs)],
            'refs' => [
                ...array_map(fn ($ref) => "change:{$ref}", $known),
                ...($runs ? ["code:{$input['path']}:{$runs[0]['start']}-".end($runs)['end']] : []),
            ],
        ];
    }
}
