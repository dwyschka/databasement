<?php

use App\Actions\Backup\TriggerBackupAction;
use App\Actions\Restore\DispatchRestoreAction;
use App\Actions\Restore\TriggerRestoreAction;
use App\Actions\ScheduledRestore\RunScheduledRestoreAction;
use App\Enums\BackupDiscoveryState;
use App\Jobs\ProcessRestoreJob;
use App\Jobs\TakeFreshSnapshotForRestoreJob;
use App\Models\Restore;
use App\Models\ScheduledRestore;
use App\Models\Snapshot;
use App\Services\Backup\DTO\TriggerBackupResult;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => Queue::fake());

test('it restores the latest snapshot with the stored options', function () {
    $scheduledRestore = createScheduledRestore(['options' => ['force_database' => true]]);
    $snapshot = Snapshot::factory()->forServer($scheduledRestore->sourceServer)->create(['database_name' => 'app']);

    $result = RunScheduledRestoreAction::run($scheduledRestore);

    expect($result->restore->snapshot_id)->toBe($snapshot->id)
        ->and($result->restore->scheduled_restore_id)->toBe($scheduledRestore->id)
        ->and($result->restore->options)->toBe(['force_database' => true])
        ->and($scheduledRestore->fresh()->last_executed_at)->not->toBeNull()
        ->and($scheduledRestore->fresh()->last_skip_reason)->toBeNull();
    Queue::assertPushed(ProcessRestoreJob::class, 1);
});

test('a disabled scheduled restore runs and stays disabled', function () {
    $scheduledRestore = createScheduledRestore(['enabled' => false]);
    Snapshot::factory()->forServer($scheduledRestore->sourceServer)->create(['database_name' => 'app']);

    expect(RunScheduledRestoreAction::run($scheduledRestore)->restore)->not->toBeNull()
        ->and($scheduledRestore->fresh()->enabled)->toBeFalse();
});

test('it is skipped when no snapshot is eligible', function () {
    $scheduledRestore = createScheduledRestore();

    $result = RunScheduledRestoreAction::run($scheduledRestore);

    expect($result->skipReason)->toBe(ScheduledRestore::SKIP_NO_SNAPSHOT)
        ->and($scheduledRestore->fresh()->last_skip_reason)->toBe(ScheduledRestore::SKIP_NO_SNAPSHOT)
        ->and($scheduledRestore->fresh()->last_executed_at)->not->toBeNull();
    Queue::assertNothingPushed();
});

test('it is skipped while its previous restore is in flight', function () {
    $scheduledRestore = createScheduledRestore();
    $snapshot = Snapshot::factory()->forServer($scheduledRestore->sourceServer)->create(['database_name' => 'app']);
    Restore::factory()->withStatus('running')->create([
        'snapshot_id' => $snapshot->id,
        'target_server_id' => $scheduledRestore->target_server_id,
        'scheduled_restore_id' => $scheduledRestore->id,
    ]);

    $result = RunScheduledRestoreAction::run($scheduledRestore);

    expect($result->skipReason)->toBe(ScheduledRestore::SKIP_PREVIOUS_IN_FLIGHT);
    Queue::assertNothingPushed();
});

test('a completed previous restore does not block the next run', function () {
    $scheduledRestore = createScheduledRestore();
    $snapshot = Snapshot::factory()->forServer($scheduledRestore->sourceServer)->create(['database_name' => 'app']);
    Restore::factory()->create([
        'snapshot_id' => $snapshot->id,
        'target_server_id' => $scheduledRestore->target_server_id,
        'scheduled_restore_id' => $scheduledRestore->id,
    ]);

    expect(RunScheduledRestoreAction::run($scheduledRestore)->restore)->not->toBeNull();
    Queue::assertPushed(ProcessRestoreJob::class, 1);
});

test('a rejected restore is recorded as the reason the run was skipped', function () {
    $scheduledRestore = createScheduledRestore();
    Snapshot::factory()->forServer($scheduledRestore->sourceServer)->create(['database_name' => 'app']);
    TriggerRestoreAction::shouldRun()->andThrow(ValidationException::withMessages([
        'snapshot_id' => 'The target server runs through a remote agent, which cannot read snapshots stored on a local volume.',
    ]));

    expect(fn () => RunScheduledRestoreAction::run($scheduledRestore))->toThrow(ValidationException::class);

    expect($scheduledRestore->fresh())
        ->last_skip_reason->toBe('The target server runs through a remote agent, which cannot read snapshots stored on a local volume.')
        ->last_executed_at->not->toBeNull();
});

test('a restore that cannot be handed over is kept, so its failure stays visible', function () {
    $scheduledRestore = createScheduledRestore();
    Snapshot::factory()->forServer($scheduledRestore->sourceServer)->create(['database_name' => 'app']);
    DispatchRestoreAction::shouldRun()->andThrow(new RuntimeException('No agent payload.'));

    expect(fn () => RunScheduledRestoreAction::run($scheduledRestore))->toThrow(RuntimeException::class);

    expect(Restore::where('scheduled_restore_id', $scheduledRestore->id)->count())->toBe(1);
});

test('a run that asks for a fresh dump is handed to the worker', function () {
    $scheduledRestore = createScheduledRestore(['options' => ['fresh_snapshot' => true]]);

    $result = RunScheduledRestoreAction::run($scheduledRestore);

    expect($result->restore)->toBeNull()
        ->and($result->skipReason)->toBeNull();
    Queue::assertPushed(TakeFreshSnapshotForRestoreJob::class, 1);
    Queue::assertNotPushed(ProcessRestoreJob::class);
});

test('the worker dumps the source database first and restores that dump', function () {
    $scheduledRestore = createScheduledRestore(['options' => ['fresh_snapshot' => true]]);
    $fresh = Snapshot::factory()->forServer($scheduledRestore->sourceServer)->withFile()->create(['database_name' => 'app']);

    TriggerBackupAction::shouldRun()
        ->once()
        ->withArgs(fn ($backup, $userId, $method, $databaseNames, $synchronously) => $databaseNames === ['app'] && $synchronously === true)
        ->andReturn(new TriggerBackupResult([$fresh], BackupDiscoveryState::NotNeeded));

    $result = RunScheduledRestoreAction::run($scheduledRestore, takeFreshDump: true);

    expect($result->restore->snapshot_id)->toBe($fresh->id)
        ->and($result->restore->scheduled_restore_id)->toBe($scheduledRestore->id)
        ->and($scheduledRestore->fresh()->last_skip_reason)->toBeNull();
    Queue::assertPushed(ProcessRestoreJob::class, 1);
});

test('a fresh dump that did not come out skips the run with the reason', function () {
    $scheduledRestore = createScheduledRestore(['options' => ['fresh_snapshot' => true]]);
    $failed = Snapshot::factory()->forServer($scheduledRestore->sourceServer)->create(['database_name' => 'app']);
    $failed->job->update(['status' => 'failed']);

    TriggerBackupAction::shouldRun()->andReturn(new TriggerBackupResult([$failed], BackupDiscoveryState::NotNeeded));

    expect(fn () => RunScheduledRestoreAction::run($scheduledRestore, takeFreshDump: true))
        ->toThrow(ValidationException::class);

    expect($scheduledRestore->fresh()->last_skip_reason)->toContain('did not complete');
    Queue::assertNotPushed(ProcessRestoreJob::class);
});
