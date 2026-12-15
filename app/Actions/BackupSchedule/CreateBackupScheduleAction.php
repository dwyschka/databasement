<?php

namespace App\Actions\BackupSchedule;

use App\Models\BackupSchedule;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

class CreateBackupScheduleAction
{
    use AsFake, AsObject;

    /**
     * @param  array<int, array{id: string, events: array<int, string>}>  $webhooks  The webhooks called when the schedule runs, and the events each is called for
     */
    public function handle(string $name, ?string $expression, array $webhooks = []): BackupSchedule
    {
        $schedule = BackupSchedule::create([
            'name' => $name,
            'expression' => $expression,
        ]);

        $schedule->syncWebhooks($webhooks);

        return $schedule;
    }
}
