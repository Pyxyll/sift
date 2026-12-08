<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Engineer extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'expertise' => 'array',
            'skills' => 'array',
            'on_leave' => 'boolean',
        ];
    }

    public function assigned(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assignee_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(EngineerNotification::class);
    }

    public function expertiseIn(?string $component): int
    {
        return (int) ($this->expertise[$component] ?? 0);
    }

    public function hasSkill(string $skill): bool
    {
        return in_array($skill, $this->skills ?? [], true);
    }
}
