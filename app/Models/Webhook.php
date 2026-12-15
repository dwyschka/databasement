<?php

namespace App\Models;

use App\Enums\WebhookEvent;
use Database\Factories\WebhookFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

/**
 * An outgoing endpoint called when a backup or a restore of the objects it is
 * attached to finishes, so another system can react to it (start a sync, warm
 * a cache, .
 *
 * ..).
 *
 * @mixin IdeHelperWebhook
 */
class Webhook extends Model
{
    /** @use HasFactory<WebhookFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'name',
        'url',
        'secret',
        'events',
        'enabled',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'enabled' => true,
    ];

    protected function casts(): array
    {
        return [
            'url' => 'encrypted',
            'secret' => 'encrypted',
            'events' => 'array',
            'enabled' => 'boolean',
        ];
    }

    /**
     * How this webhook is attached to a backup schedule, when it was loaded
     * through that relation: which of the schedule's events it is called for
     * there.
     */
    public function scheduleAttachment(): ?BackupScheduleWebhook
    {
        $pivot = $this->getRelationValue('pivot');

        return $pivot instanceof BackupScheduleWebhook ? $pivot : null;
    }

    /**
     * Whether this webhook wants to be called for the event: it is enabled and
     * subscribed to it.
     */
    public function handles(WebhookEvent $event): bool
    {
        return $this->enabled && in_array($event->value, (array) $this->events, true);
    }

    /**
     * The subscribed events, in catalogue order and without the values that are
     * no longer known.
     *
     * @return Collection<int, WebhookEvent>
     */
    public function subscribedEvents(): Collection
    {
        /** @var Collection<int, WebhookEvent> $events */
        $events = Collection::make(WebhookEvent::cases())
            ->filter(fn (WebhookEvent $event) => in_array($event->value, (array) $this->events, true))
            ->values();

        return $events;
    }

    /**
     * The signature of a payload, as sent in the X-Webhook-Signature header, or
     * null when no secret is configured.
     */
    public function sign(string $body): ?string
    {
        return $this->secret === null || $this->secret === ''
            ? null
            : 'sha256='.hash_hmac('sha256', $body, $this->secret);
    }

    /**
     * @return BelongsToMany<BackupSchedule, Webhook>
     */
    public function backupSchedules(): BelongsToMany
    {
        return $this->belongsToMany(BackupSchedule::class);
    }

    /**
     * @return BelongsToMany<Backup, Webhook>
     */
    public function backups(): BelongsToMany
    {
        return $this->belongsToMany(Backup::class);
    }

    /**
     * @return BelongsToMany<ScheduledRestore, Webhook>
     */
    public function scheduledRestores(): BelongsToMany
    {
        return $this->belongsToMany(ScheduledRestore::class);
    }

    /**
     * @return BelongsToMany<Restore, Webhook>
     */
    public function restores(): BelongsToMany
    {
        return $this->belongsToMany(Restore::class);
    }
}
