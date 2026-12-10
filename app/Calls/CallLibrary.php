<?php

namespace App\Calls;

use App\Jobs\TriageTicket;
use App\Models\PhoneCall;
use App\Models\Ticket;
use App\Models\TicketEvent;
use RuntimeException;
use Throwable;

/**
 * Larkspur's support line. The scripts are written by hand with known
 * answers (category, part, priority), so the calls can be scored. Making a
 * call: ElevenLabs voices the script, Scribe transcribes the audio with the
 * speakers separated, and the result is saved next to the scripts.
 * Importing a call: code turns the transcript into a ticket, and the
 * normal triage pipeline takes it from there.
 */
class CallLibrary
{
    /** Text to Dialogue takes at most this many characters per request. */
    public const MAX_CHARACTERS = 2000;

    private readonly string $scriptsFile;

    private readonly string $generatedDir;

    private readonly string $audioDir;

    public function __construct(?string $scriptsFile = null, ?string $generatedDir = null, ?string $audioDir = null)
    {
        $this->scriptsFile = $scriptsFile ?? database_path('seeders/calls/scripts.php');
        $this->generatedDir = $generatedDir ?? database_path('seeders/calls/generated');
        $this->audioDir = $audioDir ?? public_path('call-audio');
    }

    /** @return list<array<string, mixed>> */
    public function scripts(): array
    {
        return require $this->scriptsFile;
    }

    /** @return list<array<string, mixed>> every call that has been generated, in script order */
    public function generated(): array
    {
        $calls = [];
        foreach ($this->scripts() as $script) {
            $file = "{$this->generatedDir}/{$script['slug']}.json";
            if (is_file($file)) {
                $calls[] = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            }
        }

        return $calls;
    }

    public function isGenerated(string $slug): bool
    {
        return is_file("{$this->generatedDir}/{$slug}.json") && is_file("{$this->audioDir}/{$slug}.mp3");
    }

    /** The script as one block of text, without the [audio tags], for the word error rate. */
    public static function scriptText(array $script): string
    {
        return implode(' ', array_map(fn ($line) => $line[1], $script['lines']));
    }

    public static function characters(array $script): int
    {
        return array_sum(array_map(fn ($line) => mb_strlen($line[1]), $script['lines']));
    }

