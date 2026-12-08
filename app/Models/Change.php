<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A deploy, config change, feature flag or provider notice. Fictional context for the investigator. */
class Change extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['happened_at' => 'datetime'];
    }
}
