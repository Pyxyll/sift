<?php

namespace App\Console\Commands;

use App\Models\Engineer;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;

class ResetDemo extends Command
{
    protected $signature = 'sift:reset-demo {--force : run even when demo mode is off} {--if-empty : only seed a fresh install}';

    protected $description = 'Reset the demo to the fictional Larkspur backlog';

    public function handle(): int
    {
        if ($this->option('if-empty')) {
            if (Engineer::exists()) {
                return self::SUCCESS;
            }
            (new DemoSeeder)->run();
            $this->info('Seeded a fresh install.');

            return self::SUCCESS;
        }

        if (! config('sift.demo.enabled') && ! $this->option('force')) {
            $this->warn('Demo mode is off. Use --force to reset anyway.');

            return self::FAILURE;
        }

        (new DemoSeeder)->run();
        $this->info('Demo data reset.');

        return self::SUCCESS;
    }
}
