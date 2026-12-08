<?php

namespace App\Console\Commands;

use App\Triage\Redaction\Redactor;
use Illuminate\Console\Command;

class EvalRedaction extends Command
{
    protected $signature = 'sift:eval-redaction';

    protected $description = 'Measure the personal-data redactor against evals/redaction.json';

    public function handle(Redactor $redactor): int
    {
        $data = json_decode(file_get_contents(base_path('evals/redaction.json')), true);
        $items = 0;
        $caught = 0;
        $misses = [];

        foreach ($data['with_personal_data'] as $case) {
            $out = $redactor->redact($case['text'])->text;
            foreach ($case['pii'] as $value) {
                $items++;
                if (mb_stripos($out, $value) === false) {
                    $caught++;
                } else {
                    $misses[] = ['text' => $case['text'], 'missed' => $value, 'expected' => isset($case['expected_miss'])];
                }
            }
        }

        $untouched = 0;
        $changed = [];
        foreach ($data['clean'] as $text) {
            $out = $redactor->redact($text)->text;
            $out === $text ? $untouched++ : $changed[] = ['text' => $text, 'became' => $out];
        }

        $result = [
            'generated_at' => now()->toIso8601String(),
            'cases' => count($data['with_personal_data']),
            'items' => $items,
            'caught' => $caught,
            'clean_cases' => count($data['clean']),
            'clean_untouched' => $untouched,
            'misses' => array_map(fn ($m) => ['text' => $m['text'], 'missed' => $m['missed']], $misses),
            'false_positives' => $changed,
        ];

        file_put_contents(base_path('evals/results/redaction.json'), json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");

        $this->info(sprintf('Caught %d of %d personal details (%.0f%%). Left %d of %d clean texts alone.', $caught, $items, 100 * $caught / max(1, $items), $untouched, count($data['clean'])));
        foreach ($misses as $m) {
            $this->line(sprintf('  missed %s%s', $m['missed'], $m['expected'] ? ' (known gap)' : ''));
        }
        foreach ($changed as $c) {
            $this->warn('  changed clean text: '.$c['became']);
        }

        return self::SUCCESS;
    }
}
