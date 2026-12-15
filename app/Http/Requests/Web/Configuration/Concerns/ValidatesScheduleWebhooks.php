<?php

namespace App\Http\Requests\Web\Configuration\Concerns;

use App\Enums\WebhookEvent;
use Illuminate\Validation\Rule;

/**
 * The webhooks a backup schedule calls and, per webhook, the schedule events it
 * is called for there: a webhook may listen to every schedule event and still
 * fire on only one of them for a given schedule.
 */
trait ValidatesScheduleWebhooks
{
    /**
     * @return array<string, mixed>
     */
    protected function scheduleWebhookRules(): array
    {
        return [
            'webhooks' => ['nullable', 'array'],
            'webhooks.*.id' => ['required', 'string', 'distinct', 'exists:webhooks,id'],
            'webhooks.*.events' => ['array'],
            'webhooks.*.events.*' => ['string', Rule::in(WebhookEvent::scheduleValues())],
        ];
    }

    /**
     * The webhooks called when this schedule runs, with the schedule events each
     * is called for. A webhook without events follows every schedule event it
     * subscribes to.
     *
     * @return array<int, array{id: string, events: array<int, string>}>
     */
    public function webhookAttachments(): array
    {
        /** @var array<int, array{id: string, events?: mixed}> $submitted */
        $submitted = (array) $this->validated('webhooks', []);

        $attachments = [];

        foreach ($submitted as $attachment) {
            $events = array_values(array_filter((array) ($attachment['events'] ?? []), 'is_string'));

            $attachments[] = ['id' => $attachment['id'], 'events' => $events];
        }

        return $attachments;
    }
}
