<?php

namespace App\Http\Resources\Web\Configuration;

use App\Enums\WebhookEvent;
use App\Http\Resources\Web\WebResource;
use App\Models\Webhook;
use Illuminate\Http\Request;

/**
 * A webhook of the configuration screen, with what currently calls it.
 *
 * @mixin Webhook
 */
class WebhookResource extends WebResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'url' => $this->url,
            'hasSecret' => $this->secret !== null && $this->secret !== '',
            'events' => $this->subscribedEvents()
                ->map(fn (WebhookEvent $event) => ['value' => $event->value, 'label' => $event->label()])
                ->values()
                ->all(),
            'enabled' => $this->enabled,
            'uses' => [
                'backups' => (int) ($this->backups_count ?? 0),
                'scheduledRestores' => (int) ($this->scheduled_restores_count ?? 0),
            ],
            'can' => [
                'update' => $request->user()->can('update', $this->resource),
                'delete' => $request->user()->can('delete', $this->resource),
            ],
        ];
    }
}
