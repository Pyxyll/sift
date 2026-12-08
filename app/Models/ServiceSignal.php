<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceSignal extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['error_rate' => 'float', 'measured_at' => 'datetime'];
    }
}
