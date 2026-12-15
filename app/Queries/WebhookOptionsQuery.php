<?php

namespace App\Queries;

use App\Enums\WebhookEvent;
use App\Models\Webhook;
use Illuminate\Support\Collection;

/**
 * The webhooks to offer where one can be attached, limited to those that
 * listen to at least one of the events that place can fire.
 */
class WebhookOptionsQuery
{
    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function forEvents(WebhookEvent ...$events): array
    {
        return self::enabled(array_values($events))
            ->map(fn (Webhook $webhook) => ['value' => $webhook->id, 'label' => $webhook->name])
            ->values()
            ->all();
    }

    /**
     * The webhooks a schedule may call, each with the schedule events it
     * subscribes to: the events one can attach it for on a schedule.
     *
     * @return array<int, array{value: string, label: string, events: array<int, array{value: string, label: string}>}>
     */
    public static function scheduleOptions(): array
    {
        return self::enabled(WebhookEvent::scheduleCases())
            ->map(fn (Webhook $webhook): array => [
                'value' => $webhook->id,
                'label' => $webhook->name,
                'events' => $webhook->subscribedEvents()
                    ->filter(fn (WebhookEvent $event): bool => $event->isSchedule())
                    ->map(fn (WebhookEvent $event): array => ['value' => $event->value, 'label' => $event->label()])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, WebhookEvent>  $events
     * @return Collection<int, Webhook>
     */
    private static function enabled(array $events): Collection
    {
        return Webhook::query()
            ->where('enabled', true)
            ->orderBy('name')
            ->get()
            ->filter(function (Webhook $webhook) use ($events): bool {
                foreach ($events as $event) {
                    if ($webhook->handles($event)) {
                        return true;
                    }
                }

                return false;
            })->values();
    }
}
