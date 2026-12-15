<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * The attachment of a webhook to a backup schedule: which of the schedule's
 * events the webhook is called for. An empty list (null) follows every event
 * the webhook subscribes to.
 *
 * @property array<int, string>|null $events
 * @mixin IdeHelperBackupScheduleWebhook
 */
class BackupScheduleWebhook extends Pivot
{
    /**
     * @var string
     */
    protected $table = 'backup_schedule_webhook';

    /**
     * @var bool
     */
    public $incrementing = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'events' => 'array',
        ];
    }

    /**
     * Whether the webhook is called for the event on this schedule.
     */
    public function wants(string $event): bool
    {
        return $this->events === null || $this->events === [] || in_array($event, $this->events, true);
    }
}
