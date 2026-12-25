<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A problem a tester reported on a failed task (SRS "Issue"). */
class Issue extends Model
{
    public const OPEN = 'open';

    public const IN_PROGRESS = 'in_progress';

    public const FIXED = 'fixed';

    public const CLOSED = 'closed';

    public const STATUSES = [self::OPEN, self::IN_PROGRESS, self::FIXED, self::CLOSED];

    protected $fillable = [
        'project_id', 'card_id', 'tester_id', 'project_access_id',
        'status', 'reason', 'description', 'internal_note', 'merged_into_id',
    ];

    protected $attributes = ['status' => self::OPEN];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class)->withTrashed(); // removed cards are hidden, not erased
    }

    public function tester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tester_id')->withTrashed();
    }

    public function access(): BelongsTo
    {
        return $this->belongsTo(ProjectAccess::class, 'project_access_id');
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    public function duplicates(): HasMany
    {
        return $this->hasMany(self::class, 'merged_into_id');
    }

    public function files(): MorphMany
    {
        return $this->morphMany(StoredFile::class, 'fileable');
    }
}
