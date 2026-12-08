<?php

namespace Tests\Feature\Pipeline;

use App\Models\PipelineStep;
use App\Triage\Code\CodeRepo;
use App\Triage\Code\LarkspurRepo;
use App\Triage\Investigation\Investigator;
use App\Triage\Investigation\Tools\ReadDoc;
use App\Triage\Llm\FakeLlmClient;
use App\Triage\Llm\LlmRequest;
use App\Triage\Llm\Usage;
use App\Triage\Pipeline\TriagePipeline;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EscalationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedDemo();
    }

    private function payoutTicket()
    {
        return $this->newTicket('Payout failed again', 'Our weekly payout failed with E_PAYOUT_4002. We are a studio in Dublin.');
    }

    private function findings(array $overrides = []): array
    {
        return [
            'likely_cause' => 'CHG-2150 changed payout batching and EUR batches no longer match Irish payout accounts.',
            'evidence' => [
                ['source' => 'change', 'ref' => 'CHG-2150', 'note' => 'New payout batching deployed yesterday.'],
                ['source' => 'health', 'ref' => 'payments', 'note' => '212 EUR payouts failed with E_PAYOUT_4002.'],
            ],
            'suggested_next_steps' => ['Split payout batches by currency.', 'Re-run failed EUR payouts.'],
            'confidence' => 0.82,
            'needs_senior_review' => false,
            ...$overrides,
        ];
    }

    private function review(array $overrides = []): array
    {
        return [
            'verdict' => 'agree',
            'likely_cause' => 'Batching change mixes currencies, as in LRK-1018.',
            'suggested_next_steps' => ['Split batches by currency.', 'Re-run failed payouts.'],
            'confidence' => 0.88,
            'priority' => 'P1',
            'note_for_engineer' => 'Same failure as LRK-1018 after CHG-2150. Split batches by currency.',
            ...$overrides,
        ];
    }

    public function test_an_urgent_ticket_goes_through_all_three_tiers(): void
    {
        $fake = $this->fakeLlm()->push(
            FakeLlmClient::json($this->classification(['component' => 'payments', 'priority' => 'P1', 'needs_investigation' => true])),
            FakeLlmClient::toolCall('recent_changes', ['component' => 'payments', 'days' => 3]),
            FakeLlmClient::toolCall('service_health', ['component' => 'payments']),
            FakeLlmClient::toolCall('submit_findings', $this->findings()),
            FakeLlmClient::json($this->review(), 'claude-opus-5-5', new Usage(3000, 400)),
        );
        $ticket = $this->payoutTicket();

        $run = app(TriagePipeline::class)->run($ticket);
        $ticket->refresh();

        $this->assertSame(3, $run->tier_reached);
        $this->assertSame(['claude-haiku-5-5', 'claude-sonnet-5-5', 'claude-sonnet-5-5', 'claude-sonnet-5-5', 'claude-opus-5-5'],
            array_map(fn (LlmRequest $r) => $r->model, $fake->requests));
        $this->assertSame('submitted', $ticket->findings['status']);
        $this->assertCount(2, $ticket->findings['evidence']);
        $this->assertSame('agree', $ticket->review['verdict']);
        $this->assertFalse($ticket->needs_human);
        $this->assertSame('aoife', $ticket->assignee->handle, 'Urgent payments ticket goes to the payments lead.');

        // The tool results went back to the model as tool_result blocks.
        $second = $fake->requests[2]->messages;
        $this->assertSame('tool_result', end($second)['content'][0]['type']);
        $this->assertStringContainsString('CHG-2150', end($second)['content'][0]['content']);

        $stages = PipelineStep::where('run_id', $run->id)->orderBy('sequence')->pluck('stage')->all();
        $this->assertSame(['redact', 'candidates', 'baseline', 'classify', 'escalate', 'investigate', 'tool:recent_changes', 'investigate',
            'tool:service_health', 'investigate', 'tool:submit_findings', 'escalate', 'review', 'act'], $stages);
    }

    public function test_evidence_the_tools_never_returned_is_thrown_away(): void
    {
        $this->fakeLlm()->push(
            FakeLlmClient::json($this->classification(['component' => 'payments', 'priority' => 'P2'])),
            FakeLlmClient::toolCall('recent_changes', ['component' => 'payments', 'days' => 3]),
            FakeLlmClient::toolCall('submit_findings', $this->findings([
                'evidence' => [
                    ['source' => 'change', 'ref' => 'CHG-2150', 'note' => 'Real.'],
                    ['source' => 'change', 'ref' => 'CHG-9999', 'note' => 'Invented.'],
                    ['source' => 'ticket', 'ref' => 'LRK-1018', 'note' => 'Never searched for.'],
                ],
            ])),
            FakeLlmClient::json($this->review(['priority' => 'P2']), 'claude-opus-5-5'),
        );
        $ticket = $this->payoutTicket();

        app(TriagePipeline::class)->run($ticket);
        $ticket->refresh();

        $this->assertSame(['CHG-2150'], array_column($ticket->findings['evidence'], 'ref'));
        $this->assertSame(2, $ticket->findings['unsupported_evidence']);
        $this->assertNotNull($ticket->review, 'Unsupported evidence sends it to review.');
    }

    public function test_the_investigator_can_search_and_cite_the_docs(): void
    {
        $fake = $this->fakeLlm()->push(
            FakeLlmClient::json($this->classification(['category' => 'question', 'component' => 'payments', 'priority' => 'P2'])),
            FakeLlmClient::toolCall('search_docs', ['query' => 'payout held bank details', 'section' => 'help']),
            FakeLlmClient::toolCall('read_doc', ['slug' => 'help-payout-held']),
            FakeLlmClient::toolCall('submit_findings', $this->findings([
                'likely_cause' => 'Payouts are held for 72 hours after a bank detail change. Working as designed.',
                'evidence' => [
                    ['source' => 'doc', 'ref' => 'help-payout-held', 'note' => 'Explains the 72-hour hold.'],
                    ['source' => 'doc', 'ref' => 'payments-service', 'note' => 'Never read in this run.'],
                ],
            ])),
            FakeLlmClient::json($this->review(['priority' => 'P3']), 'claude-opus-5-5'),
        );
        $ticket = $this->newTicket('Payout says held', 'We changed our bank details on Friday and now the payout says held.');

        app(TriagePipeline::class)->run($ticket);
        $ticket->refresh();

        $this->assertSame(['help-payout-held'], array_column($ticket->findings['evidence'], 'ref'));
        $this->assertSame(1, $ticket->findings['unsupported_evidence']);
        $readResult = json_encode($fake->requests[3]->messages);
        $this->assertStringContainsString('paid automatically once the check finishes', $readResult, 'read_doc returned the page body.');
        $this->assertStringContainsString('Why is my payout on hold?', $fake->everythingSent());
    }

    public function test_the_investigator_can_follow_an_error_into_the_code(): void
    {
        $batcher = 'services/payments/src/payouts/batcher.ts';
        $line = DemoSeeder::lineOf($batcher, 'groupBy(due, (p) => p.studio.payoutSchedule)');
        $fake = $this->fakeLlm()->push(
            FakeLlmClient::json($this->classification(['component' => 'payments', 'priority' => 'P1', 'needs_investigation' => true])),
            FakeLlmClient::toolCall('recent_errors', ['component' => 'payments']),
            FakeLlmClient::toolCall('read_file', ['path' => $batcher, 'start_line' => null, 'end_line' => null]),
            FakeLlmClient::toolCall('blame', ['path' => $batcher, 'start_line' => $line, 'end_line' => $line]),
            FakeLlmClient::toolCall('submit_findings', $this->findings([
                'evidence' => [
                    ['source' => 'error', 'ref' => 'ERR-4120', 'note' => '212 EUR payouts rejected.'],
                    ['source' => 'code', 'ref' => "{$batcher}:{$line}", 'note' => 'Groups by schedule only.'],
                    ['source' => 'change', 'ref' => 'CHG-2150', 'note' => 'Blame: introduced yesterday.'],
                    ['source' => 'code', 'ref' => 'services/payments/src/charges.ts:10', 'note' => 'Never opened.'],
                ],
            ])),
            FakeLlmClient::json($this->review(), 'claude-opus-5-5'),
        );
        $ticket = $this->payoutTicket();

        app(TriagePipeline::class)->run($ticket);
        $ticket->refresh();

        $this->assertSame(['ERR-4120', "{$batcher}:{$line}", 'CHG-2150'], array_column($ticket->findings['evidence'], 'ref'));
        $this->assertSame(1, $ticket->findings['unsupported_evidence']);
        $reviewBrief = json_encode(end($fake->requests)->messages, JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString("Code {$batcher} lines {$line}-{$line} (last changed by CHG-2150)", $reviewBrief);
        $this->assertStringContainsString('LarkspurError: E_PAYOUT_4002', $reviewBrief);
    }

    public function test_a_tool_whose_backing_store_fails_becomes_a_tool_error_and_the_ticket_is_still_sorted(): void
    {
        // Point the code tools at a repository that can't be built, as if git were missing.
        $this->app->instance(LarkspurRepo::class, new class('/nonexistent/repo') extends LarkspurRepo
        {
            public function ensureBuilt(bool $force = false): void
            {
                throw new \RuntimeException('git: not found');
            }
        });
        $this->app->forgetInstance(CodeRepo::class);
        $this->app->forgetInstance(Investigator::class);

        $fake = $this->fakeLlm()->push(
            FakeLlmClient::json($this->classification(['component' => 'payments', 'priority' => 'P1', 'needs_investigation' => true])),
            FakeLlmClient::toolCall('read_file', ['path' => 'services/payments/src/payouts/batcher.ts', 'start_line' => null, 'end_line' => null]),
            FakeLlmClient::toolCall('submit_findings', $this->findings(['evidence' => [['source' => 'health', 'ref' => 'payments', 'note' => 'x']]])),
            FakeLlmClient::json($this->review(), 'claude-opus-5-5'),
        );
        $ticket = $this->payoutTicket();

        $run = app(TriagePipeline::class)->run($ticket);
        $ticket->refresh();

        $this->assertSame('done', $run->status);
        $this->assertSame(['payments', 'P1'], [$ticket->component, $ticket->priority]);
        $this->assertTrue(PipelineStep::where('run_id', $run->id)->where('stage', 'tool:read_file')->where('status', 'error')->exists());
        $this->assertStringContainsString('"isError":true', json_encode($fake->requests[2]->messages));
    }

    public function test_read_doc_rejects_a_bad_slug_and_reports_a_missing_page(): void
    {
        $tool = app(ReadDoc::class);

        $this->assertNotEmpty($tool->validate(['slug' => '../etc/passwd']));
        $this->assertSame([], $tool->validate(['slug' => 'no-such-page']));
        $this->assertSame([], $tool->run(['slug' => 'no-such-page'], $this->payoutTicket())['refs']);
    }

    public function test_the_loop_stops_at_the_turn_limit(): void
    {
        config(['sift.investigation.max_turns' => 3]);
        $fake = $this->fakeLlm()->push(
            FakeLlmClient::json($this->classification(['component' => 'payments', 'priority' => 'P2'])),
            FakeLlmClient::toolCall('search_past_tickets', ['query' => 'payout failed', 'component' => null]),
            FakeLlmClient::toolCall('search_past_tickets', ['query' => 'payout currency', 'component' => null]),
            FakeLlmClient::toolCall('search_past_tickets', ['query' => 'payout batching', 'component' => null]),
        );
        $ticket = $this->payoutTicket();

        $run = app(TriagePipeline::class)->run($ticket);
        $ticket->refresh();

        $this->assertSame('turn_limit', $ticket->findings['status']);
        $this->assertTrue($ticket->needs_human);
        $this->assertStringContainsString('stopped without findings', $ticket->needs_human_reason);
        $this->assertSame(0, $fake->remaining());
        // The model was told it had one turn left before its last turn.
        $last = $fake->requests[3]->messages;
        $this->assertStringContainsString('one turn left', json_encode(end($last)));
        $this->assertSame('turn_limit', PipelineStep::where('run_id', $run->id)->where('stage', 'investigate')->orderByDesc('sequence')->value('status'));
    }

    public function test_bad_tool_input_is_returned_as_an_error_and_the_loop_carries_on(): void
    {
        $fake = $this->fakeLlm()->push(
            FakeLlmClient::json($this->classification(['component' => 'payments', 'priority' => 'P2'])),
            FakeLlmClient::toolCall('recent_changes', ['component' => 'checkout', 'days' => 90]),
            FakeLlmClient::toolCall('recent_changes', ['component' => 'payments', 'days' => 3]),
            FakeLlmClient::toolCall('submit_findings', $this->findings()),
        );
        config(['sift.escalation.review_priorities' => []]);

        app(TriagePipeline::class)->run($this->payoutTicket());

        $messages = $fake->requests[2]->messages;
        $result = end($messages)['content'][0];
        $this->assertTrue($result['isError']);
        $this->assertStringContainsString('days must be a whole number from 1 to 14', $result['content']);
        $this->assertStringContainsString('component must be a known component', $result['content']);
    }

    public function test_a_refused_investigation_is_flagged_for_a_person(): void
    {
        $this->fakeLlm()->push(
            FakeLlmClient::json($this->classification(['category' => 'security', 'component' => 'auth', 'priority' => 'P1'])),
            FakeLlmClient::refusal(),
        );
        $ticket = $this->newTicket('XSS in the member profile', 'The bio field runs script tags on the studio dashboard.');

        app(TriagePipeline::class)->run($ticket);
        $ticket->refresh();

        $this->assertSame('refused', $ticket->findings['status']);
        $this->assertTrue($ticket->needs_human);
        $this->assertNull($ticket->review, 'Nothing to review.');
        $this->assertSame('priya', $ticket->assignee->handle, 'Security goes to someone who covers security and is not on leave.');
    }

    public function test_the_reviewer_can_raise_the_priority_and_it_is_logged(): void
    {
        $this->fakeLlm()->push(
            FakeLlmClient::json($this->classification(['component' => 'payments', 'priority' => 'P2'])),
            FakeLlmClient::toolCall('recent_changes', ['component' => 'payments', 'days' => 3]),
            FakeLlmClient::toolCall('submit_findings', $this->findings(['confidence' => 0.45])),
            FakeLlmClient::json($this->review(['priority' => 'P1', 'verdict' => 'revise']), 'claude-opus-5-5'),
        );
        $ticket = $this->payoutTicket();

        app(TriagePipeline::class)->run($ticket);
        $ticket->refresh();

        $this->assertSame('P1', $ticket->priority);
        $events = $ticket->events()->where('field', 'priority')->get(['actor', 'from_value', 'to_value'])->toArray();
        $this->assertSame([
            ['actor' => 'claude-haiku-5-5', 'from_value' => null, 'to_value' => 'P2'],
            ['actor' => 'claude-opus-5-5', 'from_value' => 'P2', 'to_value' => 'P1'],
        ], $events);
        $this->assertTrue($ticket->due_at->equalTo($ticket->created_at->copy()->addHours(4)));
    }

    public function test_the_ticket_budget_stops_the_investigation(): void
    {
        config(['sift.budget.ticket_usd' => 0.03]);
        $this->fakeLlm()->push(
            FakeLlmClient::json($this->classification(['component' => 'payments', 'priority' => 'P2'])),
        );
        $ticket = $this->payoutTicket();

        $run = app(TriagePipeline::class)->run($ticket);
        $ticket->refresh();

        $this->assertSame('budget', $ticket->findings['status']);
        $this->assertSame('budget_exhausted', PipelineStep::where('run_id', $run->id)->where('stage', 'investigate')->value('status'));
        $this->assertTrue($ticket->needs_human);
    }
}
