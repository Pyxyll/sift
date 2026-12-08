<?php

namespace App\Http\Controllers;

use App\Models\Change;
use App\Models\Doc;
use App\Models\Engineer;
use App\Models\ErrorEvent;
use App\Models\Runbook;
use App\Models\ServiceSignal;
use App\Models\Ticket;
use App\Triage\Code\CodeRepo;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Everything the investigator's tools can read, on one page, so anyone can
 * check a citation against the record it points at.
 */
class RecordsController extends Controller
{
    private const SOURCES = ['payrail' => 'PayRail', 'google' => 'Google'];

    public function index(CodeRepo $code): Response
    {
        $committed = array_filter(array_column($code->log(), 'ref'));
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
                'has_commit' => in_array($c->ref, $committed, true),
            ]),

            'errors' => ErrorEvent::orderByDesc('last_seen_at')->get()->map(fn (ErrorEvent $e) => [
                'key' => $e->key,
                'component_name' => $name($e->component),
                'level' => $e->level,
                'title' => $e->title,
                'count' => $e->count,
                'first_seen_at' => $e->first_seen_at->toIso8601String(),
                'last_seen_at' => $e->last_seen_at->toIso8601String(),
                'frames' => $e->frames,
                'context' => $e->context,
            ]),

            'code' => ['files' => count($code->files()), 'commits' => count($code->log())],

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
