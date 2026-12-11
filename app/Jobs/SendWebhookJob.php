<?php

namespace App\Jobs;

use App\Enums\WebhookEvent;
use App\Models\Webhook;
use App\Services\Webhooks\WebhookDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Deliver one event to one webhook. Sending runs on the queue so a slow or
 * broken endpoint never delays the backup or restore that triggered it.
 */
class SendWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 15;

    public int $backoff = 10;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $webhookId,
        public string $event,
        public array $payload,
    ) {}

    public function handle(): void
    {
        $webhook = Webhook::query()->find($this->webhookId);

        // Deleted, disabled, or unsubscribed since the event fired.
        if (! $webhook instanceof Webhook || ! $webhook->handles(WebhookEvent::from($this->event))) {
            return;
        }

        WebhookDelivery::post($webhook, $this->event, $this->payload, $this->timeout);
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Webhook delivery failed', [
            'webhook_id' => $this->webhookId,
            'event' => $this->event,
            'error' => $exception?->getMessage(),
        ]);
    }
}
