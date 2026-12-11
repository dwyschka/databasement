<?php

namespace App\Http\Requests\Web\Configuration;

use App\Http\Requests\Web\Configuration\Concerns\SavesWebhook;
use App\Models\Webhook;
use Illuminate\Foundation\Http\FormRequest;

class CreateWebhookRequest extends FormRequest
{
    use SavesWebhook;

    public function authorize(): bool
    {
        return $this->user()->can('manage', Webhook::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->webhookRules();
    }
}
