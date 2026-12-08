<?php

namespace App\Http\Controllers;

use App\Http\Presenters\TicketPresenter;
use App\Models\EngineerNotification;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TicketController extends Controller
{
    public function show(Request $request, Ticket $ticket): Response
    {
        $ticket->load(['assignee', 'reviewer', 'duplicateOf', 'duplicateSuggestion', 'events', 'latestRun.steps']);
        $presenter = new TicketPresenter($request->session()->get('own_tickets', []));

        if ($personaId = $request->session()->get('persona_id')) {
            EngineerNotification::where('engineer_id', $personaId)->where('ticket_id', $ticket->id)->whereNull('read_at')->update(['read_at' => now()]);
        }

        return Inertia::render('ticket', [
            'ticket' => $presenter->detail($ticket),
            'run' => $presenter->run($ticket->latestRun),
            'runs' => $ticket->runs()->count(),
            'events' => $presenter->events($ticket->events),
            'options' => [
                'categories' => collect(config('sift.categories'))->keys()->map(fn ($k) => ['key' => $k, 'name' => ucfirst(str_replace('_', ' ', $k))])->values(),
                'components' => collect(config('sift.components'))->map(fn ($c, $k) => ['key' => $k, 'name' => $c['name']])->values(),
                'priorities' => collect(config('sift.priorities'))->map(fn ($p, $k) => ['key' => $k, 'name' => "{$k} {$p['label']}"])->values(),
            ],
        ]);
    }
}
