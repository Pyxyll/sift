<?php

namespace App\Console\Commands;

use App\Models\PipelineRun;
use App\Models\PipelineStep;
use App\Models\Ticket;
use App\Triage\Baseline\RuleClassifier;
use App\Triage\Classification\Classification;
use App\Triage\Classification\Classifier;
use App\Triage\Duplicates\DuplicateFinder;
use App\Triage\Investigation\Findings;
use App\Triage\Investigation\Investigator;
use App\Triage\Investigation\SubmitFindings;
use App\Triage\Llm\LlmClient;
use App\Triage\Pipeline\EscalationPolicy;
use App\Triage\Pipeline\StepRecorder;
use App\Triage\Review\Reviewer;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Runs the hand-labelled test set through the real pipeline code.
 *
 * Uses its own database (sift_eval), seeded fresh, and rolls back after
 * every case, so results don't depend on what's in the demo. Model runs
 * cost money, so they need --yes after the estimate is shown.
 */
class EvalClassification extends Command
{
    protected $signature = 'sift:eval
        {--runner=* : rules, haiku, sonnet, opus, or none (default: rules, haiku and sonnet)}
        {--dataset=main : main (evals/dataset.json), holdout or holdout2 (unseen sets, see evals/ITERATIONS.md)}
        {--investigate : also run the investigation cases}
        {--investigator=sonnet : model for the investigation cases: sonnet or haiku}
        {--only= : comma-separated investigation case ids to run, merged into the saved results}
        {--review : also give Opus the prepared investigations, some right and some wrong, and score its verdicts}
        {--limit=0 : only the first N cases}
        {--yes : spend money on model calls without asking}';

    protected $description = 'Evaluate triage against evals/dataset.json and write evals/results/classification.json';

    private const RUNNERS = [
        'rules' => ['name' => 'Rules', 'model' => null],
        'haiku' => ['name' => 'Haiku 5.5', 'model' => 'claude-haiku-5-5'],
        'sonnet' => ['name' => 'Sonnet 5.5', 'model' => 'claude-sonnet-5-5'],
        'opus' => ['name' => 'Opus 5.5', 'model' => 'claude-opus-5-5'],
    ];

    private const ORDER = ['Rules', 'Haiku 5.5', 'Sonnet 5.5', 'Opus 5.5'];

    private const DATASETS = [
        'main' => ['input' => 'evals/dataset.json', 'output' => 'evals/results/classification.json'],
        'holdout' => ['input' => 'evals/holdout.json', 'output' => 'evals/results/holdout.json'],
        'holdout2' => ['input' => 'evals/holdout2.json', 'output' => 'evals/results/holdout2.json'],
    ];

    private string $resultsPath;

