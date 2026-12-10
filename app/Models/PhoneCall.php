<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A generated support call and the ticket it became. See App\Calls.
 */
class PhoneCall extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'turns' => 'array',
            'script' => 'array',
            'expect' => 'array',
            'meta' => 'array',
            'duration_seconds' => 'float',
            'word_error_rate' => 'float',
        ];
    }

    /** The ticket imported with the demo backlog. */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** Every ticket made from this call, the imported one included. */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }
}
