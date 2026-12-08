<?php

namespace App\Http\Controllers;

use App\Models\Engineer;
use App\Models\Ticket;
use App\Triage\Assignment\WorkloadSnapshot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function index(WorkloadSnapshot $workload): Response
    {
        $points = $workload->openPoints();
        $open = Ticket::query()->open()->whereNotNull('assignee_id')->selectRaw('assignee_id, count(*) n')->groupBy('assignee_id')->pluck('n', 'assignee_id');

        return Inertia::render('team', [
            'engineers' => Engineer::orderBy('name')->get()->map(fn (Engineer $e) => [
                ...$e->only(['id', 'name', 'handle', 'title', 'color', 'on_leave', 'capacity_points', 'skills']),
                'expertise' => collect($e->expertise)->sortDesc()->map(fn ($level, $c) => ['key' => $c, 'name' => config("sift.components.{$c}.name", $c), 'level' => $level])->values(),
                'open_points' => $points[$e->id] ?? 0,
                'open_tickets' => (int) ($open[$e->id] ?? 0),
            ]),
        ]);
    }

    public function persona(Request $request): RedirectResponse
    {
        $data = $request->validate(['engineer_id' => ['nullable', 'exists:engineers,id']]);
        $request->session()->put('persona_id', $data['engineer_id'] ?? null);

        return back();
    }

    public function leave(Request $request, Engineer $engineer): RedirectResponse
    {
        if (! $request->session()->get('persona_id')) {
            return back()->with('flash', 'Choose who you are in the sidebar first.');
        }
        $engineer->update(['on_leave' => ! $engineer->on_leave]);

        return back()->with('flash', $engineer->on_leave ? "{$engineer->name} is on leave. New tickets will skip them." : "{$engineer->name} is back.");
    }
}
