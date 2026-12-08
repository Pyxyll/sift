<?php

namespace App\Http\Controllers;

use App\Triage\Metrics\Metrics;
use Inertia\Inertia;
use Inertia\Response;

class InsightController extends Controller
{
    public function metrics(Metrics $metrics): Response
    {
        return Inertia::render('metrics', ['metrics' => $metrics->summary()]);
    }

    public function evaluation(): Response
    {
        $read = function (string $file) {
            $path = base_path("evals/results/{$file}");

            return is_file($path) ? json_decode(file_get_contents($path), true) : null;
        };

        // Each column is one set of tickets scored at one point in the project's history.
        $columns = [
            ['label' => 'Run 1', 'detail' => 'First prompt', 'file' => 'history/v1-classification.json', 'unseen' => false],
            ['label' => 'Run 2', 'detail' => 'After fixes', 'file' => 'history/v2-classification.json', 'unseen' => false],
            ['label' => 'Run 3', 'detail' => 'Docs in sorting', 'file' => 'history/v3-classification.json', 'unseen' => false],
            ['label' => 'Final', 'detail' => 'Docs out', 'file' => 'classification.json', 'unseen' => false],
            ['label' => 'Unseen 1', 'detail' => 'Final', 'file' => 'holdout.json', 'unseen' => true],
            ['label' => 'Unseen 2', 'detail' => 'Final', 'file' => 'holdout2.json', 'unseen' => true],
        ];

        $history = collect($columns)->map(function ($c) use ($read) {
            $data = $read($c['file']);

            return $data ? [
                'label' => $c['label'],
                'detail' => $c['detail'],
                'unseen' => $c['unseen'],
                'size' => $data['dataset']['size'],
                'all_three' => collect($data['runs'])->mapWithKeys(fn ($r) => [$r['name'] => $r['accuracy']['all_three']]),
            ] : null;
        })->filter()->values();

        return Inertia::render('evaluation', [
            'classification' => $read('classification.json'),
            'history' => $history,
            'redaction' => $read('redaction.json'),
        ]);
    }

    public function howItWorks(): Response
    {
        return Inertia::render('how-it-works', [
            'models' => config('sift.models'),
            'pricing' => config('sift.pricing'),
            'limits' => config('sift.investigation'),
            'budget' => config('sift.budget'),
            'escalation' => config('sift.escalation'),
            'duplicates' => config('sift.duplicates'),
        ]);
    }
}
