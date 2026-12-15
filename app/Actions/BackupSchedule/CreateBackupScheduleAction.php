<?php

namespace App\Actions\BackupSchedule;

use App\Models\BackupSchedule;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

class CreateBackupScheduleAction
{
    use AsFake, AsObject;

    /**
     * @param  array<int, string>  $webhookIds  Webhooks called when the schedule runs
     */
    public function handle(string $name, ?string $expression, array $webhookIds = []): BackupSchedule
    {
        $schedule = BackupSchedule::create([
            'name' => $name,
            'expression' => $expression,
        ]);

        $schedule->webhooks()->sync($webhookIds);

        return $schedule;
    }
}
