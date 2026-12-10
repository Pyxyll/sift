<?php

namespace App\Calls;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The three ElevenLabs calls Sift makes, all on a developer's machine:
 * list voices, turn a script into a two-voice call (Text to Dialogue),
 * and transcribe it with speakers separated (Scribe).
 */
class ElevenLabs
{
    public function __construct(
        private readonly ?string $key = null,
        private readonly ?string $baseUrl = null,
    ) {}

    public static function fromConfig(): self
    {
        return new self(config('services.elevenlabs.key'), config('services.elevenlabs.base_url'));
    }

    public function isAvailable(): bool
    {
        return filled($this->key);
    }

    /** @return list<array{voice_id: string, name: string, labels: array<string, string>, category: ?string}> */
    public function voices(): array
    {
        $voices = $this->http()->get('/v1/voices')->throw()->json('voices', []);

        return array_map(fn (array $v) => [
            'voice_id' => $v['voice_id'],
            'name' => $v['name'] ?? '',
            'labels' => $v['labels'] ?? [],
            'category' => $v['category'] ?? null,
        ], $voices);
    }

    /**
     * @param  list<array{text: string, voice_id: string}>  $inputs
     * @return string MP3 bytes
     */
    public function dialogue(array $inputs, string $model, string $format): string
    {
        $response = $this->http()
            ->timeout(180)
            ->withQueryParameters(['output_format' => $format])
            ->post('/v1/text-to-dialogue', ['inputs' => $inputs, 'model_id' => $model])
            ->throw();

        $audio = $response->body();
        if (strlen($audio) < 1000) {
            throw new RuntimeException('Text to Dialogue returned no audio.');
        }

        return $audio;
    }

    /**
     * Scribe's word list: text, start, end, type and speaker_id per word.
     *
     * @return array{text: string, words: list<array<string, mixed>>, language_code?: string}
     */
    public function transcribe(string $audio, string $model): array
    {
        return $this->http()
            ->timeout(180)
            ->attach('file', $audio, 'call.mp3', ['Content-Type' => 'audio/mpeg'])
            ->post('/v1/speech-to-text', [
                'model_id' => $model,
                'diarize' => 'true',
                // Scribe labels the speakers "agent" and "customer" itself.
                'detect_speaker_roles' => 'true',
                'num_speakers' => 2,
                'timestamps_granularity' => 'word',
                'tag_audio_events' => 'false',
            ])
            ->throw()
            ->json();
    }

    private function http(): PendingRequest
    {
        if (! $this->isAvailable()) {
            throw new RuntimeException('Set ELEVENLABS_API_KEY in .env to generate calls.');
        }

        return Http::baseUrl(rtrim($this->baseUrl ?: 'https://api.elevenlabs.io', '/'))
            ->withHeaders(['xi-api-key' => $this->key])
            ->acceptJson()
            ->retry(2, 2000, throw: false);
    }
}
