<?php

namespace App\Actions\Backup;

use App\Enums\AgentJobType;
use App\Jobs\ProcessBackupJob;
use App\Models\AgentJob;
use App\Models\Snapshot;
use App\Services\Agent\AgentJobPayloadBuilder;
use App\Services\Webhooks\WebhookDispatcher;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

class DispatchBackupAction
{
    use AsFake, AsObject;

    public function __construct(
        private AgentJobPayloadBuilder $payloadBuilder,
        private WebhookDispatcher $webhooks,
    ) {}

    /**
     * Hand a created snapshot to whatever can reach its server: the server's
     * remote agent, or the app's own queue.
     */
    public function handle(Snapshot $snapshot): void
    {
        $server = $snapshot->databaseServer;

        if ($server->agent_id === null) {
            ProcessBackupJob::dispatch($snapshot->id);
        } else {
            AgentJob::enqueue(AgentJobType::Backup, $server->id, $this->payloadBuilder->buildBackup($snapshot), [
                'snapshot_id' => $snapshot->id,
            ]);
        }

        $this->webhooks->backupStarted($snapshot);
    }

    /**
     * Take the dump here and now, on the worker that asked for it, and return
     * once it is done: a scheduled restore that hands its fresh dump to the
     * queue would have nothing to import.
     *
     * Only the app's own queue can be waited for, so an agent-backed server is
     * refused rather than restored from an older snapshot.
     *
     * @throws ValidationException When the server can only be reached by its agent
     */
    public function runNow(Snapshot $snapshot): void
    {
        $server = $snapshot->databaseServer;

        if ($server->agent_id !== null) {
            throw ValidationException::withMessages([
                'backup' => "A fresh dump cannot be waited for: {$server->name} is backed up by an agent.",
            ]);
        }

        $this->webhooks->backupStarted($snapshot);

        ProcessBackupJob::dispatchSync($snapshot->id);
    }
}
