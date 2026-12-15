<?php

namespace App\Enums;

use App\Enums\Concerns\HasSelectOptions;

enum WebhookEvent: string
{
    use HasSelectOptions;

    case BackupStarted = 'backup.started';
    case BackupSuccess = 'backup.success';
    case BackupFailed = 'backup.failed';
    case RestoreStarted = 'restore.started';
    case RestoreSuccess = 'restore.success';
    case RestoreFailed = 'restore.failed';
    case ScheduleStarted = 'schedule.started';
    case ScheduleFinished = 'schedule.finished';
    case ScheduleFailed = 'schedule.failed';

    /**
     * The events a backup schedule fires, once per run.
     *
     * @return array<int, self>
     */
    public static function scheduleCases(): array
    {
        return [self::ScheduleStarted, self::ScheduleFinished, self::ScheduleFailed];
    }

    /**
     * The values of the events a backup schedule fires.
     *
     * @return array<int, string>
     */
    public static function scheduleValues(): array
    {
        return array_map(fn (self $event): string => $event->value, self::scheduleCases());
    }

    /**
     * Whether a backup schedule fires this event.
     */
    public function isSchedule(): bool
    {
        return in_array($this, self::scheduleCases(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::BackupStarted => __('Backup started'),
            self::BackupSuccess => __('Backup succeeded'),
            self::BackupFailed => __('Backup failed'),
            self::RestoreStarted => __('Restore started'),
            self::RestoreSuccess => __('Restore succeeded'),
            self::RestoreFailed => __('Restore failed'),
            self::ScheduleStarted => __('Schedule started'),
            self::ScheduleFinished => __('Schedule finished'),
            self::ScheduleFailed => __('Schedule failed'),
        };
    }

    /**
     * A short description of when a webhook subscribed to this event fires,
     * shown next to the event in the webhook form.
     */
    public function description(): string
    {
        return match ($this) {
            self::BackupStarted => __('When a dump of the backup configuration is handed to the queue or its agent, before it runs.'),
            self::BackupSuccess => __('After a dump of the backup configuration finished uploading.'),
            self::BackupFailed => __('When a dump of the backup configuration failed.'),
            self::RestoreStarted => __('When a restore of the source snapshot is handed to the queue or its agent, before it runs.'),
            self::RestoreSuccess => __('After a restore of the source snapshot finished.'),
            self::RestoreFailed => __('When a restore of the source snapshot failed.'),
            self::ScheduleStarted => __('When a backup schedule starts a run, before its backups are triggered.'),
            self::ScheduleFinished => __('After a backup schedule triggered every backup attached to it.'),
            self::ScheduleFailed => __('When a run of the backup schedule aborted.'),
        };
    }
}
