<?php

namespace App\Triage\Investigation\Tools;

use App\Models\Ticket;
use App\Triage\Code\CodeRepo;

final class SearchCode implements InvestigationTool
{
    public function __construct(private readonly CodeRepo $code) {}

    public function name(): string
    {
        return 'search_code';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Search Larkspur\'s code for an exact piece of text, such as an error code, a function name or a log event. Returns up to 30 matching lines with their file and line number.',
            'strict' => true,
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'query' => ['type' => 'string', 'description' => 'Exact text to find, e.g. "E_PAYOUT_4002" or "sms.delivery_failed".'],
                    'path' => [
                        'anyOf' => [['type' => 'string'], ['type' => 'null']],
                        'description' => 'Only search under this directory, e.g. "services/payments", or null for everywhere.',
                    ],
                ],
                'required' => ['query', 'path'],
                'additionalProperties' => false,
            ],
        ];
    }

    public function validate(array $input): array
    {
        $errors = [];
        $query = $input['query'] ?? null;
        if (! is_string($query) || mb_strlen(trim($query)) < 2 || mb_strlen($query) > 120) {
            $errors[] = 'query must be 2 to 120 characters.';
        }
        $path = $input['path'] ?? null;
        if ($path !== null && (! is_string($path) || ! preg_match('#^[A-Za-z0-9_./-]{1,120}$#', $path) || str_contains($path, '..'))) {
            $errors[] = 'path must be a directory inside the repository, or null.';
        }

        return $errors;
    }

    public function run(array $input, Ticket $ticket): array
    {
        $matches = $this->code->search($input['query'], $input['path'] ?? null);

        return [
            'result' => $matches === [] ? ['note' => 'No matches.'] : ['matches' => $matches],
            'refs' => array_map(fn ($m) => "code:{$m['path']}:{$m['line']}", $matches),
        ];
    }
}
