<?php

namespace App\Http\Requests\Web\Configuration;

use App\Models\Webhook;
use Illuminate\Foundation\Http\FormRequest;

class ListWebhooksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Webhook::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
