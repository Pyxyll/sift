<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        Schema::create('engineers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('handle')->unique();
            $table->string('title');
            // {component: level 1-3}
            $table->jsonb('expertise');
            // Extra skills that aren't components, e.g. "security".
            $table->jsonb('skills')->default('[]');
            $table->unsignedSmallInteger('capacity_points');
            $table->boolean('on_leave')->default(false);
            $table->string('color', 16);
            $table->timestamps();
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('key')->nullable()->unique();
            $table->string('title');
            $table->text('body');
            // What the AI is allowed to see: title and body with personal data replaced.
            $table->string('title_redacted')->nullable();
            $table->text('body_redacted')->nullable();
            $table->jsonb('redactions')->nullable();
            $table->string('reporter_name')->nullable();
            $table->string('reporter_email')->nullable();
            $table->string('source', 16)->default('form');
            $table->string('status', 24)->default('new')->index();
            $table->string('category', 24)->nullable();
            $table->string('component', 32)->nullable()->index();
            $table->string('priority', 4)->nullable();
            $table->text('summary')->nullable();
            $table->decimal('confidence', 4, 3)->nullable();
            $table->unsignedTinyInteger('tier')->default(0);
            $table->boolean('needs_human')->default(false);
            $table->string('needs_human_reason')->nullable();
            $table->foreignId('duplicate_of_id')->nullable()->constrained('tickets')->nullOnDelete();
            $table->foreignId('duplicate_suggestion_id')->nullable()->constrained('tickets')->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('engineers')->nullOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('engineers')->nullOnDelete();
            $table->jsonb('assignment')->nullable();
            $table->jsonb('findings')->nullable();
            $table->jsonb('review')->nullable();
            $table->text('resolution')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('triaged_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        // Full-text and trigram search for duplicate candidates and the
        // investigator's past-ticket search. Built from the redacted body.
        DB::statement(<<<'SQL'
            ALTER TABLE tickets ADD COLUMN search tsvector
            GENERATED ALWAYS AS (
                setweight(to_tsvector('english', coalesce(title_redacted, '')), 'A') ||
                setweight(to_tsvector('english', coalesce(body_redacted, '')), 'B') ||
                setweight(to_tsvector('english', coalesce(resolution, '')), 'C')
            ) STORED
        SQL);
        DB::statement('CREATE INDEX tickets_search_idx ON tickets USING GIN (search)');
        DB::statement('CREATE INDEX tickets_title_trgm_idx ON tickets USING GIN (title_redacted gin_trgm_ops)');

        Schema::create('ticket_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            // ai, human or system
            $table->string('actor_type', 8);
            // Model id for AI, engineer handle for people.
            $table->string('actor', 64);
            $table->string('action', 32);
            $table->string('field', 32)->nullable();
            $table->string('from_value')->nullable();
            $table->string('to_value')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['ticket_id', 'created_at']);
        });

        Schema::create('pipeline_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('running');
            // ai, or baseline when the API key is missing or the budget is spent.
            $table->string('mode', 16)->default('ai');
            $table->string('mode_reason')->nullable();
            $table->unsignedTinyInteger('tier_reached')->default(0);
            $table->decimal('cost_usd', 10, 6)->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        // Step-level log: every stage, model call and tool call.
        Schema::create('pipeline_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('pipeline_runs')->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('stage', 32);
            $table->string('model', 48)->nullable();
            $table->string('served_model', 48)->nullable();
            $table->string('status', 24);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->decimal('cost_usd', 10, 6)->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->jsonb('input')->nullable();
            $table->jsonb('output')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['stage', 'created_at']);
        });

        Schema::create('engineer_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('engineer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('message');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        // Fictional internal context the investigator can read.
        Schema::create('changes', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 16)->unique();
            $table->string('component', 32)->index();
            // deploy, config, provider, flag
            $table->string('kind', 16);
            $table->string('summary');
            $table->text('details');
            $table->string('author', 64);
            $table->timestamp('happened_at');
        });

        Schema::create('runbooks', function (Blueprint $table) {
            $table->id();
            $table->string('component', 32)->unique();
            $table->string('title');
            $table->text('body');
        });

        Schema::create('service_signals', function (Blueprint $table) {
            $table->id();
            $table->string('component', 32)->unique();
            // healthy, degraded, down
            $table->string('status', 16);
            $table->decimal('error_rate', 6, 3);
            $table->unsignedInteger('p95_ms');
            $table->text('notes')->nullable();
            $table->timestamp('measured_at');
        });
    }

    public function down(): void
    {
        foreach (['service_signals', 'runbooks', 'changes', 'engineer_notifications', 'pipeline_steps', 'pipeline_runs', 'ticket_events', 'tickets', 'engineers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
