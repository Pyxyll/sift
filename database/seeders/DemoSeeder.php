<?php

namespace Database\Seeders;

use App\Models\Change;
use App\Models\Doc;
use App\Models\Engineer;
use App\Models\ErrorEvent;
use App\Models\Runbook;
use App\Models\ServiceSignal;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Triage\Code\LarkspurRepo;
use App\Triage\Docs\DocFiles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Resets the demo to the fictional Larkspur team and its backlog. */
class DemoSeeder extends Seeder
{
    public const TABLES = ['phone_calls', 'engineer_notifications', 'pipeline_steps', 'pipeline_runs', 'ticket_events', 'tickets', 'engineers', 'changes', 'runbooks', 'service_signals', 'docs', 'error_events'];

    public function run(): void
    {
        DB::statement('TRUNCATE '.implode(', ', self::TABLES).' RESTART IDENTITY CASCADE');

        $data = require __DIR__.'/data/larkspur.php';

        $engineers = [];
        foreach ($data['engineers'] as $row) {
            $engineers[$row['handle']] = Engineer::create($row);
        }

        foreach ($data['runbooks'] as $component => [$title, $body]) {
            Runbook::create(['component' => $component, 'title' => $title, 'body' => $body]);
        }

        foreach ($data['changes'] as $row) {
            Change::create([...collect($row)->except('at')->all(), 'happened_at' => $row['at']]);
        }

        foreach ($data['signals'] as $component => [$status, $errorRate, $p95, $notes]) {
            ServiceSignal::create([
                'component' => $component, 'status' => $status, 'error_rate' => $errorRate,
                'p95_ms' => $p95, 'notes' => $notes, 'measured_at' => now()->subMinutes(3),
            ]);
        }

        foreach ($data['errors'] as [$key, $component, $level, $title, $count, $firstHours, $lastMinutes, $frames, $context]) {
            ErrorEvent::create([
                'key' => $key, 'component' => $component, 'level' => $level, 'title' => $title, 'count' => $count,
                'first_seen_at' => now()->subMinutes($firstHours * 60), 'last_seen_at' => now()->subMinutes($lastMinutes),
                'frames' => array_map(fn ($f) => ['function' => $f[0], 'path' => $f[1], 'line' => self::lineOf($f[1], $f[2])], $frames),
                'context' => $context,
            ]);
        }

        app(LarkspurRepo::class)->ensureBuilt(force: ! app()->runningUnitTests());

        foreach (DocFiles::all() as $doc) {
            Doc::create([
                ...collect($doc)->except('updated_days_ago')->all(),
                'updated_at' => now()->subDays($doc['updated_days_ago'])->subMinutes(crc32($doc['slug']) % 600),
            ]);
        }

        foreach ($data['tickets'] as [$title, $body, $category, $component, $priority, $status, $assignee, $daysAgo, $resolution]) {
            $created = now()->subMinutes((int) round($daysAgo * 1440));
            $resolved = $status === 'resolved' ? $created->copy()->addHours(6 + (crc32($title) % 70)) : null;
            $sla = (int) config("sift.priorities.{$priority}.sla_hours");

            $ticket = new Ticket([
                'title' => $title,
                'body' => $body,
                'source' => 'seed',
                'status' => $status,
                'category' => $category,
                'component' => $component,
                'priority' => $priority,
                'summary' => $title,
                'confidence' => null,
                'assignee_id' => $assignee ? $engineers[$assignee]->id : null,
                'resolution' => $resolution,
                'due_at' => $status === 'new' ? null : $created->copy()->addHours($sla),
                'triaged_at' => $status === 'new' ? null : $created->copy()->addMinutes(2),
                'resolved_at' => $resolved,
            ]);
            $ticket->created_at = $created;
            $ticket->updated_at = $resolved ?? $created;
            $ticket->save();

            TicketEvent::create([
                'ticket_id' => $ticket->id, 'actor_type' => 'system', 'actor' => 'import',
                'action' => 'imported', 'created_at' => $created,
            ]);
        }

        // Larkspur's support line: generated calls become tickets and go through triage.
        app(\App\Calls\CallLibrary::class)->import(triage: config('sift.calls.triage_on_import') && ! app()->runningUnitTests());
    }

    /** The line in larkspur/code that contains a piece of code, so stack traces stay right when the code changes. */
    public static function lineOf(string $path, string $needle): int
    {
        foreach (file(LarkspurRepo::sourceDir()."/code/{$path}") as $i => $line) {
            if (str_contains($line, $needle)) {
                return $i + 1;
            }
        }

        throw new \RuntimeException("{$path} has no line containing: {$needle}");
    }
}
