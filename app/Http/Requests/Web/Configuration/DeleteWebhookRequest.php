<?php

namespace App\Http\Requests\Web\Configuration;

use App\Models\Webhook;
use Illuminate\Foundation\Http\FormRequest;

class DeleteWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('delete', $this->webhook());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function webhook(): Webhook
    {
        /** @var Webhook */
        return $this->route('webhook');
    }
}
