<?php

namespace App\Triage\Investigation\Tools;

use App\Models\Change;
use App\Models\Ticket;
use App\Triage\Code\CodeRepo;

final class ShowChange implements InvestigationTool
{
    private const MAX_DIFF_LINES = 200;

    public function __construct(private readonly CodeRepo $code) {}

    public function name(): string
    {
        return 'show_change';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'The commit for a change ref: its message, author, date and full diff. The diff shows what really changed, which can be more than the change log says. Provider notices have no commit.',
            'strict' => true,
            'inputSchema' => [
                'type' => 'object',
                'properties' => ['ref' => ['type' => 'string', 'description' => 'A change ref, e.g. "CHG-2150".']],
                'required' => ['ref'],
                'additionalProperties' => false,
            ],
        ];
    }

    public function validate(array $input): array
    {
        return is_string($input['ref'] ?? null) && preg_match('/^CHG-\d{4}$/', $input['ref']) ? [] : ['ref must look like CHG-2150.'];
    }

    public function run(array $input, Ticket $ticket): array
    {
        $change = $this->code->change($input['ref']);
        if (! $change) {
            return ['result' => ['note' => "{$input['ref']} has no commit. Provider notices and some config changes don't."], 'refs' => []];
        }

        $diff = [];
        $refs = [];
        foreach ($change['files'] as $file) {
            $diff[] = "--- {$file['path']} ({$file['status']})";
            foreach ($file['hunks'] as $hunk) {
                $diff[] = $hunk['header'];
                foreach ($hunk['lines'] as $line) {
                    $prefix = ['add' => '+', 'del' => '-', 'ctx' => ' '][$line['type']];
                    $diff[] = sprintf('%s%4s| %s', $prefix, $line['new'] ?? '', $line['text']);
                }
                if ($file['status'] !== 'deleted') {
                    $refs[] = "code:{$file['path']}:{$hunk['new_start']}-{$hunk['new_end']}";
                }
            }
        }
        if (Change::where('ref', $input['ref'])->exists()) {
            $refs[] = "change:{$input['ref']}";
        }
        $truncated = count($diff) > self::MAX_DIFF_LINES;

        return [
            'result' => [
                'ref' => $change['ref'],
                'author' => $change['author'],
                'date' => substr($change['date'], 0, 10),
                'message' => $change['message'],
                'diff' => implode("\n", array_slice($diff, 0, self::MAX_DIFF_LINES)).($truncated ? "\n[diff truncated]" : ''),
                'note' => 'Line numbers are in the file as it is now.',
            ],
            'refs' => $refs,
        ];
    }
}
