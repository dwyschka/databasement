<?php

namespace App\Http\Controllers\Web\Configuration;

use App\Enums\WebhookEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Configuration\CreateWebhookRequest;
use App\Http\Requests\Web\Configuration\DeleteWebhookRequest;
use App\Http\Requests\Web\Configuration\ListWebhooksRequest;
use App\Http\Requests\Web\Configuration\UpdateWebhookRequest;
use App\Http\Resources\Web\Configuration\WebhookResource;
use App\Http\Toast;
use App\Models\Webhook;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class WebhookController extends Controller
{
    public function index(ListWebhooksRequest $request): Response
    {
        return Inertia::render('configuration/webhooks', [
            'webhooks' => fn () => WebhookResource::list(
                Webhook::query()
                    ->withCount(['backups', 'scheduledRestores'])
                    ->orderBy('name')
                    ->get(),
            ),
            'events' => array_map(
                fn (WebhookEvent $event) => [
                    'value' => $event->value,
                    'label' => $event->label(),
                    'description' => $event->description(),
                ],
                WebhookEvent::cases(),
            ),
            'can' => [
                'manage' => $request->user()->can('manage', Webhook::class),
            ],
        ]);
    }

    public function store(CreateWebhookRequest $request): RedirectResponse
    {
        Webhook::create([
            'name' => $request->name(),
            'url' => $request->url(),
            'secret' => $request->secret(),
            'events' => $request->events(),
            'enabled' => $request->enabled(),
        ]);

        Toast::success(__('Webhook saved.'));

        return back();
    }

    public function update(UpdateWebhookRequest $request, Webhook $webhook): RedirectResponse
    {
        $webhook->update([
            'name' => $request->name(),
            'url' => $request->url(),
            'secret' => $request->secret($webhook),
            'events' => $request->events(),
            'enabled' => $request->enabled(),
        ]);

        Toast::success(__('Webhook saved.'));

        return back();
    }

    public function destroy(DeleteWebhookRequest $request, Webhook $webhook): RedirectResponse
    {
        $webhook->delete();

        Toast::success(__('Webhook deleted.'));

        return back();
    }
}
