<?php

namespace App\Triage\Investigation\Tools;

use App\Models\Ticket;
use App\Triage\Code\CodeRepo;

final class ReadFile implements InvestigationTool
{
    public function __construct(private readonly CodeRepo $code) {}

    public function name(): string
    {
        return 'read_file';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Read lines of a file in Larkspur\'s code, with line numbers. At most '.CodeRepo::MAX_LINES.' lines at a time.',
            'strict' => true,
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'path' => ['type' => 'string', 'description' => 'File path from the repository root, e.g. "services/payments/src/payouts/batcher.ts".'],
                    'start_line' => ['anyOf' => [['type' => 'integer'], ['type' => 'null']], 'description' => 'First line, or null for the top.'],
                    'end_line' => ['anyOf' => [['type' => 'integer'], ['type' => 'null']], 'description' => 'Last line, or null for as much as allowed.'],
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
            $errors[] = 'path must be a file in the repository. Use search_code to find one.';
        }
        foreach (['start_line', 'end_line'] as $key) {
            $v = $input[$key] ?? null;
            if ($v !== null && (! is_int($v) || $v < 1)) {
                $errors[] = "{$key} must be a positive whole number or null.";
            }
        }

        return $errors;
    }

    public function run(array $input, Ticket $ticket): array
    {
        $file = $this->code->read($input['path'], $input['start_line'] ?? 1, $input['end_line'] ?? null);
        $numbered = collect($file['lines'])->map(fn ($text, $n) => str_pad((string) $n, 4, ' ', STR_PAD_LEFT)."| {$text}")->implode("\n");

        return [
            'result' => ['path' => $file['path'], 'lines' => "{$file['start']}-{$file['end']} of {$file['total']}", 'code' => $numbered],
            'refs' => ["code:{$file['path']}:{$file['start']}-{$file['end']}"],
        ];
    }
}
