<?php

namespace Tests\Feature\Calls;

use App\Calls\CallLibrary;
use App\Calls\ElevenLabs;
use App\Calls\Transcript;
use App\Calls\WordErrorRate;
use App\Jobs\TriageTicket;
use App\Models\PhoneCall;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class CallsTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/sift-calls-'.uniqid();
        File::ensureDirectoryExists("{$this->dir}/generated");
        File::ensureDirectoryExists("{$this->dir}/audio");
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function script(array $overrides = []): array
    {
        return array_merge([
            'slug' => 'payout',
            'title' => 'Payout failed',
            'caller' => ['name' => 'Siobhán', 'about' => 'Runs a studio in Kilkenny'],
            'voices' => ['larkspur' => 'rep-voice', 'caller' => 'caller-voice'],
            'expect' => ['category' => 'bug', 'component' => 'payments', 'priority' => 'P1'],
            'why' => 'A test call.',
            'lines' => [
                ['larkspur', 'Larkspur support, this is Ciara.'],
                ['caller', 'Hi. [sighs] Our weekly payout failed with E_PAYOUT_4002 and wages are due on Friday.'],
            ],
        ], $overrides);
    }

    private function library(array $scripts): CallLibrary
    {
        file_put_contents("{$this->dir}/scripts.php", '<?php return '.var_export($scripts, true).';');

        return new CallLibrary("{$this->dir}/scripts.php", "{$this->dir}/generated", "{$this->dir}/audio");
    }

    /** Scribe's answer for the test script: two speakers, words with timings. */
    private function scribeWords(string $callerText = 'Hi. Our weekly payout failed with E_PAYOUT_4002 and wages are due on Friday. My number is 085 123 4567.', array $ids = ['speaker_0', 'speaker_1']): array
    {
        $words = [];
        $t = 0.0;
        foreach ([[$ids[0], 'Larkspur support, this is Ciara.'], [$ids[1], $callerText]] as [$speaker, $text]) {
            foreach (explode(' ', $text) as $w) {
                $words[] = ['text' => $w, 'start' => $t, 'end' => $t + 0.3, 'type' => 'word', 'speaker_id' => $speaker];
                $words[] = ['text' => ' ', 'start' => $t + 0.3, 'end' => $t + 0.3, 'type' => 'spacing', 'speaker_id' => $speaker];
                $t += 0.35;
            }
        }

        return ['language_code' => 'eng', 'text' => '', 'words' => $words];
    }

    public function test_scribes_speaker_roles_decide_who_is_who(): void
    {
        // Scribe called the agent "agent" even though the customer spoke first here.
        $words = $this->scribeWords(ids: ['customer', 'agent'])['words'];
        $transcript = Transcript::fromWords($words);

        $this->assertSame('scribe', $transcript->roles);
        $this->assertSame(['caller', 'larkspur'], array_column($transcript->turns, 'speaker'));
        $this->assertFalse($transcript->rolesMatch([['larkspur', 'Hello'], ['caller', 'Hi']]));
    }

    public function test_without_roles_whoever_speaks_first_is_larkspur(): void
    {
        $transcript = Transcript::fromWords($this->scribeWords()['words']);

        $this->assertSame('first_speaker', $transcript->roles);
        $this->assertTrue($transcript->rolesMatch([['larkspur', 'Hello'], ['caller', 'Hi.'], ['caller', 'It broke.']]));
        $this->assertSame(['larkspur', 'caller'], array_column($transcript->turns, 'speaker'));
        $this->assertStringStartsWith("Larkspur: Larkspur support, this is Ciara.\n\nCaller: Hi. Our weekly payout", $transcript->ticketBody());
        $this->assertSame('Phone call: Our weekly payout failed with E_PAYOUT_4002 and wages are due on Friday', $transcript->ticketTitle());
        $this->assertGreaterThan(0, $transcript->duration());
    }

    public function test_the_title_skips_the_greeting_and_introduction(): void
    {
        $transcript = Transcript::fromArray([
            ['speaker' => 'larkspur', 'text' => 'Larkspur support, this is Ciara. How can I help?'],
            ['speaker' => 'caller', 'text' => "Hi, Kira. It's Siobhan. I run a small yoga studio in Kilkenny. Our weekly payout has failed again."],
            ['speaker' => 'caller', 'text' => 'It happened last week as well, and we only got paid when someone retried it.'],
        ]);
        $this->assertSame('Phone call: Our weekly payout has failed again', $transcript->ticketTitle());

        $justHello = Transcript::fromArray([['speaker' => 'caller', 'text' => "Hi, I'm Róisín. This is probably a silly question."], ['speaker' => 'caller', 'text' => 'Can a class repeat every week?']]);
        $this->assertSame('Phone call: Can a class repeat every week?', $justHello->ticketTitle());
    }

    public function test_word_error_rate_ignores_case_punctuation_and_audio_tags(): void
    {
        $this->assertSame(0.0, WordErrorRate::between('Hi. [sighs] It failed, again!', 'hi it failed again'));
        $this->assertSame(0.25, WordErrorRate::between('the payout failed again', 'the payment failed again'));
        $this->assertSame(0.5, WordErrorRate::between('the payout failed again', 'the payout'));
    }

    public function test_generating_voices_the_script_transcribes_it_and_saves_both(): void
    {
        Http::fake([
            '*/v1/text-to-dialogue*' => Http::response(str_repeat('ID3', 600), 200, ['Content-Type' => 'audio/mpeg']),
            '*/v1/speech-to-text' => Http::response($this->scribeWords()),
        ]);
        $library = $this->library([$this->script()]);

        $record = $library->generate($this->script(), new ElevenLabs('test-key', 'https://api.elevenlabs.test'));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/v1/text-to-dialogue')
            && $r->hasHeader('xi-api-key', 'test-key')
            && $r['model_id'] === config('sift.calls.dialogue_model')
            && $r['inputs'][0]['voice_id'] === 'rep-voice'
            && $r['inputs'][1]['voice_id'] === 'caller-voice'
            && str_contains($r['inputs'][1]['text'], '[sighs]'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/v1/speech-to-text') && str_contains($r->body(), 'detect_speaker_roles'));
        $this->assertFileExists("{$this->dir}/audio/payout.mp3");
        $this->assertFileExists("{$this->dir}/generated/payout.json");
        $this->assertSame('/call-audio/payout.mp3', $record['audio_url']);
        $this->assertCount(2, $record['turns']);
        // Scribe heard one sentence the script doesn't have, so the rate isn't zero.
        $this->assertGreaterThan(0, $record['word_error_rate']);
        $this->assertTrue($library->isGenerated('payout'));
    }

    public function test_generating_refuses_scripts_that_are_too_long_or_have_no_voice(): void
    {
        $eleven = new ElevenLabs('test-key');
        $library = $this->library([]);

        $this->expectException(RuntimeException::class);
        $library->generate($this->script(['voices' => ['larkspur' => 'rep-voice', 'caller' => '']]), $eleven);
    }

    public function test_generating_refuses_scripts_longer_than_text_to_dialogue_takes(): void
    {
        $this->expectExceptionMessage('Text to Dialogue takes 2000');
        $this->library([])->generate($this->script(['lines' => [['larkspur', str_repeat('a', 2001)]]]), new ElevenLabs('test-key'));
    }

    public function test_importing_makes_a_phone_ticket_and_queues_triage_once(): void
    {
        Queue::fake();
        Http::fake([
            '*/v1/text-to-dialogue*' => Http::response(str_repeat('ID3', 600)),
            '*/v1/speech-to-text' => Http::response($this->scribeWords()),
        ]);
        $library = $this->library([$this->script()]);
        $library->generate($this->script(), new ElevenLabs('test-key'));

        $this->assertSame(1, $library->import(triage: true));
        $this->assertSame(0, $library->import(triage: true));

        $ticket = Ticket::where('source', 'phone')->sole();
        $this->assertStringStartsWith('Phone call: ', $ticket->title);
        $this->assertStringContainsString('Caller: Hi.', $ticket->body);
        $this->assertStringNotContainsString('085 123 4567', $ticket->body_redacted, 'the phone number read out on the call is redacted before any model sees it');
        $this->assertSame('Siobhán', $ticket->reporter_name);
        $call = PhoneCall::where('slug', 'payout')->sole();
        $this->assertSame($ticket->id, $call->ticket_id);
        $this->assertSame($call->id, $ticket->phone_call_id);
        $this->assertFalse($ticket->call_transcript['live']);
        $this->assertTrue($ticket->events()->where('actor', 'phone')->exists());
        Queue::assertPushed(TriageTicket::class, 1);
    }

    public function test_calls_page_and_ticket_page_show_the_call(): void
    {
        $this->seedDemo();
        $this->withoutVite();
        Http::fake([
            '*/v1/text-to-dialogue*' => Http::response(str_repeat('ID3', 600)),
            '*/v1/speech-to-text' => Http::response($this->scribeWords()),
        ]);
        $library = $this->library([$this->script()]);
        $library->generate($this->script(), new ElevenLabs('test-key'));
        $library->import(triage: false);
        $key = PhoneCall::where('slug', 'payout')->sole()->ticket->key;

        $this->get('/calls')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('calls')
            ->where('calls', fn ($calls) => collect($calls)->contains(fn ($c) => $c['slug'] === 'payout' && $c['ticket']['key'] === $key)));
        $this->get("/tickets/{$key}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('ticket')
            ->where('call.slug', 'payout')
            ->where('call.expect.priority', 'P1'));
    }

    public function test_starting_a_call_transcribes_it_now_and_opens_the_new_ticket(): void
    {
        $this->seedDemo();
        Queue::fake();
        Http::fake([
            '*/v1/text-to-dialogue*' => Http::response(str_repeat('ID3', 600)),
            '*/v1/speech-to-text' => Http::response($this->scribeWords(ids: ['agent', 'customer'])),
        ]);
        $library = $this->library([$this->script()]);
        $library->generate($this->script(), new ElevenLabs('test-key'));
        $library->import(triage: false);
        $this->app->instance(CallLibrary::class, $library);
        config(['services.elevenlabs.key' => 'test-key']);

        $response = $this->post('/calls/payout/start');

        $ticket = Ticket::where('source', 'phone')->latest('id')->first();
        $response->assertRedirect("/tickets/{$ticket->key}");
        $this->assertTrue($ticket->call_transcript['live']);
        $this->assertSame('scribe', $ticket->call_transcript['roles']);
        $this->assertSame(2, Ticket::where('phone_call_id', PhoneCall::where('slug', 'payout')->value('id'))->count());
        $this->assertTrue($ticket->events()->where('note', 'like', '%transcribed the call just now%')->exists());
        Queue::assertPushed(TriageTicket::class, 1);
        Http::assertSentCount(3); // dialogue and Scribe when generating, Scribe again for the call
    }

    public function test_without_a_key_starting_a_call_uses_the_stored_transcript(): void
    {
        $this->seedDemo();
        Queue::fake();
        Http::fake([
            '*/v1/text-to-dialogue*' => Http::response(str_repeat('ID3', 600)),
            '*/v1/speech-to-text' => Http::response($this->scribeWords()),
        ]);
        $library = $this->library([$this->script()]);
        $library->generate($this->script(), new ElevenLabs('test-key'));
        $library->import(triage: false);
        $this->app->instance(CallLibrary::class, $library);
        config(['services.elevenlabs.key' => null]);

        $this->post('/calls/payout/start')->assertRedirect();

        $ticket = Ticket::where('source', 'phone')->latest('id')->first();
        $this->assertFalse($ticket->call_transcript['live']);
        $this->assertTrue($ticket->events()->where('note', 'like', '%no ElevenLabs key%')->exists());
        Queue::assertPushed(TriageTicket::class, 1);
        Http::assertSentCount(2); // only the generation
    }

    public function test_if_scribe_fails_the_call_still_gets_through_with_the_stored_transcript(): void
    {
        $this->seedDemo();
        Queue::fake();
        Http::fake([
            '*/v1/text-to-dialogue*' => Http::response(str_repeat('ID3', 600)),
            '*/v1/speech-to-text' => Http::sequence()->push($this->scribeWords())->push(['detail' => 'quota_exceeded'], 401),
        ]);
        $library = $this->library([$this->script()]);
        $library->generate($this->script(), new ElevenLabs('test-key'));
        $library->import(triage: false);
        $this->app->instance(CallLibrary::class, $library);
        config(['services.elevenlabs.key' => 'test-key']);

        $this->post('/calls/payout/start')->assertRedirect();

        $ticket = Ticket::where('source', 'phone')->latest('id')->first();
        $this->assertFalse($ticket->call_transcript['live']);
        $this->assertTrue($ticket->events()->where('note', 'like', '%couldn%t be reached%')->exists());
        Queue::assertPushed(TriageTicket::class, 1);
    }

    public function test_every_shipped_script_is_well_formed(): void
    {
        $scripts = (new CallLibrary)->scripts();
        $this->assertNotEmpty($scripts);
        $slugs = [];
        foreach ($scripts as $s) {
            $slugs[] = $s['slug'];
            $this->assertSame('larkspur', $s['lines'][0][0], "{$s['slug']} must open with Larkspur, because code decides who's who by who speaks first");
            $this->assertContains('caller', array_column($s['lines'], 0));
            $this->assertLessThanOrEqual(CallLibrary::MAX_CHARACTERS, CallLibrary::characters($s), $s['slug']);
            $this->assertArrayHasKey($s['expect']['category'], config('sift.categories'), $s['slug']);
            $this->assertArrayHasKey($s['expect']['component'], config('sift.components'), $s['slug']);
            $this->assertArrayHasKey($s['expect']['priority'], config('sift.priorities'), $s['slug']);
        }
        $this->assertSame($slugs, array_unique($slugs));
    }
}
