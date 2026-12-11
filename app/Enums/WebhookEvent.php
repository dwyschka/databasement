<?php

namespace App\Enums;

use App\Enums\Concerns\HasSelectOptions;

enum WebhookEvent: string
{
    use HasSelectOptions;

    case BackupSuccess = 'backup.success';
    case BackupFailed = 'backup.failed';
    case RestoreSuccess = 'restore.success';
    case RestoreFailed = 'restore.failed';

    public function label(): string
    {
        return match ($this) {
            self::BackupSuccess => __('Backup succeeded'),
            self::BackupFailed => __('Backup failed'),
            self::RestoreSuccess => __('Restore succeeded'),
            self::RestoreFailed => __('Restore failed'),
        };
    }

    /**
     * A short description of when a webhook subscribed to this event fires,
     * shown next to the event in the webhook form.
     */
    public function description(): string
    {
        return match ($this) {
            self::BackupSuccess => __('After a dump of the backup configuration finished uploading.'),
            self::BackupFailed => __('When a dump of the backup configuration failed.'),
            self::RestoreSuccess => __('After a restore of the source snapshot finished.'),
            self::RestoreFailed => __('When a restore of the source snapshot failed.'),
        };
    }
}
