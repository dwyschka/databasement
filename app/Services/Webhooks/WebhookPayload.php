<?php

namespace App\Services\Webhooks;

use App\Models\Restore;
use App\Models\Snapshot;
use Illuminate\Support\Carbon;

/**
 * The JSON body sent to a webhook: what happened, in the identifiers another
 * system needs to find the same objects in Databasement.
 */
class WebhookPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function backup(Snapshot $snapshot): array
    {
        $server = $snapshot->databaseServer;

        return [
            'server' => [
                'id' => $server->id,
                'name' => $server->name,
                'database_type' => $server->database_type->value,
            ],
            'backup' => [
                'id' => $snapshot->backup_id,
            ],
            'database' => $snapshot->database_name,
            'snapshot' => [
                'id' => $snapshot->id,
                'filename' => $snapshot->filename,
                'size_bytes' => $snapshot->file_size,
                'started_at' => self::time($snapshot->started_at),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function restore(Restore $restore): array
    {
        $snapshot = $restore->snapshot;
        $source = $snapshot->databaseServer;
        $target = $restore->targetServer;

        return [
            'restore' => [
                'id' => $restore->id,
                'scheduled_restore_id' => $restore->scheduled_restore_id,
            ],
            'source' => [
                'server' => [
                    'id' => $source->id,
                    'name' => $source->name,
                    'database_type' => $source->database_type->value,
                ],
                'database' => $snapshot->database_name,
                'snapshot_id' => $restore->snapshot_id,
            ],
            'target' => [
                'server' => [
                    'id' => $target->id,
                    'name' => $target->name,
                    'database_type' => $target->database_type->value,
                ],
                'database' => $restore->schema_name,
            ],
        ];
    }

    private static function time(?Carbon $date): ?string
    {
        return $date?->toIso8601String();
    }
}
