<?php

namespace App\Http\Controllers\Web\Configuration;

use App\Enums\WebhookEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Configuration\CreateWebhookTestRequest;
use App\Http\Toast;
use App\Models\Webhook;
use App\Services\Webhooks\WebhookDelivery;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

class WebhookTestController extends Controller
{
    /**
     * A failure never shows its message, which may hold the webhook's URL or a
     * response body: only the HTTP status, when there is one.
     */
    public function store(CreateWebhookTestRequest $request, Webhook $webhook): RedirectResponse
    {

        try {
            WebhookDelivery::post($webhook, WebhookEvent::BackupSuccess->value, [
                'server' => ['id' => 'test-server', 'name' => '[TEST] Production Database', 'database_type' => 'mysql'],
                'backup' => ['id' => 'test-backup'],
                'database' => 'app_production',
                'snapshot' => ['id' => 'test-snapshot', 'filename' => 'app_production-2026-01-01.sql.gz', 'size_bytes' => 1048576, 'started_at' => now()->toIso8601String()],
            ]);
        } catch (\Throwable $e) {
            Log::warning('Test webhook failed', ['webhook_id' => $webhook->id, 'error' => $e->getMessage()]);

            $status = $e instanceof RequestException ? $e->response->status() : null;

            Toast::error(
                $status !== null
                    ? __('Failed to deliver the test webhook: :message', ['message' => "HTTP {$status}"])
                    : __('Failed to deliver the test webhook.'),
                __('Check the Databasement logs for the full error.'),
            );

            return back();
        }

        Toast::success(__('Test webhook delivered to: :webhook', ['webhook' => $webhook->name]));

        return back();
    }
}
