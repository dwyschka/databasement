<?php

use App\Actions\Backup\CompleteBackupAction;
use App\Actions\Backup\FailBackupAction;
use App\Actions\Restore\CompleteRestoreAction;
use App\Actions\Restore\FailRestoreAction;
use App\Enums\WebhookEvent;
use App\Jobs\SendWebhookJob;
use App\Models\Restore;
use App\Models\Webhook;
use Illuminate\Support\Facades\Queue;

test('completing a backup queues its webhooks for the backup success event', function () {
    Queue::fake();

    $webhook = Webhook::factory()->events([WebhookEvent::BackupSuccess])->create();
    $ignored = Webhook::factory()->events([WebhookEvent::RestoreFailed])->create();
    $server = createDatabaseServer(['database_names' => ['app']]);
    $backup = $server->backups->first();
    $backup->webhooks()->attach($webhook->id);

    $snapshot = pendingSnapshot($server);

    CompleteBackupAction::run($snapshot);

    Queue::assertPushed(SendWebhookJob::class, 1);
    Queue::assertPushed(SendWebhookJob::class, fn (SendWebhookJob $job) => $job->webhookId === $webhook->id
        && $job->event === WebhookEvent::BackupSuccess->value
        && $job->payload['database'] === $snapshot->database_name
        && $job->payload['snapshot']['id'] === $snapshot->id
        && $job->payload['backup']['id'] === $backup->id);
    Queue::assertNotPushed(SendWebhookJob::class, fn (SendWebhookJob $job) => $job->webhookId === $ignored->id);
});

test('failing a backup queues its webhooks for the backup failed event, not a disabled webhook', function () {
    Queue::fake();

    $webhook = Webhook::factory()->events([WebhookEvent::BackupFailed])->create();
    $disabled = Webhook::factory()->events([WebhookEvent::BackupFailed])->disabled()->create();
    $server = createDatabaseServer(['database_names' => ['app']]);
    $backup = $server->backups->first();
    $backup->webhooks()->attach([$webhook->id, $disabled->id]);

    FailBackupAction::run(pendingSnapshot($server), new RuntimeException('dump failed'));

    Queue::assertPushed(SendWebhookJob::class, 1);
    Queue::assertPushed(SendWebhookJob::class, fn (SendWebhookJob $job) => $job->webhookId === $webhook->id
        && $job->event === WebhookEvent::BackupFailed->value);
});

test('a restore calls the webhooks of the restore and of its scheduled restore', function () {
    Queue::fake();

    $onRestore = Webhook::factory()->events([WebhookEvent::RestoreSuccess])->create();
    $onSchedule = Webhook::factory()->events([WebhookEvent::RestoreSuccess])->create();

    $scheduledRestore = createScheduledRestore();
    $scheduledRestore->webhooks()->attach($onSchedule->id);

    $restore = restoreForScheduled($scheduledRestore);
    $restore->webhooks()->attach($onRestore->id);

    CompleteRestoreAction::run($restore);

    Queue::assertPushed(SendWebhookJob::class, 2);
    Queue::assertPushed(SendWebhookJob::class, fn (SendWebhookJob $job) => in_array($job->webhookId, [$onRestore->id, $onSchedule->id], true));
});

test('a failing restore is sent once, even to a webhook attached twice', function () {
    Queue::fake();

    $webhook = Webhook::factory()->events([WebhookEvent::RestoreFailed])->create();

    $scheduledRestore = createScheduledRestore();
    $scheduledRestore->webhooks()->attach($webhook->id);

    $restore = restoreForScheduled($scheduledRestore);
    $restore->webhooks()->attach($webhook->id);

    FailRestoreAction::run($restore, new RuntimeException('restore failed'));

    Queue::assertPushed(SendWebhookJob::class, 1);
});

/**
 * A restore that belongs to a scheduled restore, as its run creates it.
 */
function restoreForScheduled(\App\Models\ScheduledRestore $scheduledRestore): Restore
{
    return Restore::factory()->withStatus('running')->create([
        'snapshot_id' => \App\Models\Snapshot::factory()->forServer($scheduledRestore->sourceServer)->create()->id,
        'target_server_id' => $scheduledRestore->target_server_id,
        'schema_name' => 'restored_db',
        'scheduled_restore_id' => $scheduledRestore->id,
    ]);
}

