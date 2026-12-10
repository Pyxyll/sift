<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A support call to Larkspur: the generated audio, what Scribe heard,
     * the script it came from, and the ticket code made from it.
     */
    public function up(): void
    {
        Schema::create('phone_calls', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->string('caller_name')->nullable();
            $table->string('caller_about')->nullable();
            $table->string('audio_url');
            $table->decimal('duration_seconds', 6, 1)->nullable();
            $table->jsonb('turns');
            $table->jsonb('script');
            $table->jsonb('expect');
            $table->decimal('word_error_rate', 5, 4)->nullable();
            $table->jsonb('meta')->nullable();
            $table->foreignId('ticket_id')->nullable()->constrained('tickets')->cascadeOnDelete();
            $table->timestamps();
        });

        // Every ticket made from a call: which call, and what was heard that time
        // (a call put through live is transcribed again, so it can differ).
        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('phone_call_id')->nullable()->after('source')->constrained('phone_calls')->nullOnDelete();
            $table->jsonb('call_transcript')->nullable()->after('phone_call_id');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('phone_call_id');
            $table->dropColumn('call_transcript');
        });
        Schema::dropIfExists('phone_calls');
    }
};
