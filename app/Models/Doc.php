<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A page from Larkspur's engineering wiki or help centre. Fictional, like the rest of Larkspur. */
class Doc extends Model
{
    public const SECTIONS = ['engineering' => 'Engineering wiki', 'help' => 'Help centre'];

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['search'];

    protected function casts(): array
    {
        return ['updated_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
