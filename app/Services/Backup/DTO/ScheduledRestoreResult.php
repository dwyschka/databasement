<?php

namespace App\Services\Backup\DTO;

use App\Models\Restore;

readonly class ScheduledRestoreResult
{
    private function __construct(
        public ?Restore $restore,
        public ?string $skipReason,
    ) {}

    public static function dispatched(Restore $restore): self
    {
        return new self($restore, null);
    }

    /**
     * A run that was handed to the queue: it takes a fresh dump before it
     * restores, which no request or scheduler tick should wait for.
     */
    public static function queued(): self
    {
        return new self(null, null);
    }

    /**
     * @param  string  $reason  One of the ScheduledRestore::SKIP_* constants
     */
    public static function skipped(string $reason): self
    {
        return new self(null, $reason);
    }
}
