<?php

namespace App\Http\Requests\Web\Configuration;

use App\Models\Webhook;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Send a sample payload to a stored webhook.
 */
class CreateWebhookTestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', Webhook::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
