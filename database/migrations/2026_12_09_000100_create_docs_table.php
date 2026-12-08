<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('docs', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 64)->unique();
            // engineering (the team's wiki) or help (the customer help centre)
            $table->string('section', 16)->index();
            $table->string('component', 32)->nullable()->index();
            $table->string('title');
            $table->string('summary', 300);
            $table->text('body');
            $table->timestamp('updated_at');
        });

        // Title counts most, then the summary, then the body.
        DB::statement(<<<'SQL'
            ALTER TABLE docs ADD COLUMN search tsvector GENERATED ALWAYS AS (
                setweight(to_tsvector('english', coalesce(title, '')), 'A') ||
                setweight(to_tsvector('english', coalesce(summary, '')), 'B') ||
                setweight(to_tsvector('english', coalesce(body, '')), 'C')
            ) STORED
        SQL);
        DB::statement('CREATE INDEX docs_search_idx ON docs USING GIN (search)');
    }

    public function down(): void
    {
        Schema::dropIfExists('docs');
    }
};
