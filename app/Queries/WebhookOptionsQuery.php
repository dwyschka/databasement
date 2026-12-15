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
