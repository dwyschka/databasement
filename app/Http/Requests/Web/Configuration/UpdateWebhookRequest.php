<?php

namespace App\Http\Requests\Web\Configuration;

use App\Http\Requests\Web\Configuration\Concerns\SavesWebhook;
use App\Models\Webhook;
use Illuminate\Foundation\Http\FormRequest;

class UpdateWebhookRequest extends FormRequest
{
    use SavesWebhook;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->webhook());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->webhookRules($this->webhook());
    }

    public function webhook(): Webhook
    {
        /** @var Webhook */
        return $this->route('webhook');
    }
}
