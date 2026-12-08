<?php

namespace Tests;

use App\Models\Ticket;
use App\Triage\Llm\FakeLlmClient;
use App\Triage\Llm\LlmClient;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function seedDemo(): void
    {
        $this->seed(DemoSeeder::class);
    }

    protected function fakeLlm(bool $available = true): FakeLlmClient
    {
        $fake = new FakeLlmClient($available);
        $this->app->instance(LlmClient::class, $fake);

        return $fake;
    }

    protected function newTicket(string $title, string $body, array $extra = []): Ticket
    {
        return Ticket::create(['title' => $title, 'body' => $body, 'source' => 'test', 'status' => 'new', ...$extra]);
    }

    /** A valid first-tier answer, with overrides. */
    protected function classification(array $overrides = []): array
    {
        return [
            'category' => 'bug',
            'component' => 'bookings',
            'priority' => 'P3',
            'summary' => 'Member cannot cancel a booking from the app.',
            'confidence' => 0.86,
            'duplicate_of' => null,
            'duplicate_confidence' => 0,
            'needs_investigation' => false,
            'reasons' => ['Cancelling is a bookings feature.'],
            ...$overrides,
        ];
    }
}
