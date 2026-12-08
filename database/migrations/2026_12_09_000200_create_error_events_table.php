<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Grouped errors from Larkspur's error tracker, with stack traces into its code. */
    public function up(): void
    {
        Schema::create('error_events', function (Blueprint $table) {
            $table->id();
            $table->string('key', 16)->unique();
            $table->string('component', 32)->index();
            // error or warning
            $table->string('level', 16);
            $table->string('title');
            $table->unsignedInteger('count');
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->jsonb('frames');
            $table->jsonb('context')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_events');
    }
};
