<?php

namespace App\Http\Controllers;

use App\Http\Presenters\TicketPresenter;
use App\Jobs\TriageTicket;
use App\Models\Ticket;
use App\Models\TicketEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

class IntakeController extends Controller
{
    /** Starting points for visitors. Anything can be typed instead. */
    public const EXAMPLES = [
        ['label' => 'Login codes not arriving', 'title' => 'Members can\'t get their login code', 'body' => "Since yesterday a lot of our members say the code to log in never arrives on their phone. We're in Dublin and it seems to be everyone with an Irish number. Emails are fine. We had a queue at the front desk this morning because people couldn't book."],
        ['label' => 'Payout failed', 'title' => 'Payout failed again', 'body' => "This week's payout failed. The dashboard says E_PAYOUT_4002. We're a two-person studio in Kilkenny and need this for wages on Friday."],
        ['label' => 'Revenue looks wrong', 'title' => 'Revenue report is way down', 'body' => 'Our revenue report for November is about 15% lower than last month but our bookings are up. Has something changed or is the report broken?'],
        ['label' => 'Another studio\'s data', 'title' => 'I can see another studio\'s members', 'body' => "When I search the member list on the check-in screen, some names come up that aren't our members. I think they're from another studio. Is our data visible to them too?"],
        ['label' => 'A small typo', 'title' => 'Typo on the booking confirmation', 'body' => "Not urgent at all, but the booking confirmation email says 'See you at class class tomorrow'."],
    ];

    public function create(Request $request): Response
    {
        $presenter = new TicketPresenter($request->session()->get('own_tickets', []));
        $recent = Ticket::with(['assignee', 'duplicateOf'])->where('source', '<>', 'seed')->latest()->limit(8)->get();

        return Inertia::render('report', [
            'examples' => self::EXAMPLES,
            'recent' => $recent->map(fn ($t) => $presenter->row($t))->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:4', 'max:140'],
            'body' => ['required', 'string', 'min:10', 'max:4000'],
            'name' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:160'],
        ]);

        if (config('sift.demo.enabled')) {
            $key = 'intake:'.$request->ip();
            if (RateLimiter::tooManyAttempts($key, (int) config('sift.demo.intake_per_ip_per_hour'))) {
                return back()->withErrors(['title' => 'That\'s a lot of tickets from one place. Try again in an hour.']);
            }
            RateLimiter::hit($key, 3600);
        }

        $ticket = Ticket::create([
            'title' => $data['title'],
            'body' => $data['body'],
            'reporter_name' => $data['name'] ?? null,
            'reporter_email' => $data['email'] ?? null,
            'source' => 'form',
            'status' => 'new',
        ]);

        TicketEvent::create([
            'ticket_id' => $ticket->id, 'actor_type' => 'system', 'actor' => 'intake',
            'action' => 'created', 'note' => 'Reported through the form.',
        ]);

        $request->session()->push('own_tickets', $ticket->id);
        TriageTicket::dispatch($ticket->id);

        return to_route('tickets.show', $ticket);
    }
}