    /** Voice the script, transcribe it, and save both. Returns the saved record. */
    public function generate(array $script, ElevenLabs $eleven): array
    {
        $chars = self::characters($script);
        if ($chars > self::MAX_CHARACTERS) {
            throw new RuntimeException("{$script['slug']} is {$chars} characters; Text to Dialogue takes ".self::MAX_CHARACTERS.'.');
        }
        foreach (['larkspur', 'caller'] as $role) {
            if (blank($script['voices'][$role] ?? null)) {
                throw new RuntimeException("{$script['slug']} has no {$role} voice.");
            }
        }

        $dialogueModel = config('sift.calls.dialogue_model');
        $transcribeModel = config('sift.calls.transcribe_model');

        $audio = $eleven->dialogue(
            array_map(fn ($line) => ['text' => $line[1], 'voice_id' => $script['voices'][$line[0]]], $script['lines']),
            $dialogueModel,
            config('sift.calls.output_format'),
        );
        $heard = $eleven->transcribe($audio, $transcribeModel);
        $transcript = Transcript::fromWords($heard['words'] ?? []);

        $record = [
            'slug' => $script['slug'],
            'title' => $script['title'],
            'caller' => $script['caller'],
            'expect' => $script['expect'],
            'why' => $script['why'] ?? null,
            'script' => $script['lines'],
            'voices' => $script['voices'],
            'models' => ['dialogue' => $dialogueModel, 'transcribe' => $transcribeModel],
            'characters' => $chars,
            'audio_url' => "/call-audio/{$script['slug']}.mp3",
            'duration_seconds' => $transcript->duration(),
            'turns' => $transcript->toArray(),
            'roles' => $transcript->roles,
            'roles_match' => $transcript->rolesMatch($script['lines']),
            'word_error_rate' => WordErrorRate::between(self::scriptText($script), $transcript->text()),
            'language' => $heard['language_code'] ?? null,
            'generated_at' => now()->toIso8601String(),
        ];

        @mkdir($this->audioDir, 0755, true);
        @mkdir($this->generatedDir, 0755, true);
        file_put_contents("{$this->audioDir}/{$script['slug']}.mp3", $audio);
        file_put_contents("{$this->generatedDir}/{$script['slug']}.json", json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");

        return $record;
    }

    /**
     * Turn every generated call that isn't on the board yet into a ticket,
     * using what Scribe heard when the call was made.
     */
    public function import(bool $triage): int
    {
        $imported = 0;
        foreach ($this->generated() as $call) {
            if (PhoneCall::where('slug', $call['slug'])->exists()) {
                continue;
            }

            $phoneCall = PhoneCall::create([
                'slug' => $call['slug'],
                'title' => $call['title'],
                'caller_name' => $call['caller']['name'] ?? null,
                'caller_about' => $call['caller']['about'] ?? null,
                'audio_url' => $call['audio_url'],
                'duration_seconds' => $call['duration_seconds'],
                'turns' => $call['turns'],
                'script' => $call['script'],
                'expect' => $call['expect'],
                'word_error_rate' => $call['word_error_rate'],
                'meta' => [
                    'models' => $call['models'],
                    'characters' => $call['characters'],
                    'why' => $call['why'] ?? null,
                    'roles' => $call['roles'] ?? 'first_speaker',
                    'roles_match' => $call['roles_match'] ?? null,
                    'generated_at' => $call['generated_at'],
                ],
            ]);
            $ticket = $this->ticketFrom($phoneCall, Transcript::fromArray($call['turns'], $call['roles'] ?? 'first_speaker'), [
                'live' => false,
                'word_error_rate' => $call['word_error_rate'],
                'roles_match' => $call['roles_match'] ?? null,
            ], 'Reported by phone. Code made this ticket from the call transcript.', $triage);
            $phoneCall->update(['ticket_id' => $ticket->id]);
            $imported++;
        }

        return $imported;
    }

    /**
     * Put a call through again, as the "Start call" button does. With an
     * ElevenLabs key Scribe transcribes the recording now; without one (the
     * live demo has none) the transcript from when the call was made is used,
     * and the ticket says so.
     */
    public function take(PhoneCall $call, ElevenLabs $eleven): Ticket
    {
        $audioFile = $this->audioDir.'/'.basename($call->audio_url);
        $why = 'This server has no ElevenLabs key';
        if ($eleven->isAvailable() && is_file($audioFile)) {
            try {
                $heard = $eleven->transcribe(file_get_contents($audioFile), config('sift.calls.transcribe_model'));
                $transcript = Transcript::fromWords($heard['words'] ?? []);

                return $this->ticketFrom($call, $transcript, [
                    'live' => true,
                    'word_error_rate' => WordErrorRate::between(self::scriptText(['lines' => $call->script]), $transcript->text()),
                    'roles_match' => $transcript->rolesMatch($call->script),
                ], 'Reported by phone. Scribe transcribed the call just now, and code made this ticket from the transcript.', true);
            } catch (Throwable $e) {
                // Out of credits, rate-limited or down: the call still gets through.
                report($e);
                $why = 'Scribe couldn\'t be reached just now';
            }
        }

        return $this->ticketFrom($call, Transcript::fromArray($call->turns, $call->meta['roles'] ?? 'first_speaker'), [
            'live' => false,
            'word_error_rate' => $call->word_error_rate,
            'roles_match' => $call->meta['roles_match'] ?? null,
        ], "Reported by phone. {$why}, so code used the transcript Scribe made when the call was generated.", true);
    }

    /**
     * The one way a call becomes a ticket: the same as the web form, with
     * redaction on save and then the triage job.
     */
    private function ticketFrom(PhoneCall $call, Transcript $transcript, array $how, string $note, bool $triage): Ticket
    {
        $ticket = Ticket::create([
            'title' => $transcript->ticketTitle(),
            'body' => $transcript->ticketBody(),
            'reporter_name' => $call->caller_name,
            'source' => 'phone',
            'status' => 'new',
            'phone_call_id' => $call->id,
            'call_transcript' => ['turns' => $transcript->toArray(), 'roles' => $transcript->roles, ...$how],
        ]);
        TicketEvent::create([
            'ticket_id' => $ticket->id, 'actor_type' => 'system', 'actor' => 'phone',
            'action' => 'created', 'note' => $note,
        ]);

        if ($triage) {
            TriageTicket::dispatch($ticket->id);
        }

        return $ticket;
    }
}
