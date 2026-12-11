<?php

use App\Enums\WebhookEvent;
use App\Jobs\SendWebhookJob;
use App\Models\Webhook;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

test('it posts the payload signed with the webhook secret', function () {
    Http::fake(['*' => Http::response(['ok' => true])]);

    $webhook = Webhook::factory()->events([WebhookEvent::BackupSuccess])->create(['secret' => 'topsecret']);

    (new SendWebhookJob($webhook->id, WebhookEvent::BackupSuccess->value, ['database' => 'app']))->handle();

    Http::assertSent(function (Request $request) use ($webhook) {
        $body = $request->body();

        return $request->url() === $webhook->url
            && $request->method() === 'POST'
            && $request->hasHeader('X-Webhook-Event', WebhookEvent::BackupSuccess->value)
            && $request->hasHeader('X-Webhook-Signature', 'sha256='.hash_hmac('sha256', $body, 'topsecret'))
            && $request['event'] === WebhookEvent::BackupSuccess->value
            && $request['database'] === 'app'
            && is_string($request['occurred_at']);
    });
});

test('it sends no signature when the webhook has no secret', function () {
    Http::fake(['*' => Http::response(['ok' => true])]);

    $webhook = Webhook::factory()->events([WebhookEvent::BackupSuccess])->withoutSecret()->create();

    (new SendWebhookJob($webhook->id, WebhookEvent::BackupSuccess->value, []))->handle();

    Http::assertSent(fn (Request $request) => ! $request->hasHeader('X-Webhook-Signature'));
});

test('it sends nothing for a disabled webhook or an event it does not want', function () {
    Http::fake(['*' => Http::response(['ok' => true])]);

    $disabled = Webhook::factory()->events([WebhookEvent::BackupSuccess])->disabled()->create();
    $unsubscribed = Webhook::factory()->events([WebhookEvent::RestoreFailed])->create();

    (new SendWebhookJob($disabled->id, WebhookEvent::BackupSuccess->value, []))->handle();
    (new SendWebhookJob($unsubscribed->id, WebhookEvent::BackupSuccess->value, []))->handle();

    Http::assertNothingSent();
});

test('it sends nothing once the webhook is deleted', function () {
    Http::fake(['*' => Http::response(['ok' => true])]);

    (new SendWebhookJob('missing-webhook', WebhookEvent::BackupSuccess->value, []))->handle();

    Http::assertNothingSent();
});

test('an endpoint error is thrown so the queue retries it', function () {
    Http::fake(['*' => Http::response('nope', 500)]);

    $webhook = Webhook::factory()->events([WebhookEvent::BackupSuccess])->create();

    expect(fn () => (new SendWebhookJob($webhook->id, WebhookEvent::BackupSuccess->value, []))->handle())
        ->toThrow(Illuminate\Http\Client\RequestException::class);
});
