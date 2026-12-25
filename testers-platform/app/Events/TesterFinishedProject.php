<?php

namespace App\Events;

use App\Models\ProjectAccess;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Dispatched after completion or early exit, once the answers are committed.
 */
class TesterFinishedProject
{
    use Dispatchable, SerializesModels;

    public const FINISHED = 'finished';

    public const ENDED_EARLY = 'ended_early';

    public function __construct(public ProjectAccess $access, public string $outcome = self::FINISHED) {}
}
