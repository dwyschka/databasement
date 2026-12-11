<?php

namespace App\Services\Webhooks;

use App\Models\Webhook;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Posts one event to one webhook, signed with its secret. Shared by the queued
 * delivery and the "Send test" button so both send the same request.
 */
class WebhookDelivery
{
    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws RequestException When the endpoint answered with an error or a redirect
     */
    public static function post(Webhook $webhook, string $event, array $payload, int $timeout = 10): void
    {
        $body = (string) json_encode([
            'event' => $event,
            'occurred_at' => now()->toIso8601String(),
            ...$payload,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'User-Agent' => 'Databasement-Webhook/1.0',
            'X-Webhook-Event' => $event,
        ];

        $signature = $webhook->sign($body);

        if ($signature !== null) {
            $headers['X-Webhook-Signature'] = $signature;
        }

        // Redirects are refused rather than followed: the endpoint was
        // validated when saved, its redirect target never was.
        $response = Http::timeout($timeout)
            ->withoutRedirecting()
            ->withHeaders($headers)
            ->withBody($body, 'application/json')
            ->post($webhook->url);

        throw_if($response->redirect(), new RequestException($response));

        $response->throw();
    }
}
