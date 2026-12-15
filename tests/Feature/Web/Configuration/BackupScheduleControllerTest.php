<?php

use App\Actions\BackupSchedule\CreateBackupScheduleAction;
use App\Actions\BackupSchedule\UpdateBackupScheduleAction;
use App\Enums\Ability;
use App\Models\BackupSchedule;
use App\Models\DatabaseServer;
use App\Models\ScheduledRestore;
use App\Models\User;

function scheduleManager(): User
{
    return User::factory()->withAbilities([Ability::ManageBackupSettings->value])->create();
}

test('manage-backup-settings creates a schedule', function () {
    CreateBackupScheduleAction::shouldRun()->once()->with('Every 3 Hours', '0 */3 * * *', []);

    $this->actingAs(scheduleManager())
        ->post(route('backup-schedules.store'), ['name' => 'Every 3 Hours', 'expression' => '0 */3 * * *'])
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'success');
});

test('without manage-backup-settings, creating a schedule is forbidden', function () {
    $this->actingAs(User::factory()->withAllAbilitiesExcept(Ability::ManageBackupSettings->value)->create())
        ->post(route('backup-schedules.store'), ['name' => 'Every 3 Hours', 'expression' => '0 */3 * * *'])
        ->assertForbidden();
});

test('a schedule needs a unique name and a valid cron expression', function () {
    $this->actingAs(scheduleManager())
        ->post(route('backup-schedules.store'), ['name' => 'Daily', 'expression' => 'not valid'])
        ->assertSessionHasErrors(['name', 'expression']);
});

test('a schedule without a cron expression is manual only', function () {
    $this->actingAs(scheduleManager())
        ->post(route('backup-schedules.store'), ['name' => 'On Demand', 'expression' => ''])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(BackupSchedule::where('name', 'On Demand')->firstOrFail()->isManual())->toBeTrue();
});

test('manage-backup-settings edits a schedule, keeping its own name', function () {
    $schedule = BackupSchedule::factory()->create(['name' => 'Old Name', 'expression' => '0 1 * * *']);
    UpdateBackupScheduleAction::shouldRun()->once()->withArgs(fn (BackupSchedule $updated, string $name, string $expression, array $webhooks) => $updated->is($schedule)
        && $name === 'Old Name'
        && $expression === '0 6 * * *'
        && $webhooks === []);

    $this->actingAs(scheduleManager())
        ->put(route('backup-schedules.update', $schedule), ['name' => 'Old Name', 'expression' => '0 6 * * *'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();
});

test('without manage-backup-settings, editing a schedule is forbidden', function () {
    $schedule = BackupSchedule::factory()->create();

    $this->actingAs(User::factory()->withAllAbilitiesExcept(Ability::ManageBackupSettings->value)->create())
        ->put(route('backup-schedules.update', $schedule), ['name' => 'X', 'expression' => '0 6 * * *'])
        ->assertForbidden();
});

test('manage-backup-settings deletes an unused schedule', function () {
    $schedule = BackupSchedule::factory()->create();

    $this->actingAs(scheduleManager())
        ->delete(route('backup-schedules.destroy', $schedule))
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'success');

    $this->assertDatabaseMissing('backup_schedules', ['id' => $schedule->id]);
});

test('without manage-backup-settings, deleting a schedule is forbidden', function () {
    $schedule = BackupSchedule::factory()->create();

    $this->actingAs(User::factory()->withAllAbilitiesExcept(Ability::ManageBackupSettings->value)->create())
        ->delete(route('backup-schedules.destroy', $schedule))
        ->assertForbidden();
});

test('a schedule still in use is kept, with the reason', function (Closure $use, string $message) {
    $schedule = $use();

    $this->actingAs(scheduleManager())
        ->delete(route('backup-schedules.destroy', $schedule))
        ->assertInertiaFlash('toast.type', 'error')
        ->assertInertiaFlash('toast.message', $message);

    $this->assertDatabaseHas('backup_schedules', ['id' => $schedule->id]);
})->with([
    'by a server' => [fn () => DatabaseServer::factory()->create()->backups->first()->backupSchedule, 'Cannot delete a schedule that is in use by database servers.'],
    'by a scheduled restore' => [function () {
        $schedule = BackupSchedule::factory()->create();
        ScheduledRestore::factory()->create(['backup_schedule_id' => $schedule->id]);

        return $schedule;
    }, 'Cannot delete a schedule that is in use by scheduled restores.'],
]);

test('a schedule keeps the webhooks chosen for it', function () {
    $webhook = \App\Models\Webhook::factory()->events([\App\Enums\WebhookEvent::ScheduleFinished])->create();

    $this->actingAs(scheduleManager())
        ->post(route('backup-schedules.store'), [
            'name' => 'Sync Trigger',
            'expression' => '0 4 * * *',
            'webhooks' => [['id' => $webhook->id, 'events' => []]],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $schedule = BackupSchedule::where('name', 'Sync Trigger')->firstOrFail();
    expect($schedule->webhooks->pluck('id')->all())->toBe([$webhook->id]);

    $this->actingAs(scheduleManager())
        ->put(route('backup-schedules.update', $schedule), ['name' => 'Sync Trigger', 'expression' => '0 4 * * *', 'webhooks' => []])
        ->assertSessionHasNoErrors();

    expect($schedule->refresh()->webhooks)->toHaveCount(0);
});

test('a schedule keeps only the events a webhook was attached for', function () {
    $webhook = \App\Models\Webhook::factory()->events(\App\Enums\WebhookEvent::scheduleCases())->create();

    $this->actingAs(scheduleManager())
        ->post(route('backup-schedules.store'), [
            'name' => 'Only Finished',
            'expression' => '0 4 * * *',
            'webhooks' => [['id' => $webhook->id, 'events' => [\App\Enums\WebhookEvent::ScheduleFinished->value]]],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $schedule = BackupSchedule::where('name', 'Only Finished')->firstOrFail();

    expect($schedule->load('webhooks')->webhookAttachments())->toBe([[
        'id' => $webhook->id,
        'name' => $webhook->name,
        'events' => [\App\Enums\WebhookEvent::ScheduleFinished->value],
    ]]);

    // The list is the subset the schedule calls, not the whole subscription.
    expect($schedule->webhooks->first()->subscribedEvents())->toHaveCount(3);
});

test('a webhook cannot be attached for an event a backup over a schedule never fires', function () {
    $webhook = \App\Models\Webhook::factory()->create();

    $this->actingAs(scheduleManager())
        ->post(route('backup-schedules.store'), [
            'name' => 'Nope',
            'expression' => '0 4 * * *',
            'webhooks' => [['id' => $webhook->id, 'events' => [\App\Enums\WebhookEvent::BackupSuccess->value]]],
        ])
        ->assertSessionHasErrors('webhooks.0.events.0');

    expect(BackupSchedule::where('name', 'Nope')->exists())->toBeFalse();
});