test('starting a backup queues its webhooks once the run is handed off', function () {
    Queue::fake();

    $webhook = Webhook::factory()->events([WebhookEvent::BackupStarted])->create();
    $server = createDatabaseServer(['database_names' => ['app']]);
    $server->backups->first()->webhooks()->attach($webhook->id);

    $snapshot = pendingSnapshot($server);
    \App\Actions\Backup\DispatchBackupAction::run($snapshot);

    Queue::assertPushed(SendWebhookJob::class, fn (SendWebhookJob $job) => $job->webhookId === $webhook->id
        && $job->event === WebhookEvent::BackupStarted->value
        && $job->payload['snapshot']['id'] === $snapshot->id);
});

test('starting a restore queues the webhooks of the restore and of its schedule', function () {
    Queue::fake();

    $onRestore = Webhook::factory()->events([WebhookEvent::RestoreStarted])->create();
    $onSchedule = Webhook::factory()->events([WebhookEvent::RestoreStarted])->create();

    $scheduledRestore = createScheduledRestore();
    $scheduledRestore->webhooks()->attach($onSchedule->id);

    $restore = restoreForScheduled($scheduledRestore);
    $restore->webhooks()->attach($onRestore->id);
    $restore->job->update(['status' => \App\Enums\BackupJobStatus::Pending]);

    \App\Actions\Restore\DispatchRestoreAction::run($restore);

    Queue::assertPushed(SendWebhookJob::class, 2);
    Queue::assertPushed(SendWebhookJob::class, fn (SendWebhookJob $job) => $job->event === WebhookEvent::RestoreStarted->value
        && in_array($job->webhookId, [$onRestore->id, $onSchedule->id], true));
});

test('a schedule run fires its started and finished webhooks once, with what it triggered', function () {
    Queue::fake();

    $started = Webhook::factory()->events([WebhookEvent::ScheduleStarted])->create();
    $finished = Webhook::factory()->events([WebhookEvent::ScheduleFinished])->create();
    $ignored = Webhook::factory()->events([WebhookEvent::ScheduleFailed])->create();

    $server = createDatabaseServer(['database_names' => ['app']]);
    $backup = $server->backups->first();
    $schedule = $backup->backupSchedule;
    $schedule->webhooks()->attach([$started->id, $finished->id, $ignored->id]);

    $this->artisan('backups:run', ['schedule' => $schedule->id])->assertSuccessful();

    Queue::assertPushed(SendWebhookJob::class, 2);

    Queue::assertPushed(SendWebhookJob::class, fn (SendWebhookJob $job) => $job->webhookId === $started->id
        && $job->event === WebhookEvent::ScheduleStarted->value
        && $job->payload['schedule']['id'] === $schedule->id
        && $job->payload['backups'] === []);

    Queue::assertPushed(SendWebhookJob::class, fn (SendWebhookJob $job) => $job->webhookId === $finished->id
        && $job->event === WebhookEvent::ScheduleFinished->value
        && $job->payload['failed_backups'] === 0
        && $job->payload['backups'][0]['id'] === $backup->id
        && $job->payload['backups'][0]['server']['name'] === $server->name
        && count($job->payload['backups'][0]['snapshot_ids']) === 1);
});

test('a webhook attached for one schedule event only is not called for the others', function () {
    Queue::fake();

    $onlyFinished = Webhook::factory()->events(WebhookEvent::scheduleCases())->create();

    $server = createDatabaseServer(['database_names' => ['app']]);
    $schedule = $server->backups->first()->backupSchedule;
    $schedule->webhooks()->attach($onlyFinished->id, ['events' => [WebhookEvent::ScheduleFinished->value]]);

    $this->artisan('backups:run', ['schedule' => $schedule->id])->assertSuccessful();

    Queue::assertPushed(SendWebhookJob::class, 1);
    Queue::assertPushed(SendWebhookJob::class, fn (SendWebhookJob $job) => $job->webhookId === $onlyFinished->id
        && $job->event === WebhookEvent::ScheduleFinished->value);
});

test('a schedule without configured backups calls no webhook', function () {
    Queue::fake();

    $webhook = Webhook::factory()->events([WebhookEvent::ScheduleStarted])->create();
    $schedule = dailySchedule();
    $schedule->webhooks()->attach($webhook->id);

    $this->artisan('backups:run', ['schedule' => $schedule->id])->assertSuccessful();

    Queue::assertNotPushed(SendWebhookJob::class);
});
