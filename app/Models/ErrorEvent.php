<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A grouped error from Larkspur's error tracker. Fictional, like the rest of Larkspur. */
class ErrorEvent extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['frames' => 'array', 'context' => 'array', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    /** The stack trace as an error tracker would print it. */
    public function stackText(): string
    {
        return collect($this->frames)->map(fn ($f) => "    at {$f['function']} ({$f['path']}:{$f['line']})")->prepend($this->title)->implode("\n");
    }
}
