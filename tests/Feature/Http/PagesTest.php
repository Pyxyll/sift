<?php

namespace Tests\Feature\Http;

use App\Jobs\TriageTicket;
use App\Models\Doc;
use App\Models\Engineer;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Triage\Pipeline\BudgetGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedDemo();
        $this->withoutVite();
    }

    public function test_every_page_renders(): void
    {
        foreach (['/' => 'report', '/board' => 'board', '/calls' => 'calls', '/team' => 'team', '/metrics' => 'metrics', '/evaluation' => 'evaluation', '/how-it-works' => 'how-it-works', '/records' => 'records', '/docs' => 'docs', '/docs/payments-service' => 'doc', '/code' => 'code', '/code/services/payments/src/payouts/batcher.ts' => 'code-file', '/code/changes/CHG-2150' => 'code-change', '/tickets/LRK-1001' => 'ticket'] as $url => $component) {
            $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component($component));
        }
    }

    public function test_records_page_lists_everything_the_investigator_can_read(): void
    {
        $this->get('/records')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('records')
            ->has('components', count(config('sift.components')))
            ->has('health', 9)
            ->has('changes', 15)
            ->has('runbooks', 9)
            ->where('changes.0.ref', 'CHG-2153')
            ->where('changes.0.author', 'Priya Natarajan')
            ->where('past.total', 34));
    }

    public function test_a_doc_page_renders_its_markdown_with_tables_and_strips_html(): void
    {
        Doc::where('slug', 'error-codes')->update(['body' => "| Code | Meaning |\n|---|---|\n| E_X | Test |\n\n<script>alert(1)</script>"]);

        $this->get('/docs/error-codes')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('doc')
            ->where('doc.html', fn ($html) => str_contains($html, '<table>') && ! str_contains($html, '<script>'))
            ->has('related'));
        $this->get('/docs/no-such-page')->assertNotFound();
    }

    public function test_a_ticket_shows_the_docs_closest_to_it(): void
    {
        $ticket = $this->newTicket('Payout says held', 'We changed our bank details on Friday and now the payout says held.');

        $this->get("/tickets/{$ticket->key}")->assertInertia(fn (Assert $page) => $page
            ->where('docs.seen_by_model', false)
            ->where('docs.items.0.slug', 'help-payout-held'));
    }

    public function test_code_pages_show_blame_and_diffs_and_refuse_anything_outside_the_repo(): void
    {
        $this->get('/code/services/payments/src/payouts/batcher.ts?lines=9')->assertInertia(fn (Assert $page) => $page
            ->where('highlight', [9, 9])
            ->where('blame', fn ($runs) => collect($runs)->pluck('ref')->contains('CHG-2150')));
        $this->get('/code/changes/CHG-2143')->assertInertia(fn (Assert $page) => $page
            ->where('change.files.1.path', 'services/integrations/src/webhooks/sign.ts')
            ->where('logged.summary', 'Webhook payloads include class location'));

        $this->get('/code/changes/CHG-2152')->assertNotFound();
        $this->get('/code/..%2F.env')->assertNotFound();
        $this->get('/code/no/such/file.ts')->assertNotFound();
    }

    public function test_a_web_container_without_the_key_still_shows_claude_on_when_the_worker_has_it(): void
    {
        $this->fakeLlm(available: false);

        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('ai.off_reason', fn ($r) => str_contains((string) $r, 'No API key')));

        config(['sift.ai_on_worker' => true]);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('ai.off_reason', null));
        $this->assertNotNull(app(BudgetGuard::class)->aiUnavailableReason(), 'The pipeline itself still needs the key.');
    }

    public function test_reporting_a_problem_queues_triage_and_shows_the_ticket(): void
    {
        Queue::fake();

        $response = $this->post('/tickets', ['title' => 'Cannot cancel a booking', 'body' => 'The cancel button does nothing on Thursday classes.', 'name' => 'Aine Fahy']);

        $ticket = Ticket::where('source', 'form')->sole();
        $response->assertRedirect("/tickets/{$ticket->key}");
        Queue::assertPushed(TriageTicket::class, fn ($job) => $job->ticketId === $ticket->id);
        $this->assertTrue(TicketEvent::where('ticket_id', $ticket->id)->where('action', 'created')->exists());
    }

    public function test_intake_is_rate_limited_per_visitor(): void
    {
        Queue::fake();
        config(['sift.demo.intake_per_ip_per_hour' => 2]);

        foreach (range(1, 3) as $i) {
            $response = $this->post('/tickets', ['title' => "Problem {$i}", 'body' => 'Something is broken here.']);
        }

        $response->assertSessionHasErrors('title');
        $this->assertSame(2, Ticket::where('source', 'form')->count());
    }

    public function test_only_the_reporter_sees_the_original_text(): void
    {
        Queue::fake();
        $this->post('/tickets', ['title' => 'Refund for Orla', 'body' => 'Please refund me, call 087 123 4567.', 'name' => 'Orla Daly']);
        $ticket = Ticket::where('source', 'form')->sole();

        $this->get("/tickets/{$ticket->key}")->assertInertia(fn (Assert $page) => $page
            ->where('ticket.showing_original', true)
            ->where('ticket.body', 'Please refund me, call 087 123 4567.'));

        // A different visitor, in a fresh session.
        $this->flushSession();
        $this->get("/tickets/{$ticket->key}")->assertInertia(fn (Assert $page) => $page
            ->where('ticket.showing_original', false)
            ->where('ticket.title', 'Refund for [NAME_1]')
            ->where('ticket.body', fn ($body) => ! str_contains($body, '087')));
    }

    public function test_engineer_actions_need_a_persona(): void
    {
        $this->post('/tickets/LRK-1001/accept')->assertSessionHas('flash');
        $this->assertNotSame('aoife', Ticket::where('key', 'LRK-1001')->first()->assignee->handle);
    }

    public function test_a_correction_is_logged_against_the_person_and_moves_the_due_time(): void
    {
        $priya = Engineer::where('handle', 'priya')->first();
        $ticket = Ticket::where('key', 'LRK-1005')->first();

        $this->withSession(['persona_id' => $priya->id])
            ->post("/tickets/{$ticket->key}/override", ['field' => 'priority', 'value' => 'P1'])
            ->assertSessionHas('flash');

        $ticket->refresh();
        $this->assertSame('P1', $ticket->priority);
        $this->assertTrue($ticket->due_at->equalTo($ticket->created_at->copy()->addHours(4)));
        $this->assertTrue(TicketEvent::where('ticket_id', $ticket->id)->where('actor_type', 'human')->where('actor', 'priya')
            ->where('field', 'priority')->where('from_value', 'P3')->where('to_value', 'P1')->exists());
    }

    public function test_overrides_only_accept_known_values(): void
    {
        $priya = Engineer::where('handle', 'priya')->first();

        $this->withSession(['persona_id' => $priya->id])
            ->post('/tickets/LRK-1005/override', ['field' => 'priority', 'value' => 'P0'])
            ->assertSessionHasErrors('value');
    }

    public function test_resolution_notes_are_redacted_before_saving(): void
    {
        $priya = Engineer::where('handle', 'priya')->first();

        $this->withSession(['persona_id' => $priya->id])
            ->post('/tickets/LRK-1005/resolve', ['resolution' => 'Called the owner on 087 765 4321, quota restored.']);

        $ticket = Ticket::where('key', 'LRK-1005')->first();
        $this->assertSame('resolved', $ticket->status);
        $this->assertStringNotContainsString('765 4321', $ticket->resolution);
    }

    public function test_putting_someone_on_leave_takes_them_out_of_assignment(): void
    {
        $priya = Engineer::where('handle', 'priya')->first();
        $hannah = Engineer::where('handle', 'hannah')->first();

        $this->withSession(['persona_id' => $priya->id])->post("/team/{$hannah->id}/leave");

        $this->assertTrue($hannah->fresh()->on_leave);
    }
}
