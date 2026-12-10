<?php

namespace App\Console\Commands;

use App\Calls\CallLibrary;
use Illuminate\Console\Command;

class ImportCalls extends Command
{
    protected $signature = 'sift:calls:import {--no-triage : create the tickets without triaging them}';

    protected $description = 'Turn generated support calls that are not on the board yet into tickets';

    public function handle(CallLibrary $library): int
    {
        $count = $library->import(triage: ! $this->option('no-triage') && config('sift.calls.triage_on_import'));
        $this->info($count === 0 ? 'No new calls.' : "Imported {$count} ".str('call')->plural($count).'.');

        return self::SUCCESS;
    }
}
