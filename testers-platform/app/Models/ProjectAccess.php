<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * One attempt per tester, project and invitation.
 */
class ProjectAccess extends Model
{
    use HasFactory;

    public const NOT_STARTED = 'not_started';

    public const IN_PROGRESS = 'in_progress';

    public const FINISHED = 'finished';

    public const ENDED_EARLY = 'ended_early';

    protected $fillable = [
        'tester_id',
        'project_id',
        'invitation_id',
        'status',
        'started_at',
        'finished_at',
        'last_opened_at',
        'browser',
        'os',
        'device_type',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'last_opened_at' => 'datetime',
    ];

    public function tester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tester_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(Invitation::class);
    }

    public function responses(): HasMany
    {
        return $this->hasMany(TaskResponse::class);
    }

    public function hasStarted(): bool
    {
        return $this->status !== self::NOT_STARTED;
    }

    public function isFinished(): bool
    {
        return $this->status === self::FINISHED;
    }

    /** The tester's current attempt: the access from the link they opened last. Null counts as oldest. */
    public static function currentFor(int $testerId, int $projectId): ?self
    {
        return static::query()
            ->where('tester_id', $testerId)
            ->where('project_id', $projectId)
            ->orderByRaw('last_opened_at IS NULL')
            ->orderByDesc('last_opened_at')
            ->orderByDesc('id')
            ->first();
    }

    /** From many accesses, keep only the current attempt of each project. */
    public static function pickCurrent(Collection $accesses): Collection
    {
        return $accesses->groupBy('project_id')
            ->map(fn ($group) => $group->sortByDesc(fn ($a) => [$a->last_opened_at?->timestamp ?? 0, $a->id])->first())
            ->values();
    }
}
