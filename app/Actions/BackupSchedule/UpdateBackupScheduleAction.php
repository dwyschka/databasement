<?php

namespace App\Actions\BackupSchedule;

use App\Models\BackupSchedule;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

class UpdateBackupScheduleAction
{
    use AsFake, AsObject;

    /**
     * @param  array<int, string>  $webhookIds  Webhooks called when the schedule runs
     */
    public function handle(BackupSchedule $schedule, string $name, ?string $expression, array $webhookIds = []): BackupSchedule
    {
        $schedule->update([
            'name' => $name,
            'expression' => $expression,
        ]);

        $schedule->webhooks()->sync($webhookIds);

        return $schedule;
    }
}
