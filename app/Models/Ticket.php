<?php

namespace App\Models;

use App\Triage\Redaction\RedactionResult;
use App\Triage\Redaction\Redactor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Ticket extends Model
{
    public const OPEN_STATUSES = ['new', 'triaging', 'triaged', 'in_progress'];

    protected $guarded = ['search'];

    protected $hidden = ['search'];

    protected function casts(): array
    {
        return [
            'redactions' => 'array',
            'call_transcript' => 'array',
            'assignment' => 'array',
            'findings' => 'array',
            'review' => 'array',
            'needs_human' => 'boolean',
            'confidence' => 'float',
            'due_at' => 'datetime',
            'triaged_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Redact on every write, so no code path can hand the AI raw text.
        static::saving(function (Ticket $ticket) {
            if ($ticket->isDirty(['title', 'body', 'reporter_name']) || $ticket->body_redacted === null) {
                $ticket->applyRedaction();
            }
        });

        static::created(function (Ticket $ticket) {
            if (! $ticket->key) {
                $ticket->key = config('sift.org.ticket_prefix').'-'.(1000 + $ticket->id);
                $ticket->saveQuietly();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Engineer::class, 'assignee_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Engineer::class, 'reviewer_id');
    }

    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'duplicate_of_id');
    }

    public function duplicateSuggestion(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'duplicate_suggestion_id');
    }

    /** The support call this ticket was made from, if it came by phone. */
    public function phoneCall(): BelongsTo
    {
        return $this->belongsTo(PhoneCall::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(PipelineRun::class);
    }

    public function latestRun(): HasOne
    {
        return $this->hasOne(PipelineRun::class)->latestOfMany();
    }

    public function points(): int
    {
        return (int) config("sift.priorities.{$this->priority}.points", 1);
    }

    public function applyRedaction(): RedactionResult
    {
        $redactor = app(Redactor::class);
        $names = array_filter([$this->reporter_name]);
        $title = $redactor->redact($this->title, $names);
        $body = $redactor->redact($this->body, $names);

        $counts = $body->counts;
        foreach ($title->counts as $type => $n) {
            $counts[$type] = max($counts[$type] ?? 0, $n);
        }
        ksort($counts);

        $this->title_redacted = $title->text;
        $this->body_redacted = $body->text;
        $this->redactions = $counts;

        return new RedactionResult($body->text, $counts);
    }

    /** The title the AI may see. Never the raw one. */
    public function titleForAi(): string
    {
        return $this->title_redacted ?? '';
    }

    /** The body the AI may see. Never the raw one. */
    public function textForAi(): string
    {
        return $this->body_redacted ?? '';
    }
}
