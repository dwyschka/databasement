<?php

use App\Models\BackupSchedule;
use Illuminate\Support\Facades\Artisan;

/**
 * The commands the scheduler registers, as `schedule:list` reports them.
 */
function scheduledCommandsOutput(): string
{
    Artisan::call('schedule:list');

    return Artisan::output();
}

test('a schedule without an expression is not registered with the scheduler', function () {
    // The "Never" schedule the migration seeds is manual only.
    $manual = BackupSchedule::where('name', 'Never')->firstOrFail();
    $scheduled = dailySchedule();

    $output = scheduledCommandsOutput();

    expect($output)->toContain("backups:run '{$scheduled->id}'")
        ->not->toContain("backups:run '{$manual->id}'");
});

test('a scheduled restore on a manual-only schedule is not registered with the scheduler', function () {
    $manual = BackupSchedule::where('name', 'Never')->firstOrFail();
    $scheduledRestore = createScheduledRestore(['backup_schedule_id' => $manual->id, 'enabled' => true]);

    expect(scheduledCommandsOutput())->not->toContain("restores:run '{$scheduledRestore->id}'");
});

test('a scheduled restore on a cron schedule is registered with the scheduler', function () {
    $scheduledRestore = createScheduledRestore(['backup_schedule_id' => dailySchedule()->id, 'enabled' => true]);

    expect(scheduledCommandsOutput())->toContain("restores:run '{$scheduledRestore->id}'");
});
