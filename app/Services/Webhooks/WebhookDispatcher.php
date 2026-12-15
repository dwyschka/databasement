<?php

namespace App\Services\Webhooks;

use App\Enums\WebhookEvent;
use App\Jobs\SendWebhookJob;
use App\Models\BackupSchedule;
use App\Models\Restore;
use App\Models\Snapshot;
use App\Models\Webhook;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Finds the webhooks a finished backup or restore calls and queues one delivery
 * per webhook that is subscribed to the event.
 *
 * Webhooks must never block or fail the operation that triggered them: any
 * error resolving them is logged and swallowed.
 */
class WebhookDispatcher
{
    public function backupStarted(Snapshot $snapshot): void
    {
        $this->safely(fn () => $this->dispatch(
            WebhookEvent::BackupStarted,
            $this->forBackup($snapshot),
            WebhookPayload::backup($snapshot),
        ));
    }

    public function backupSucceeded(Snapshot $snapshot): void
    {
        $this->safely(fn () => $this->dispatch(
            WebhookEvent::BackupSuccess,
            $this->forBackup($snapshot),
            WebhookPayload::backup($snapshot),
        ));
    }

    public function backupFailed(Snapshot $snapshot): void
    {
        $this->safely(fn () => $this->dispatch(
            WebhookEvent::BackupFailed,
            $this->forBackup($snapshot),
            WebhookPayload::backup($snapshot),
        ));
    }

    public function restoreStarted(Restore $restore): void
    {
        $this->safely(fn () => $this->dispatch(
            WebhookEvent::RestoreStarted,
            $this->forRestore($restore),
            WebhookPayload::restore($restore),
        ));
    }

    public function restoreSucceeded(Restore $restore): void
    {
        $this->safely(fn () => $this->dispatch(
            WebhookEvent::RestoreSuccess,
            $this->forRestore($restore),
            WebhookPayload::restore($restore),
        ));
    }

    public function restoreFailed(Restore $restore): void
    {
        $this->safely(fn () => $this->dispatch(
            WebhookEvent::RestoreFailed,
            $this->forRestore($restore),
            WebhookPayload::restore($restore),
        ));
    }

    public function scheduleStarted(BackupSchedule $schedule): void
    {
        $this->safely(fn () => $this->dispatch(
            WebhookEvent::ScheduleStarted,
            $this->forSchedule($schedule, WebhookEvent::ScheduleStarted),
            WebhookPayload::schedule($schedule),
        ));
    }

    /**
     * @param  array<int, array{backup_id: string, server: array{id: string, name: string, database_type: string}, snapshot_ids: array<int, string>}>  $runs
     */
    public function scheduleFinished(BackupSchedule $schedule, array $runs, int $failed = 0): void
    {
        $this->safely(fn () => $this->dispatch(
            WebhookEvent::ScheduleFinished,
            $this->forSchedule($schedule, WebhookEvent::ScheduleFinished),
            [...WebhookPayload::schedule($schedule, $runs), 'failed_backups' => $failed],
        ));
    }

    public function scheduleFailed(BackupSchedule $schedule, string $error): void
    {
        $this->safely(fn () => $this->dispatch(
            WebhookEvent::ScheduleFailed,
            $this->forSchedule($schedule, WebhookEvent::ScheduleFailed),
            [...WebhookPayload::schedule($schedule), 'error' => $error],
        ));
    }

    /**
     * The webhooks of the schedule itself that were attached for this event: a
     * webhook may listen to several schedule events but be called for only some
     * of them on one schedule.
     *
     * @return Collection<int, Webhook>
     */
    private function forSchedule(BackupSchedule $schedule, WebhookEvent $event): Collection
    {
        return $schedule->webhooks()->get()
            ->filter(fn (Webhook $webhook): bool => $webhook->scheduleAttachment()?->wants($event->value) ?? true)
            ->values();
    }

    /**
     * The webhooks of the backup configuration the snapshot was dumped for.
     *
     * @return Collection<int, Webhook>
     */
    private function forBackup(Snapshot $snapshot): Collection
    {
        return Webhook::query()
            ->whereHas('backups', fn ($query) => $query->whereKey($snapshot->backup_id))
            ->get();
    }

    /**
     * The webhooks of the restore itself, plus those of the scheduled restore
     * that started it (the schedule keeps the definition between runs).
     *
     * @return Collection<int, Webhook>
     */
    private function forRestore(Restore $restore): Collection
    {
        $ids = $restore->webhooks()->pluck('webhooks.id');

        if ($restore->scheduled_restore_id !== null) {
            $ids = $ids->merge($restore->scheduledRestore?->webhooks()->pluck('webhooks.id') ?? []);
        }

        return Webhook::query()->whereIn('id', $ids->unique()->values())->get();
    }

    /**
     * @param  Collection<int, Webhook>  $webhooks
     * @param  array<string, mixed>  $payload
     */
    private function dispatch(WebhookEvent $event, Collection $webhooks, array $payload): void
    {
        $webhooks
            ->filter(fn (Webhook $webhook) => $webhook->handles($event))
            ->each(fn (Webhook $webhook) => SendWebhookJob::dispatch($webhook->id, $event->value, $payload));
    }

    private function safely(\Closure $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            Log::warning('Webhook dispatch failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
