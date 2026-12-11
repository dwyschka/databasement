<?php

namespace App\Http\Requests\Web\Configuration\Concerns;

use App\Models\Webhook;
use App\Rules\SafeEndpointUrl;

/**
 * The fields of a webhook. A secret left blank on an edit keeps its stored
 * value, like the other credential forms.
 */
trait SavesWebhook
{
    /**
     * @return array<string, mixed>
     */
    protected function webhookRules(?Webhook $webhook = null): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                \Illuminate\Validation\Rule::unique('webhooks', 'name')->ignore($webhook?->id),
            ],
            'url' => ['required', 'string', 'url', 'max:1000', new SafeEndpointUrl],
            'secret' => ['nullable', 'string', 'max:500'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['string', \Illuminate\Validation\Rule::in(array_map(fn (\App\Enums\WebhookEvent $event) => $event->value, \App\Enums\WebhookEvent::cases()))],
            'enabled' => ['boolean'],
        ];
    }

    public function name(): string
    {
        return (string) $this->validated('name');
    }

    public function url(): string
    {
        return (string) $this->validated('url');
    }

    /**
     * The submitted secret, with an empty one read as "keep the stored one".
     */
    public function secret(?Webhook $webhook = null): ?string
    {
        $secret = $this->validated('secret');

        if (is_string($secret) && trim($secret) !== '') {
            return $secret;
        }

        return $webhook?->secret;
    }

    /**
     * @return array<int, string>
     */
    public function events(): array
    {
        /** @var array<int, string> */
        return array_values(array_filter((array) $this->validated('events'), 'is_string'));
    }

    public function enabled(): bool
    {
        return $this->boolean('enabled');
    }
}
