<?php

namespace Tests\Feature;

use App\Triage\Code\CodeRepo;
use App\Triage\Investigation\SubmitFindings;
use App\Triage\Investigation\Tools\Blame;
use App\Triage\Investigation\Tools\ReadFile;
use App\Triage\Investigation\Tools\RecentErrors;
use App\Triage\Investigation\Tools\SearchCode;
use App\Triage\Investigation\Tools\ShowChange;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CodeToolsTest extends TestCase
{
    use RefreshDatabase;

    private const BATCHER = 'services/payments/src/payouts/batcher.ts';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedDemo();
    }

    private function lineOf(string $path, string $needle): int
    {
        return DemoSeeder::lineOf($path, $needle);
    }

    public function test_blame_names_the_change_that_last_touched_a_line(): void
    {
        $line = $this->lineOf(self::BATCHER, 'groupBy(due, (p) => p.studio.payoutSchedule)');

        $out = app(Blame::class)->run(['path' => self::BATCHER, 'start_line' => $line, 'end_line' => $line], $this->newTicket('t', 'b'));

        $this->assertSame('CHG-2150', $out['result']['blame'][0]['change']);
        $this->assertSame('Aoife Brennan', $out['result']['blame'][0]['author']);
        $this->assertContains('change:CHG-2150', $out['refs']);
        $this->assertContains('code:'.self::BATCHER.":{$line}-{$line}", $out['refs']);
    }

    public function test_show_change_returns_the_real_diff_and_the_lines_it_touched(): void
    {
        $out = app(ShowChange::class)->run(['ref' => 'CHG-2143'], $this->newTicket('t', 'b'));

        $this->assertStringContainsString('Additive change', $out['result']['message']);
        $this->assertStringContainsString('> ROTATION_OVERLAP', $out['result']['diff']);
        $this->assertMatchesRegularExpression('/^-\s+\|\s+if \(secret\.previous && withinOverlap\(secret, now\)\)/m', $out['result']['diff']);
        $this->assertMatchesRegularExpression('/^\+\s*\d+\|\s+if \(.*> ROTATION_OVERLAP\)/m', $out['result']['diff']);
        $this->assertContains('change:CHG-2143', $out['refs']);
        $this->assertNotEmpty(array_filter($out['refs'], fn ($r) => str_starts_with($r, 'code:services/integrations/src/webhooks/sign.ts:')));
    }

    public function test_provider_notices_have_no_commit(): void
    {
        $out = app(ShowChange::class)->run(['ref' => 'CHG-2152'], $this->newTicket('t', 'b'));

        $this->assertSame([], $out['refs']);
        $this->assertStringContainsString('no commit', $out['result']['note']);
    }

    public function test_errors_come_with_stack_frames_on_real_lines(): void
    {
        $out = app(RecentErrors::class)->run(['component' => 'payments'], $this->newTicket('t', 'b'));
        $line = $this->lineOf('services/payments/src/payouts/run-payouts.ts', "return new LarkspurError('E_PAYOUT_4002'");

        $this->assertSame('ERR-4120', $out['result']['errors'][0]['key']);
        $this->assertStringContainsString("toError (services/payments/src/payouts/run-payouts.ts:{$line})", $out['result']['errors'][0]['stack']);
        $this->assertContains("code:services/payments/src/payouts/run-payouts.ts:{$line}", $out['refs']);
    }

    public function test_tool_input_cannot_leave_the_repository(): void
    {
        $this->assertNotEmpty(app(ReadFile::class)->validate(['path' => '../../.env', 'start_line' => null, 'end_line' => null]));
        $this->assertNotEmpty(app(ReadFile::class)->validate(['path' => '/etc/passwd', 'start_line' => null, 'end_line' => null]));
        $this->assertNotEmpty(app(SearchCode::class)->validate(['query' => 'x', 'path' => '../']));
        $this->assertNull(app(CodeRepo::class)->read('../.env'));

        // A query that looks like a git option is searched for as text, not run as an option.
        $out = app(SearchCode::class)->run(['query' => '--open-files-in-pager=touch /tmp/pwned', 'path' => null], $this->newTicket('t', 'b'));
        $this->assertSame('No matches.', $out['result']['note']);
        $this->assertFileDoesNotExist('/tmp/pwned');
    }

    public function test_read_file_caps_the_range_and_numbers_the_lines(): void
    {
        $out = app(ReadFile::class)->run(['path' => self::BATCHER, 'start_line' => 1, 'end_line' => 5000], $this->newTicket('t', 'b'));

        $this->assertStringStartsWith('   1| import { groupBy }', $out['result']['code']);
        $this->assertMatchesRegularExpression('#^code:services/payments/src/payouts/batcher.ts:1-\d+$#', $out['refs'][0]);
    }

    public function test_a_code_citation_must_sit_inside_lines_a_tool_showed(): void
    {
        $seen = ['code:'.self::BATCHER.':1-15', 'code:services/auth/src/two-factor.ts:28'];

        $this->assertTrue(SubmitFindings::codeWasSeen(self::BATCHER.':9', $seen));
        $this->assertTrue(SubmitFindings::codeWasSeen(self::BATCHER.':9-13', $seen));
        $this->assertTrue(SubmitFindings::codeWasSeen('services/auth/src/two-factor.ts:28', $seen));
        $this->assertFalse(SubmitFindings::codeWasSeen(self::BATCHER.':14-20', $seen), 'Runs past what was shown.');
        $this->assertFalse(SubmitFindings::codeWasSeen('services/auth/src/two-factor.ts:29', $seen));
        $this->assertFalse(SubmitFindings::codeWasSeen('services/payments/src/charges.ts:3', $seen), 'Never opened.');
        $this->assertFalse(SubmitFindings::codeWasSeen('not a ref', $seen));
    }
}
