<?php

namespace App\Http\Controllers;

use App\Calls\CallLibrary;
use App\Calls\ElevenLabs;
use App\Models\PhoneCall;
use App\Models\Ticket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class CallsController extends Controller
{
    public function index(): Response
    {
        $calls = PhoneCall::with('ticket.assignee')->orderBy('id')->get();

        return Inertia::render('calls', [
            'calls' => $calls->map(fn (PhoneCall $c) => self::present($c))->values(),
            'live_transcription' => ElevenLabs::fromConfig()->isAvailable(),
        ]);
    }

    /** "Start call": the visitor has listened to the call; transcribe it, make the ticket, and show triage. */
    public function start(Request $request, PhoneCall $call, CallLibrary $library): RedirectResponse
    {
        if (config('sift.demo.enabled')) {
            $key = 'call-start:'.$request->ip();
            if (RateLimiter::tooManyAttempts($key, (int) config('sift.calls.starts_per_ip_per_hour'))) {
                return back()->withErrors(['call' => 'That\'s a lot of calls from one place. Try again in an hour.']);
            }
            RateLimiter::hit($key, 3600);
        }

        try {
            $ticket = $library->take($call, ElevenLabs::fromConfig());
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['call' => 'Scribe couldn\'t transcribe the call just now. Try again in a minute.']);
        }

        $request->session()->push('own_tickets', $ticket->id);

        return to_route('tickets.show', $ticket);
    }

    /**
     * One call as the pages show it. With a ticket, its transcript and
     * triage; without, the ticket imported with the demo backlog.
     */
    public static function present(PhoneCall $c, ?Ticket $t = null): array
    {
        $t ??= $c->ticket;
        $heard = $t?->call_transcript;
        $triaged = $t && $t->category !== null;

        return [
            'slug' => $c->slug,
            'title' => $c->title,
            'caller' => ['name' => $c->caller_name, 'about' => $c->caller_about],
            'audio_url' => $c->audio_url,
            'duration_seconds' => $c->duration_seconds,
            'word_error_rate' => $heard['word_error_rate'] ?? $c->word_error_rate,
            'turns' => $heard['turns'] ?? $c->turns,
            'roles' => $heard['roles'] ?? ($c->meta['roles'] ?? 'first_speaker'),
            'roles_match' => $heard['roles_match'] ?? ($c->meta['roles_match'] ?? null),
            'live' => (bool) ($heard['live'] ?? false),
            'script' => $c->script,
            'models' => $c->meta['models'] ?? null,
            'expect' => $c->expect,
            'why' => $c->meta['why'] ?? null,
            'ticket' => $t ? [
                'key' => $t->key,
                'title' => $t->title,
                'status' => $t->status,
                'tier' => $t->tier,
                'category' => $t->category,
                'component' => $t->component,
                'component_name' => $t->component ? config("sift.components.{$t->component}.name") : null,
                'priority' => $t->priority,
                'assignee' => $t->assignee ? ['name' => $t->assignee->name, 'color' => $t->assignee->color] : null,
            ] : null,
            'match' => $triaged ? [
                'category' => $t->category === $c->expect['category'],
                'component' => $t->component === $c->expect['component'],
                'priority' => $t->priority === $c->expect['priority'],
            ] : null,
        ];
    }
}
