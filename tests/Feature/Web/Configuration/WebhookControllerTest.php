<?php

use App\Enums\Ability;
use App\Enums\WebhookEvent;
use App\Models\Backup;
use App\Models\User;
use App\Models\Webhook;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

function webhookManager(): User
{
    return User::factory()->withAbilities([Ability::ManageBackupSettings->value])->create();
}

describe('index', function () {
    test('manage-backup-settings lists the webhooks with what calls them', function () {
        $webhook = Webhook::factory()->events([WebhookEvent::BackupSuccess, WebhookEvent::RestoreFailed])->create([
            'name' => 'Staging Sync',
            'url' => 'https://sync.example.com/hooks/staging',
        ]);

        $backup = Backup::factory()->create();
        $backup->webhooks()->attach($webhook->id);

        $scheduledRestore = createScheduledRestore();
        $scheduledRestore->webhooks()->attach($webhook->id);

        $response = $this->actingAs(webhookManager())
            ->get(route('configuration.webhooks'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('configuration/webhooks')
                ->where('can.manage', true)
                ->where('webhooks.0', [
                    'id' => $webhook->id,
                    'name' => 'Staging Sync',
                    'url' => 'https://sync.example.com/hooks/staging',
                    'hasSecret' => true,
                    'events' => [
                        ['value' => 'backup.success', 'label' => 'Backup succeeded'],
                        ['value' => 'restore.failed', 'label' => 'Restore failed'],
                    ],
                    'enabled' => true,
                    'uses' => ['backups' => 1, 'scheduledRestores' => 1],
                    'can' => ['update' => true, 'delete' => true],
                ])
                ->has('events', count(WebhookEvent::cases()))
            );

        exportPageFixture($response);
    });

    test('without manage-backup-settings, the webhooks are read-only', function () {
        Webhook::factory()->create();

        $response = $this->actingAs(User::factory()->withAllAbilitiesExcept(Ability::ManageBackupSettings->value)->create())
            ->get(route('configuration.webhooks'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can.manage', false)->has('webhooks', 1));

        exportPageFixture($response, 'read-only');
    });
});

describe('store', function () {
    test('manage-backup-settings creates a webhook', function () {
        $this->actingAs(webhookManager())
            ->post(route('webhooks.store'), [
                'name' => 'Staging Sync',
                'url' => 'https://sync.example.com/hooks/staging',
                'secret' => 'topsecret',
                'events' => ['backup.success', 'backup.failed'],
                'enabled' => true,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'success');

        $webhook = Webhook::where('name', 'Staging Sync')->firstOrFail();

        expect($webhook->events)->toBe(['backup.success', 'backup.failed'])
            ->and($webhook->secret)->toBe('topsecret')
            ->and($webhook->url)->toBe('https://sync.example.com/hooks/staging')
            ->and($webhook->enabled)->toBeTrue();
    });

    test('without manage-backup-settings, creating a webhook is forbidden', function () {
        $this->actingAs(User::factory()->withAllAbilitiesExcept(Ability::ManageBackupSettings->value)->create())
            ->post(route('webhooks.store'), [
                'name' => 'Staging Sync',
                'url' => 'https://sync.example.com/hooks/staging',
                'events' => ['backup.success'],
            ])
            ->assertForbidden();

        expect(Webhook::count())->toBe(0);
    });

    test('a webhook needs a unique name, an http url and at least one known event', function (array $payload, array $errors) {
        Webhook::factory()->create(['name' => 'Taken']);

        $this->actingAs(webhookManager())
            ->post(route('webhooks.store'), [...$payload, 'name' => $payload['name'] ?? 'New'])
            ->assertSessionHasErrors($errors);
    })->with([
        'duplicate name' => [['name' => 'Taken', 'url' => 'https://sync.example.com', 'events' => ['backup.success']], ['name']],
        'not a url' => [['name' => 'New', 'url' => 'not-a-url', 'events' => ['backup.success']], ['url']],
        'no event' => [['name' => 'New', 'url' => 'https://sync.example.com', 'events' => []], ['events']],
        'unknown event' => [['name' => 'New', 'url' => 'https://sync.example.com', 'events' => ['backup.exploded']], ['events.0']],
    ]);
});

describe('update', function () {
    test('manage-backup-settings edits a webhook, keeping the stored secret when it is left blank', function () {
        $webhook = Webhook::factory()->create(['name' => 'Old', 'secret' => 'keep-me', 'enabled' => true]);

        $this->actingAs(webhookManager())
            ->put(route('webhooks.update', $webhook), [
                'name' => 'Renamed',
                'url' => 'https://sync.example.com/hooks/renamed',
                'secret' => '',
                'events' => ['restore.success'],
                'enabled' => false,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $webhook->refresh();

        expect($webhook->name)->toBe('Renamed')
            ->and($webhook->secret)->toBe('keep-me')
            ->and($webhook->events)->toBe(['restore.success'])
            ->and($webhook->enabled)->toBeFalse();
    });

    test('without manage-backup-settings, editing a webhook is forbidden', function () {
        $webhook = Webhook::factory()->create();

        $this->actingAs(User::factory()->withAllAbilitiesExcept(Ability::ManageBackupSettings->value)->create())
            ->put(route('webhooks.update', $webhook), ['name' => 'X', 'url' => 'https://sync.example.com', 'events' => ['backup.success']])
            ->assertForbidden();
    });
});

describe('destroy', function () {
    test('manage-backup-settings deletes a webhook and its attachments', function () {
        $webhook = Webhook::factory()->create();
        $backup = Backup::factory()->create();
        $backup->webhooks()->attach($webhook->id);

        $this->actingAs(webhookManager())
            ->delete(route('webhooks.destroy', $webhook))
            ->assertRedirect();

        expect(Webhook::find($webhook->id))->toBeNull()
            ->and($backup->webhooks()->count())->toBe(0);
    });

    test('without manage-backup-settings, deleting a webhook is forbidden', function () {
        $webhook = Webhook::factory()->create();

        $this->actingAs(User::factory()->withAllAbilitiesExcept(Ability::ManageBackupSettings->value)->create())
            ->delete(route('webhooks.destroy', $webhook))
            ->assertForbidden();

        expect(Webhook::find($webhook->id))->not->toBeNull();
    });
});

describe('test delivery', function () {
    test('it posts a sample payload to the webhook', function () {
        Http::fake(['*' => Http::response(['ok' => true])]);

        $webhook = Webhook::factory()->create(['url' => 'https://sync.example.com/hooks/staging']);

        $this->actingAs(webhookManager())
            ->post(route('webhook-tests.store', $webhook))
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'success');

        Http::assertSent(fn ($request) => $request->url() === 'https://sync.example.com/hooks/staging'
            && $request['event'] === WebhookEvent::BackupSuccess->value
            && $request['server']['name'] === '[TEST] Production Database');
    });

    test('a failing endpoint reports the status without its body', function () {
        Http::fake(['*' => Http::response('secret-details', 500)]);

        $webhook = Webhook::factory()->create();

        $this->actingAs(webhookManager())
            ->post(route('webhook-tests.store', $webhook))
            ->assertRedirect()
            ->assertInertiaFlash('toast.message', 'Failed to deliver the test webhook: HTTP 500');
    });
});