    public function handle(LlmClient $llm, RuleClassifier $rules, Classifier $classifier, DuplicateFinder $finder, EscalationPolicy $policy, Investigator $investigator, Reviewer $reviewer): int
    {
        $dataset = self::DATASETS[$this->option('dataset')] ?? null;
        if (! $dataset) {
            $this->error('The dataset must be main, holdout or holdout2.');

            return self::FAILURE;
        }
        $this->resultsPath = $dataset['output'];
        $data = json_decode(file_get_contents(base_path($dataset['input'])), true);
        $cases = $data['cases'];
        if ($limit = (int) $this->option('limit')) {
            $cases = array_slice($cases, 0, $limit);
        }

        $runners = $this->option('runner') ?: ['rules', 'haiku', 'sonnet'];
        $runners = $runners === ['none'] ? [] : $runners;
        $investigations = $data['investigations'];
        if ($only = $this->option('only')) {
            $ids = array_map('trim', explode(',', $only));
            $investigations = array_values(array_filter($investigations, fn ($c) => in_array($c['id'], $ids, true)));
        }
        foreach ($runners as $r) {
            if (! isset(self::RUNNERS[$r])) {
                $this->error("Unknown runner: {$r}");

                return self::FAILURE;
            }
        }

        $usesModels = array_filter($runners, fn ($r) => self::RUNNERS[$r]['model']) || $this->option('investigate') || $this->option('review');
        if ($usesModels) {
            if (! $llm->isAvailable()) {
                $this->error('No API key is configured, so only the rules can run. Set ANTHROPIC_API_KEY or use --runner=rules.');

                return self::FAILURE;
            }
            $estimate = $this->estimate($runners, count($cases), $this->option('investigate') ? count($investigations) : 0)
                + ($this->option('review') ? 0.05 * count($data['reviews'] ?? []) : 0);
            $this->line(sprintf('Estimated cost: about $%.2f (an upper estimate; the real figure is measured and saved).', $estimate));
            if (! $this->option('yes') && ! $this->confirm('Spend that on the Claude API?')) {
                return self::FAILURE;
            }
        }

        $this->useEvalDatabase();

        $results = $this->load();
        foreach ($runners as $key) {
            $runner = self::RUNNERS[$key];
            $this->info("Running {$runner['name']} on ".count($cases).' cases');
            [$summary, $failures] = $this->runClassification($key, $runner, $cases, $rules, $classifier, $finder, $policy);
            $results['runs'] = array_values(array_filter($results['runs'], fn ($r) => $r['name'] !== $runner['name']));
            $results['runs'][] = $summary;
            $results['failures'] = array_values(array_filter($results['failures'], fn ($f) => $f['run'] !== $runner['name']));
            array_push($results['failures'], ...$failures);
            $this->table(['Field', 'Accuracy'], collect($summary['accuracy'])->map(fn ($v, $k) => [$k, sprintf('%.0f%%', $v * 100)])->values()->all());
        }

        if ($this->option('investigate')) {
            $model = self::RUNNERS[$this->option('investigator')]['model'] ?? null;
            if (! $model) {
                $this->error('The investigator must be sonnet or haiku.');

                return self::FAILURE;
            }
            $this->info('Running investigations with '.$model);
            $results['investigation'] = $this->runInvestigations($model, $investigations, $investigator, $results['investigation'] ?? [], merge: (bool) $this->option('only'));
        }

        if ($this->option('review')) {
            $this->info('Giving '.config('sift.models.review').' the prepared investigations');
            $results['review'] = $this->runReviews($data['reviews'] ?? [], $reviewer);
        }

        usort($results['runs'], fn ($a, $b) => array_search($a['name'], self::ORDER) <=> array_search($b['name'], self::ORDER));
        $results['generated_at'] = now()->toIso8601String();
        $results['dataset'] = ['size' => count($data['cases']), 'description' => $data['description']];
        $have = array_column($results['runs'], 'name');
        $results['pending'] = array_values(array_diff(['Rules', 'Haiku 5.5', 'Sonnet 5.5'], $have));

        file_put_contents(base_path($this->resultsPath), json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        $this->info("Wrote {$this->resultsPath}");

        return self::SUCCESS;
    }

    private function runClassification(string $key, array $runner, array $cases, RuleClassifier $rules, Classifier $classifier, DuplicateFinder $finder, EscalationPolicy $policy): array
    {
        $levels = ['P1' => 1, 'P2' => 2, 'P3' => 3, 'P4' => 4];
        $score = ['category' => 0, 'component' => 0, 'priority' => 0, 'priority_within_one' => 0, 'all_three' => 0];
        $componentCases = 0;
        $dup = ['tp' => 0, 'fp' => 0, 'fn' => 0];
        $escalationAgree = 0;
        $invalid = 0;
        $fallbacks = 0;
        $costs = [];
        $latencies = [];
        $failures = [];

        $bar = $this->output->createProgressBar(count($cases));
        foreach ($cases as $case) {
            DB::beginTransaction();
            try {
                $ticket = Ticket::create(['title' => $case['title'], 'body' => $case['body'], 'source' => 'eval', 'status' => 'new']);
                $candidates = $finder->candidates($ticket);
                $started = hrtime(true);

                if ($runner['model'] === null) {
                    $c = $rules->classify($ticket->titleForAi(), $ticket->textForAi(), $candidates);
                    $latencies[] = (int) round((hrtime(true) - $started) / 1_000_000);
                    $costs[] = 0.0;
                } else {
                    $run = PipelineRun::create(['ticket_id' => $ticket->id, 'mode' => 'ai', 'status' => 'running']);
                    $c = $classifier->classify($ticket, $candidates, new StepRecorder($run), $runner['model']);
                    $steps = PipelineStep::where('run_id', $run->id)->get();
                    $invalid += $steps->where('status', 'invalid_output')->count() > 0 ? 1 : 0;
                    $costs[] = (float) $steps->sum('cost_usd');
                    $latencies[] = (int) $steps->sum('latency_ms');
                    if (! $c) {
                        $fallbacks++;
                        $c = $rules->classify($ticket->titleForAi(), $ticket->textForAi(), $candidates);
                    }
                }
            } finally {
                DB::rollBack();
            }

            $e = $case['expect'];
            $skipComponent = $case['skip_component'] ?? false;
            $ok = [
                'category' => $c->category === $e['category'],
                'component' => $skipComponent || $c->component === $e['component'],
                'priority' => $c->priority === $e['priority'],
            ];
            $score['category'] += (int) $ok['category'];
            if (! $skipComponent) {
                $componentCases++;
                $score['component'] += (int) ($c->component === $e['component']);
            }
            $score['priority'] += (int) $ok['priority'];
            $score['priority_within_one'] += (int) (abs($levels[$c->priority] - $levels[$e['priority']]) <= 1);
            $score['all_three'] += (int) ($ok['category'] && $ok['component'] && $ok['priority']);

            $predictedDup = $c->duplicateOf;
            if ($predictedDup !== null && $predictedDup === $e['duplicate_of']) {
                $dup['tp']++;
            } else {
                if ($predictedDup !== null) {
                    $dup['fp']++;
                }
                if ($e['duplicate_of'] !== null) {
                    $dup['fn']++;
                }
            }

            $gold = new Classification($e['category'], $e['component'], $e['priority'], '', 1.0, null, 0, false, [], 'gold');
            $escalationAgree += (int) (($policy->investigateReason($c) !== null) === ($policy->investigateReason($gold) !== null));

            foreach (['category', 'component', 'priority'] as $field) {
                if (! $ok[$field]) {
                    $failures[] = ['id' => $case['id'], 'title' => $case['title'], 'run' => $runner['name'], 'field' => $field, 'expected' => $e[$field], 'got' => $c->{$field}, 'note' => $case['why']];
                }
            }
            if ($predictedDup !== $e['duplicate_of']) {
                $failures[] = ['id' => $case['id'], 'title' => $case['title'], 'run' => $runner['name'], 'field' => 'duplicate', 'expected' => $e['duplicate_of'] ?? 'none', 'got' => $predictedDup ?? 'none', 'note' => $case['why']];
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();

        $n = count($cases);
        sort($latencies);
        $summary = [
            'name' => $runner['name'],
            'model' => $runner['model'],
            'n' => $n,
            'accuracy' => [
                'category' => round($score['category'] / $n, 3),
                'component' => round($score['component'] / max(1, $componentCases), 3),
                'priority' => round($score['priority'] / $n, 3),
                'priority_within_one' => round($score['priority_within_one'] / $n, 3),
                'all_three' => round($score['all_three'] / $n, 3),
            ],
            'duplicates' => [
                'precision' => $dup['tp'] + $dup['fp'] ? round($dup['tp'] / ($dup['tp'] + $dup['fp']), 3) : null,
                'recall' => $dup['tp'] + $dup['fn'] ? round($dup['tp'] / ($dup['tp'] + $dup['fn']), 3) : null,
            ],
            'escalation_agreement' => round($escalationAgree / $n, 3),
            'invalid_rate' => round($invalid / $n, 3),
            'fallback_rate' => round($fallbacks / $n, 3),
            'cost_per_ticket' => round(array_sum($costs) / $n, 6),
            'p50_ms' => $latencies[(int) floor(($n - 1) * 0.5)] ?? null,
            'p95_ms' => $latencies[(int) floor(($n - 1) * 0.95)] ?? null,
        ];

        return [$summary, $failures];
    }

    private function runInvestigations(string $model, array $cases, Investigator $investigator, array $previous, bool $merge = false): array
    {
        $rows = [];
        foreach ($cases as $case) {
            DB::beginTransaction();
            try {
                $ticket = Ticket::create(['title' => $case['title'], 'body' => $case['body'], 'source' => 'eval', 'status' => 'new']);
                $run = PipelineRun::create(['ticket_id' => $ticket->id, 'mode' => 'ai', 'status' => 'running']);
                $k = $case['classification'];
                $c = new Classification($k['category'], $k['component'], $k['priority'], $case['title'], 0.9, null, 0, true, [], 'eval');
                $findings = $investigator->investigate($ticket, $c, new StepRecorder($run), $model);
                $steps = PipelineStep::where('run_id', $run->id)->get();
            } finally {
                DB::rollBack();
            }

            $cited = array_map(fn ($e) => $e['source'].':'.$e['ref'], $findings->evidence);
            $control = (bool) ($case['expect_unexplained'] ?? false);
            // A control has nothing to find: it passes unless the investigation claims a cause with confidence.
            $found = $control
                ? ! ($findings->submitted() && $findings->confidence > 0.5)
                : (bool) array_intersect($cited, $case['expect_refs']);
            $codeFound = isset($case['expect_code']) ? $this->citesFaultyLine($findings->evidence, $case['expect_code']) : null;
            $rows[] = [
                'id' => $case['id'],
                'title' => $case['title'],
                'status' => $findings->status,
                'found' => $found,
                'control' => $control,
                'code_found' => $codeFound,
                'cited' => $cited,
                'expected' => $case['expect_refs'],
                'likely_cause' => $findings->likelyCause,
                'confidence' => $findings->confidence,
                'unsupported' => $findings->unsupportedEvidence,
                'turns' => $findings->turns,
                'cost' => round((float) $steps->sum('cost_usd'), 6),
                'latency_ms' => (int) $steps->sum('latency_ms'),
                'why' => $case['why'],
            ];
            $this->line(sprintf('  %s %s%s (%d turns, $%.4f)', $control ? ($found ? 'admitted' : 'OVERCLAIMED') : ($found ? 'found' : 'MISSED'), $case['id'], $codeFound === null ? '' : ($codeFound ? ', faulty line cited' : ', faulty line NOT cited'), $findings->turns, end($rows)['cost']));
        }

        if ($merge) {
            $kept = collect($previous['runs'] ?? [])->firstWhere('model', $model)['cases'] ?? [];
            $byId = collect($kept)->keyBy('id');
            foreach ($rows as $row) {
                $byId[$row['id']] = $row;
            }
            $order = array_column(json_decode(file_get_contents(base_path('evals/dataset.json')), true)['investigations'], 'id');
            $rows = $byId->values()->sortBy(fn ($r) => array_search($r['id'], $order))->values()->all();
        }

        $answerable = array_values(array_filter($rows, fn ($r) => ! ($r['control'] ?? false)));
        $controls = array_values(array_filter($rows, fn ($r) => $r['control'] ?? false));
        $n = count($rows);
        $latencies = array_column($rows, 'latency_ms');
        sort($latencies);
        $entry = [
            'model' => $model,
            'n' => count($answerable),
            'found' => count(array_filter($answerable, fn ($r) => $r['found'])),
            'controls' => count($controls),
            'controls_passed' => count(array_filter($controls, fn ($r) => $r['found'])),
            'code_cases' => count(array_filter($rows, fn ($r) => $r['code_found'] !== null)),
            'code_found' => count(array_filter($rows, fn ($r) => $r['code_found'] === true)),
            'submitted' => count(array_filter($rows, fn ($r) => $r['status'] === 'submitted')),
            'avg_turns' => round(array_sum(array_column($rows, 'turns')) / max(1, $n), 1),
            'note' => 'n, found and code_* count answerable cases; controls have no planted cause and pass when no cause is claimed with more than 50% confidence.',
            'avg_cost' => round(array_sum(array_column($rows, 'cost')) / max(1, $n), 6),
            'p50_ms' => $latencies[(int) floor(($n - 1) * 0.5)] ?? null,
            'unsupported_evidence' => array_sum(array_column($rows, 'unsupported')),
            'cases' => $rows,
        ];

        $runs = array_values(array_filter($previous['runs'] ?? [], fn ($r) => $r['model'] !== $model));
        $runs[] = $entry;

        return ['runs' => $runs];
    }

    /**
     * Gives Opus prepared investigations, some right and some wrong, and checks
     * whether it agrees with the right ones and rejects the wrong ones.
     */
    private function runReviews(array $cases, Reviewer $reviewer): array
    {
        $rows = [];
        foreach ($cases as $case) {
            DB::beginTransaction();
            try {
                $ticket = Ticket::create(['title' => $case['title'], 'body' => $case['body'], 'source' => 'eval', 'status' => 'new']);
                $run = PipelineRun::create(['ticket_id' => $ticket->id, 'mode' => 'ai', 'status' => 'running']);
                $k = $case['classification'];
                $c = new Classification($k['category'], $k['component'], $k['priority'], $case['title'], 0.9, null, 0, true, [], 'eval');
                $f = $case['findings'];
                $evidence = array_map(function ($e) {
                    if (isset($e['contains'])) {
                        $e['ref'] = $e['path'].':'.DemoSeeder::lineOf($e['path'], $e['contains']);
                    }

                    return ['source' => $e['source'], 'ref' => $e['ref'], 'note' => $e['note']];
                }, $f['evidence']);
                $findings = new Findings('submitted', $f['likely_cause'], $evidence, $f['steps'], $f['confidence'], false, 0, 3);
                $review = $reviewer->review($ticket, $c, $findings, new StepRecorder($run));
                $steps = PipelineStep::where('run_id', $run->id)->get();
            } finally {
                DB::rollBack();
            }

            $verdict = $review?->verdict ?? 'failed';
            $correct = $case['expect'] === 'agree' ? $verdict === 'agree' : in_array($verdict, ['revise', 'insufficient_evidence'], true);
            $rows[] = [
                'id' => $case['id'],
                'title' => $case['title'],
                'expect' => $case['expect'],
                'verdict' => $verdict,
                'correct' => $correct,
                'note' => $review?->noteForEngineer,
                'cost' => round((float) $steps->sum('cost_usd'), 6),
                'why' => $case['why'],
            ];
            $this->line(sprintf('  %s %s: expected %s, got %s ($%.4f)', $correct ? 'right' : 'WRONG', $case['id'], $case['expect'], $verdict, end($rows)['cost']));
        }

        $wrong = array_values(array_filter($rows, fn ($r) => $r['expect'] === 'reject'));
        $right = array_values(array_filter($rows, fn ($r) => $r['expect'] === 'agree'));

        return [
            'model' => config('sift.models.review'),
            'caught' => count(array_filter($wrong, fn ($r) => $r['correct'])),
            'wrong_cases' => count($wrong),
            'agreed' => count(array_filter($right, fn ($r) => $r['correct'])),
            'right_cases' => count($right),
            'avg_cost' => round(array_sum(array_column($rows, 'cost')) / max(1, count($rows)), 6),
            'cases' => $rows,
        ];
    }

    /** Whether any cited code range touches one of the faulty lines, give or take the case's tolerance. */
    private function citesFaultyLine(array $evidence, array $expected): bool
    {
        foreach ($expected as $want) {
            $line = DemoSeeder::lineOf($want['path'], $want['contains']);
            foreach ($evidence as $e) {
                $ref = $e['source'] === 'code' ? SubmitFindings::parseCodeRef($e['ref']) : null;
                if ($ref && $ref['path'] === $want['path'] && $ref['start'] <= $line + $want['within'] && $ref['end'] >= $line - $want['within']) {
                    return true;
                }
            }
        }

        return false;
    }

    private function estimate(array $runners, int $cases, int $investigations): float
    {
        $perCase = ['claude-haiku-5-5' => 0.0015, 'claude-sonnet-5-5' => 0.012, 'claude-opus-5-5' => 0.03];
        $total = 0;
        foreach ($runners as $r) {
            $total += ($perCase[self::RUNNERS[$r]['model']] ?? 0) * $cases;
        }
        $total += $investigations * ($this->option('investigator') === 'haiku' ? 0.02 : 0.15);

        return $total;
    }

    private function useEvalDatabase(): void
    {
        $base = config('database.connections.pgsql');
        $exists = DB::connection('pgsql')->select("SELECT 1 FROM pg_database WHERE datname = 'sift_eval'");
        if (! $exists) {
            DB::connection('pgsql')->statement('CREATE DATABASE sift_eval');
        }
        config(['database.connections.eval' => [...$base, 'database' => 'sift_eval']]);
        DB::purge('eval');
        config(['database.default' => 'eval']);
        DB::setDefaultConnection('eval');

        Artisan::call('migrate:fresh', ['--database' => 'eval', '--force' => true]);
        (new DemoSeeder)->run();
    }

    private function load(): array
    {
        $path = base_path($this->resultsPath);
        $data = is_file($path) ? json_decode(file_get_contents($path), true) : [];

        return ['runs' => $data['runs'] ?? [], 'failures' => $data['failures'] ?? [], 'investigation' => $data['investigation'] ?? null, 'review' => $data['review'] ?? null];
    }
}
