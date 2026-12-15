<?php

namespace App\Models;

use App\Enums\WebhookEvent;
use App\Support\Formatters;
use Database\Factories\BackupScheduleFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @mixin IdeHelperBackupSchedule
 */
class BackupSchedule extends Model
{
    /** @use HasFactory<BackupScheduleFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'name',
        'expression',
    ];

    /**
     * Human label combining the schedule name, the raw cron expression, and a
     * natural-language translation of it. Used wherever a schedule is shown
     * inline (select options, summaries) so the formatting stays consistent.
     */
    public function displayLabel(): string
    {
        if ($this->isManual()) {
            return $this->name.' — '.$this->cronTranslation();
        }

        return $this->name.' — '.$this->expression.' ('.$this->cronTranslation().')';
    }

    /**
     * Natural-language translation of the cron expression (e.g. "At 02:00").
     */
    public function cronTranslation(): string
    {
        if ($this->isManual()) {
            return __('Never (manual only)');
        }

        return Formatters::cronTranslation((string) $this->expression);
    }

    /**
     * A schedule without an expression is never triggered by the scheduler;
     * whatever uses it only runs when it is started by hand.
     */
    public function isManual(): bool
    {
        return $this->expression === null || trim($this->expression) === '';
    }

    /**
     * @return HasMany<Backup, BackupSchedule>
     */
    public function backups(): HasMany
    {
        return $this->hasMany(Backup::class);
    }

    /**
     * The webhooks called when this schedule runs, once per run, each with the
     * events it is called for on the pivot.
     *
     * @return BelongsToMany<Webhook, BackupSchedule, BackupScheduleWebhook>
     */
    public function webhooks(): BelongsToMany
    {
        return $this->belongsToMany(Webhook::class)
            ->using(BackupScheduleWebhook::class)
            ->withPivot('events');
    }

    /**
     * Attach the webhooks and, per webhook, the schedule events it is called
     * for. A webhook without a list follows every schedule event it subscribes
     * to.
     *
     * @param  array<int, array{id: string, events: array<int, string>}>  $attachments
     */
    public function syncWebhooks(array $attachments): void
    {
        $this->webhooks()->sync(collect($attachments)
            ->mapWithKeys(fn (array $attachment): array => [
                $attachment['id'] => ['events' => $attachment['events'] === [] ? null : array_values($attachment['events'])],
            ])
            ->all());
    }

    /**
     * The webhooks called by this schedule, with the schedule events each of
     * them is called for there. The relation has to be loaded.
     *
     * @return array<int, array{id: string, name: string, events: array<int, string>}>
     */
    public function webhookAttachments(): array
    {
        return $this->webhooks
            ->map(fn (Webhook $webhook): array => [
                'id' => $webhook->id,
                'name' => $webhook->name,
                'events' => $this->eventsForSchedule($webhook),
            ])
            ->values()
            ->all();
    }

    /**
     * The schedule events this webhook is called for on this schedule: the ones
     * it was attached with, or every schedule event it subscribes to when it was
     * attached without a list.
     *
     * @return array<int, string>
     */
    private function eventsForSchedule(Webhook $webhook): array
    {
        $scheduleEvents = WebhookEvent::scheduleValues();
        $stored = $webhook->scheduleAttachment()?->events;

        if ($stored !== null && $stored !== []) {
            return array_values(array_intersect($stored, $scheduleEvents));
        }

        return $webhook->subscribedEvents()
            ->filter(fn (WebhookEvent $event): bool => $event->isSchedule())
            ->map(fn (WebhookEvent $event): string => $event->value)
            ->values()
            ->all();
    }

    /**
     * @return HasMany<ScheduledRestore, BackupSchedule>
     */
    public function scheduledRestores(): HasMany
    {
        return $this->hasMany(ScheduledRestore::class);
    }
}
