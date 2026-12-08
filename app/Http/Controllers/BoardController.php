<?php

namespace App\Http\Controllers;

use App\Http\Presenters\TicketPresenter;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BoardController extends Controller
{
    public const VIEWS = ['attention', 'open', 'mine', 'unassigned', 'resolved'];

    public function index(Request $request): Response
    {
        $view = in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : 'open';
        $component = array_key_exists((string) $request->query('component'), config('sift.components')) ? $request->query('component') : null;
        $personaId = $request->session()->get('persona_id');

        $base = Ticket::query()->with(['assignee', 'duplicateOf'])
            ->when($component, fn ($q) => $q->where('component', $component));

        $query = match ($view) {
            'attention' => (clone $base)->open()->where('needs_human', true),
            'mine' => (clone $base)->open()->where('assignee_id', $personaId ?? 0),
            'unassigned' => (clone $base)->open()->whereNull('assignee_id'),
            'resolved' => (clone $base)->whereIn('status', ['resolved', 'closed']),
            default => (clone $base)->open(),
        };

        $tickets = $query
            ->orderByRaw("CASE priority WHEN 'P1' THEN 1 WHEN 'P2' THEN 2 WHEN 'P3' THEN 3 WHEN 'P4' THEN 4 ELSE 5 END")
            ->orderByDesc('created_at')
            ->limit(200)
            ->get();

        $presenter = new TicketPresenter($request->session()->get('own_tickets', []));

        return Inertia::render('board', [
            'view' => $view,
            'component' => $component,
            'components' => collect(config('sift.components'))->map(fn ($c, $k) => ['key' => $k, 'name' => $c['name']])->values(),
            'counts' => [
                'attention' => (clone $base)->open()->where('needs_human', true)->count(),
                'open' => (clone $base)->open()->count(),
                'mine' => $personaId ? (clone $base)->open()->where('assignee_id', $personaId)->count() : 0,
                'unassigned' => (clone $base)->open()->whereNull('assignee_id')->count(),
                'resolved' => (clone $base)->whereIn('status', ['resolved', 'closed'])->count(),
            ],
            'tickets' => $tickets->map(fn ($t) => $presenter->row($t))->all(),
        ]);
    }
}
