<?php

namespace App\Http\Controllers;

use App\Http\Presenters\TicketPresenter;
use App\Models\Doc;
use App\Models\EngineerNotification;
use App\Models\Ticket;
use App\Triage\Docs\DocSearch;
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
            'docs' => $this->relatedDocs($ticket),
            'call' => $ticket->phoneCall ? CallsController::present($ticket->phoneCall, $ticket) : null,
            'options' => [
                'categories' => collect(config('sift.categories'))->keys()->map(fn ($k) => ['key' => $k, 'name' => ucfirst(str_replace('_', ' ', $k))])->values(),
                'components' => collect(config('sift.components'))->map(fn ($c, $k) => ['key' => $k, 'name' => $c['name']])->values(),
                'priorities' => collect(config('sift.priorities'))->map(fn ($p, $k) => ['key' => $k, 'name' => "{$k} {$p['label']}"])->values(),
            ],
        ]);
    }

    /** The pages Haiku was given, if it was given any, or the closest matches now for the engineer. */
    private function relatedDocs(Ticket $ticket): array
    {
        $step = $ticket->latestRun?->steps->where('stage', 'classify')->whereNotNull('input')->last();
        $given = ($step?->input['docs'] ?? []) ?: null;

        $slugs = $given ?? array_column(app(DocSearch::class)->forTicket($ticket), 'slug');
        $docs = Doc::whereIn('slug', $slugs)->get()->sortBy(fn (Doc $d) => array_search($d->slug, $slugs));

        return [
            'seen_by_model' => $given !== null,
            'items' => $docs->map(fn (Doc $d) => ['slug' => $d->slug, 'title' => $d->title, 'section' => $d->section])->values()->all(),
        ];
    }
}
