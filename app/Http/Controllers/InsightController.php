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

        return Inertia::render('evaluation', [
            'classification' => $read('classification.json'),
            'first_run' => $read('history/v1-classification.json'),
            'holdout' => $read('holdout.json'),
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
