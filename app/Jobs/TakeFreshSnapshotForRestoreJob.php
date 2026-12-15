<?php

namespace App\Jobs;

use App\Actions\ScheduledRestore\RunScheduledRestoreAction;
use App\Models\ScheduledRestore;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;

/**
 * A scheduled restore that dumps its source first: the dump takes as long as it
 * takes, so no request and no scheduler tick waits for it. Once the run is
 * done — restored, or skipped with its reason recorded — this ends.
 */
class TakeFreshSnapshotForRestoreJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct(
        public string $scheduledRestoreId,
    ) {
        $this->onQueue('backups');
    }

    public function handle(): void
    {
        $scheduledRestore = ScheduledRestore::find($this->scheduledRestoreId);

        if ($scheduledRestore === null) {
            return;
        }

        try {
            // The run takes its fresh dump and restores it, in one go.
            RunScheduledRestoreAction::run($scheduledRestore, takeFreshDump: true);
        } catch (\Throwable $e) {
            Log::error("Failed to run scheduled restore [{$scheduledRestore->name}] from a fresh dump", [
                'error' => $e->getMessage(),
            ]);

            $scheduledRestore->forceFill([
                'last_executed_at' => now(),
                'last_skip_reason' => ScheduledRestore::SKIP_FRESH_SNAPSHOT_FAILED,
            ])->save();
        }
    }
}
