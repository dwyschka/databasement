<?php

namespace App\Console\Commands;

use App\Actions\Backup\TriggerBackupAction;
use App\Enums\BackupDiscoveryState;
use App\Models\Backup;
use App\Models\BackupSchedule;
use App\Services\Webhooks\WebhookDispatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RunScheduledBackups extends Command
{
    protected $signature = 'backups:run {schedule : The backup schedule ID to run}';

    protected $description = 'Run scheduled backups for a given backup schedule';

    public function __construct(
        private readonly WebhookDispatcher $webhooks,
    ) {
        parent::__construct();
    }

    /**
     * A run fires the schedule's webhooks: started before the first backup is
     * triggered, finished once all of them were, and failed when the run itself
     * aborted.
     */
    public function handle(): int
    {
        $scheduleId = $this->argument('schedule');

        $schedule = BackupSchedule::find($scheduleId);

        if (! $schedule) {
            $this->error("Backup schedule not found: {$scheduleId}");

            return self::FAILURE;
        }

        $backups = Backup::with(['databaseServer', 'volumes', 'backupSchedule'])
            ->whereRelation('databaseServer', 'backups_enabled', true)
            ->where('backup_schedule_id', $schedule->id)
            ->get();

        if ($backups->isEmpty()) {
            $this->info("No backups configured for schedule: {$schedule->name}.");

            return self::SUCCESS;
        }

        $this->webhooks->scheduleStarted($schedule);

        $this->info("Dispatching {$backups->count()} backup(s) for schedule: {$schedule->name}...");

        $failedCount = 0;
        /** @var array<int, array{backup_id: string, server: array{id: string, name: string, database_type: string}, snapshot_ids: array<int, string>}> $runs */
        $runs = [];

        try {
            foreach ($backups as $backup) {
                try {
                    $runs[] = $this->dispatch($backup);
                } catch (\Throwable $e) {
                    $failedCount++;
                    Log::error("Failed to dispatch backup job for server [{$backup->databaseServer->name} / {$backup->getDisplayLabel()}]", [
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            $this->webhooks->scheduleFailed($schedule, $e->getMessage());

            throw $e;
        }

        $this->webhooks->scheduleFinished($schedule, $runs, $failedCount);

        if ($failedCount > 0) {
            $this->warn("Completed with {$failedCount} failed server(s).");
        } else {
            $this->info('All backup jobs dispatched successfully.');
        }

        return self::SUCCESS;
    }

    /**
     * Trigger one backup and describe it for the finished webhook.
     *
     * @return array{backup_id: string, server: array{id: string, name: string, database_type: string}, snapshot_ids: array<int, string>}
     */
    private function dispatch(Backup $backup): array
    {
        $server = $backup->databaseServer;
        $result = TriggerBackupAction::run($backup, method: 'scheduled');

        $run = [
            'backup_id' => $backup->id,
            'server' => [
                'id' => $server->id,
                'name' => $server->name,
                'database_type' => $server->database_type->value,
            ],
            'snapshot_ids' => array_map(fn ($snapshot) => $snapshot->id, $result->snapshots),
        ];

        if ($result->discovery === BackupDiscoveryState::Dispatched) {
            $this->line("  → Dispatched discovery for: {$server->name} [{$backup->getDisplayLabel()}] via agent");

            return $run;
        }

        if ($result->discovery === BackupDiscoveryState::AlreadyRunning) {
            $this->line("  → Skipped discovery for: {$server->name} [{$backup->getDisplayLabel()}] (already in-flight)");

            return [...$run, 'snapshot_ids' => []];
        }

        $count = count($result->snapshots);
        $via = $server->agent_id ? 'agent' : 'queue';
        $dbInfo = $count === 1 ? '1 database' : "{$count} databases";
        $this->line("  → Dispatched backup for: {$server->name} [{$backup->getDisplayLabel()}] ({$dbInfo}) via {$via}");

        return $run;
    }
}
