<?php

namespace App\Actions\ScheduledRestore;

use App\Actions\Backup\TriggerBackupAction;
use App\Actions\Restore\TriggerRestoreAction;
use App\Jobs\TakeFreshSnapshotForRestoreJob;
use App\Models\Backup;
use App\Models\BackupJob;
use App\Models\Restore;
use App\Models\ScheduledRestore;
use App\Models\Snapshot;
use App\Services\Backup\DTO\RestoreOptions;
use App\Services\Backup\DTO\ScheduledRestoreResult;
use App\Services\Backup\LatestSnapshotResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

class RunScheduledRestoreAction
{
    use AsFake, AsObject;

    public function __construct(
        private LatestSnapshotResolver $resolver,
    ) {}

    /**
     * Run one scheduled restore, on demand or from the scheduler.
     *
     * The `enabled` flag governs scheduling only: bootstrap/app.php (withSchedule) registers
     * enabled flows with the scheduler and re-reads that list every tick, so a
     * disabled flow never fires on its own. Running one here is always a
     * deliberate act, and leaves it disabled.
     *
     * A run whose restore is rejected (say, a snapshot its target's agent
     * cannot read) is recorded with the rejection as its skip reason, so a
     * scheduled run does not fail unseen. Runs of one scheduled restore are
     * serialized on its row, so two of them never both start a restore.
     *
     * A run that asks for a fresh dump is handed to the queue: the dump takes
     * as long as it takes, which no request waits for. The job calls back in
     * with $takeFreshDump, takes the dump on its own worker and restores it.
     *
     * @throws ValidationException When the restore is rejected
     */
    public function handle(ScheduledRestore $scheduledRestore, bool $takeFreshDump = false): ScheduledRestoreResult
    {
        $scheduledRestore->loadMissing('targetServer');
        $options = RestoreOptions::fromArray($scheduledRestore->options ?? []);

        if ($options->freshSnapshot && ! $takeFreshDump) {
            TakeFreshSnapshotForRestoreJob::dispatch($scheduledRestore->id);

            return ScheduledRestoreResult::queued();
        }

        $fresh = null;

        try {
            if ($options->freshSnapshot && ! $this->hasInflightRestore($scheduledRestore)) {
                // Outside the transaction: it talks to the source server and
                // writes a whole dump before the restore is created.
                $fresh = $this->takeFreshSnapshot($scheduledRestore);
            }

            $result = DB::transaction(function () use ($scheduledRestore, $options, $fresh): ScheduledRestoreResult {
                ScheduledRestore::query()->whereKey($scheduledRestore->id)->lockForUpdate()->first();

                if ($this->hasInflightRestore($scheduledRestore)) {
                    return ScheduledRestoreResult::skipped(ScheduledRestore::SKIP_PREVIOUS_IN_FLIGHT);
                }

                $snapshot = $fresh ?? $this->resolver->resolve($scheduledRestore);

                if (! $snapshot) {
                    return ScheduledRestoreResult::skipped(ScheduledRestore::SKIP_NO_SNAPSHOT);
                }

                return ScheduledRestoreResult::dispatched(TriggerRestoreAction::run(
                    snapshot: $snapshot,
                    targetServer: $scheduledRestore->targetServer,
                    schemaName: $scheduledRestore->schema_name,
                    options: $options,
                    scheduledRestoreId: $scheduledRestore->id,
                ));
            });
        } catch (ValidationException $e) {
            $this->markSkipped($scheduledRestore, Str::limit(collect($e->errors())->flatten()->implode(' '), 255, ''));

            throw $e;
        }

        $scheduledRestore->forceFill([
            'last_executed_at' => now(),
            'last_skip_reason' => $result->skipReason,
        ])->save();

        return $result;
    }

    /**
     * Dump the source database here and now, and hand back the snapshot the
     * restore imports.
     *
     * @throws ValidationException When no backup configuration covers the database, or the dump does not come out
     */
    private function takeFreshSnapshot(ScheduledRestore $scheduledRestore): Snapshot
    {
        $databaseName = (string) $scheduledRestore->source_database_name;
        $rejection = null;

        $backups = Backup::with('databaseServer')
            ->where('database_server_id', $scheduledRestore->source_server_id)
            ->get();

        foreach ($backups as $backup) {
            try {
                $result = TriggerBackupAction::run(
                    $backup,
                    method: 'scheduled',
                    databaseNames: [$databaseName],
                    synchronously: true,
                );
            } catch (ValidationException $e) {
                // The database is outside this configuration's scope: try the server's next one.
                $rejection = $e;

                continue;
            }

            $snapshot = collect($result->snapshots)
                ->first(fn (Snapshot $snapshot): bool => $snapshot->database_name === $databaseName);

            $fresh = $snapshot && Snapshot::query()->completed()->fileExists()->whereKey($snapshot->id)->exists()
                ? $snapshot
                : null;

            if ($fresh !== null) {
                return $fresh;
            }

            throw ValidationException::withMessages([
                'backup' => "The fresh dump of {$databaseName} did not complete, so there is nothing to restore.",
            ]);
        }

        throw $rejection ?? ValidationException::withMessages([
            'backup' => "No backup configuration of the source server covers {$databaseName}.",
        ]);
    }

    private function hasInflightRestore(ScheduledRestore $scheduledRestore): bool
    {
        return Restore::query()
            ->where('scheduled_restore_id', $scheduledRestore->id)
            ->whereHas('job', function (Builder $q) {
                /** @var Builder<BackupJob> $q */
                $q->inProgress();
            })
            ->exists();
    }

    private function markSkipped(ScheduledRestore $scheduledRestore, string $reason): ScheduledRestoreResult
    {
        $scheduledRestore->forceFill([
            'last_executed_at' => now(),
            'last_skip_reason' => $reason,
        ])->save();

        return ScheduledRestoreResult::skipped($reason);
    }
}
