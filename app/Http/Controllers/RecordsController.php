<?php

namespace App\Http\Controllers;

use App\Models\Change;
use App\Models\Doc;
use App\Models\Engineer;
use App\Models\Runbook;
use App\Models\ServiceSignal;
use App\Models\Ticket;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Everything the investigator's tools can read, on one page, so anyone can
 * check a citation against the record it points at.
 */
class RecordsController extends Controller
{
    private const SOURCES = ['payrail' => 'PayRail', 'google' => 'Google'];

    public function index(): Response
    {
        $components = config('sift.components');
        $name = fn (?string $key) => $key ? ($components[$key]['name'] ?? $key) : null;
        $people = Engineer::pluck('name', 'handle');

        return Inertia::render('records', [
            'about' => config('sift.org.about'),

            'components' => collect($components)->map(fn ($c, $key) => [
                'key' => $key,
                'name' => $c['name'],
                'description' => $c['description'],
            ])->values(),

            'health' => ServiceSignal::orderBy('id')->get()->map(fn (ServiceSignal $s) => [
                'component' => $s->component,
                'component_name' => $name($s->component),
                'status' => $s->status,
                'error_rate' => $s->error_rate,
                'p95_ms' => $s->p95_ms,
                'notes' => $s->notes,
                'measured_at' => $s->measured_at->toIso8601String(),
            ]),

            'changes' => Change::orderByDesc('happened_at')->get()->map(fn (Change $c) => [
                'ref' => $c->ref,
                'component' => $c->component,
                'component_name' => $name($c->component),
                'kind' => $c->kind,
                'summary' => $c->summary,
                'details' => $c->details,
                // Provider notices come from outside the team, so they keep their source name.
                'author' => $people[$c->author] ?? self::SOURCES[$c->author] ?? $c->author,
                'happened_at' => $c->happened_at->toIso8601String(),
            ]),

            'runbooks' => Runbook::orderBy('id')->get()->map(fn (Runbook $r) => [
                'component' => $r->component,
                'title' => $r->title,
                'body' => $r->body,
            ]),

            'docs' => [
                'total' => Doc::count(),
                'engineering' => Doc::where('section', 'engineering')->count(),
                'help' => Doc::where('section', 'help')->count(),
            ],

            'past' => [
                'total' => Ticket::where('source', 'seed')->count(),
                'resolved' => Ticket::where('source', 'seed')->whereIn('status', ['resolved', 'closed'])->count(),
            ],
        ]);
    }
}
