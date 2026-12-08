<?php

namespace App\Http\Controllers;

use App\Jobs\EscalateTicket;
use App\Jobs\TriageTicket;
use App\Models\Engineer;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Triage\Redaction\Redactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

/**
 * What a person can do to a ticket. Every change is logged as a human
 * event, and changes to fields the AI set count as corrections on the
 * metrics page.
 */
class TicketActionController extends Controller
{
    public function accept(Request $request, Ticket $ticket): RedirectResponse
    {
        $me = $this->persona($request);
        if ($ticket->assignee_id !== $me->id) {
            $this->change($ticket, $me, 'assignee', $ticket->assignee?->handle, $me->handle, 'Took the ticket.');
            $ticket->assignee_id = $me->id;
        }
        $this->change($ticket, $me, 'status', $ticket->status, 'in_progress');
        $ticket->status = 'in_progress';
        $ticket->save();

        return back()->with('flash', "{$ticket->key} is yours.");
    }

    public function reassign(Request $request, Ticket $ticket): RedirectResponse
    {
        $me = $this->persona($request);
        $data = $request->validate([
            'engineer_id' => ['required', 'exists:engineers,id'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $to = Engineer::findOrFail($data['engineer_id']);
        if ($to->id !== $ticket->assignee_id) {
            $this->change($ticket, $me, 'assignee', $ticket->assignee?->handle, $to->handle, $this->clean($data['note'] ?? null));
            $ticket->update(['assignee_id' => $to->id]);
        }

        return back()->with('flash', "Reassigned to {$to->name}.");
    }

    public function override(Request $request, Ticket $ticket): RedirectResponse
    {
        $me = $this->persona($request);
        $data = $request->validate([
            'field' => ['required', Rule::in(['category', 'component', 'priority'])],
            'value' => ['required', 'string'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $allowed = array_keys(config(match ($data['field']) {
            'category' => 'sift.categories',
            'component' => 'sift.components',
            'priority' => 'sift.priorities',
        }));
        $request->validate(['value' => [Rule::in($allowed)]]);

        if ($ticket->{$data['field']} !== $data['value']) {
            $this->change($ticket, $me, $data['field'], $ticket->{$data['field']}, $data['value'], $this->clean($data['note'] ?? null));
            $ticket->{$data['field']} = $data['value'];
            if ($data['field'] === 'priority') {
                $ticket->due_at = $ticket->created_at->copy()->addHours((int) config("sift.priorities.{$data['value']}.sla_hours"));
            }
            $ticket->save();
        }

        return back()->with('flash', 'Saved. Corrections like this are counted on the metrics page.');
    }

    public function duplicate(Request $request, Ticket $ticket): RedirectResponse
    {
        $me = $this->persona($request);
        $data = $request->validate(['decision' => ['required', Rule::in(['confirm', 'reject'])]]);

        if ($data['decision'] === 'confirm' && $ticket->duplicate_suggestion_id) {
            $original = $ticket->duplicateSuggestion;
            $this->change($ticket, $me, 'duplicate_of', null, $original->key, 'Confirmed the suggested duplicate.');
            $ticket->update(['duplicate_of_id' => $original->id, 'duplicate_suggestion_id' => null]);
        } elseif ($data['decision'] === 'reject') {
            $was = $ticket->duplicateOf?->key ?? $ticket->duplicateSuggestion?->key;
            $this->change($ticket, $me, 'duplicate_of', $was, null, 'Not a duplicate.');
            $ticket->update(['duplicate_of_id' => null, 'duplicate_suggestion_id' => null]);
        }

        return back();
    }

    public function resolve(Request $request, Ticket $ticket): RedirectResponse
    {
        $me = $this->persona($request);
        $data = $request->validate(['resolution' => ['required', 'string', 'min:5', 'max:2000']]);

        $note = $this->clean($data['resolution']);
        $this->change($ticket, $me, 'status', $ticket->status, 'resolved', $note);
        $ticket->update(['status' => 'resolved', 'resolution' => $note, 'resolved_at' => now(), 'needs_human' => false]);

        return back()->with('flash', "{$ticket->key} resolved.");
    }

    public function clearFlag(Request $request, Ticket $ticket): RedirectResponse
    {
        $me = $this->persona($request);
        $this->event($ticket, $me, 'checked', note: 'Checked the AI\'s work and cleared the flag.');
        $ticket->update(['needs_human' => false]);

        return back();
    }

    public function retriage(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->persona($request);
        if (! $this->allowed($request, 'retriage')) {
            return back()->with('flash', 'That\'s a lot of re-runs. Try again in a few minutes.');
        }
        $ticket->update(['status' => 'new']);
        TriageTicket::dispatch($ticket->id);

        return back()->with('flash', 'Running triage again.');
    }

    public function investigate(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->persona($request);
        if (! $this->allowed($request, 'investigate')) {
            return back()->with('flash', 'That\'s a lot of investigations. Try again in a few minutes.');
        }
        $ticket->update(['status' => 'triaging']);
        EscalateTicket::dispatch($ticket->id);

        return back()->with('flash', 'Asked Sonnet to investigate.');
    }

    private function persona(Request $request): Engineer
    {
        return Engineer::findOrFail($request->session()->get('persona_id'));
    }

    private function allowed(Request $request, string $what): bool
    {
        $key = "{$what}:".$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return false;
        }
        RateLimiter::hit($key, 600);

        return true;
    }

    /** Free text from people is redacted too, because it can end up in the investigator's search results. */
    private function clean(?string $text): ?string
    {
        return $text === null ? null : app(Redactor::class)->redact($text)->text;
    }

    private function change(Ticket $ticket, Engineer $me, string $field, ?string $from, ?string $to, ?string $note = null): void
    {
        $this->event($ticket, $me, 'override', $field, $from, $to, $note);
    }

    private function event(Ticket $ticket, Engineer $me, string $action, ?string $field = null, ?string $from = null, ?string $to = null, ?string $note = null): void
    {
        TicketEvent::create([
            'ticket_id' => $ticket->id, 'actor_type' => 'human', 'actor' => $me->handle,
            'action' => $action, 'field' => $field, 'from_value' => $from, 'to_value' => $to, 'note' => $note,
        ]);
    }
}
