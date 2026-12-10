<?php

namespace App\Console\Commands;

use App\Calls\CallLibrary;
use App\Calls\ElevenLabs;
use Illuminate\Console\Command;
use Throwable;

class GenerateCalls extends Command
{
    protected $signature = 'sift:calls:generate
        {--only=* : slugs to generate}
        {--force : regenerate calls that already exist (spends credits)}
        {--voices : list the voices this ElevenLabs account can use, and stop}
        {--dry-run : show what would be generated and how many characters}';

    protected $description = 'Voice the support-call scripts with ElevenLabs and transcribe them with Scribe';

    public function handle(CallLibrary $library): int
    {
        $eleven = ElevenLabs::fromConfig();

        if ($this->option('voices')) {
            $rows = array_map(fn ($v) => [$v['voice_id'], $v['name'], $v['category'] ?? '', implode(', ', array_filter([$v['labels']['accent'] ?? null, $v['labels']['gender'] ?? null, $v['labels']['age'] ?? null, $v['labels']['description'] ?? null, $v['labels']['use_case'] ?? null]))], $eleven->voices());
            $this->table(['voice_id', 'name', 'category', 'labels'], $rows);

            return self::SUCCESS;
        }

        $only = $this->option('only');
        $todo = array_values(array_filter($library->scripts(), fn ($s) => ($only === [] || in_array($s['slug'], $only, true)) && ($this->option('force') || ! $library->isGenerated($s['slug']))));
        if ($todo === []) {
            $this->info('Nothing to generate.');

            return self::SUCCESS;
        }

        $total = array_sum(array_map(fn ($s) => CallLibrary::characters($s), $todo));
        $this->line(count($todo).' calls, '.$total.' characters of dialogue.');
        if ($this->option('dry-run')) {
            foreach ($todo as $s) {
                $this->line(sprintf('  %-28s %4d characters', $s['slug'], CallLibrary::characters($s)));
            }

            return self::SUCCESS;
        }

        foreach ($todo as $script) {
            try {
                $record = $library->generate($script, $eleven);
                $this->info(sprintf('%s: %.1fs, word error rate %.1f%%', $script['slug'], $record['duration_seconds'], $record['word_error_rate'] * 100));
            } catch (Throwable $e) {
                $this->error("{$script['slug']}: {$e->getMessage()}");

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
