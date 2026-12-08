<?php

namespace App\Jobs;

use App\Models\Ticket;
use App\Triage\Pipeline\TriagePipeline;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class EscalateTicket implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public readonly int $ticketId) {}

    public function handle(TriagePipeline $pipeline): void
    {
        $ticket = Ticket::find($this->ticketId);
        if ($ticket) {
            $pipeline->escalate($ticket);
        }
    }
}
