<?php

namespace App\Http\Requests\Web\Configuration;

use App\Http\Requests\Web\Configuration\Concerns\ValidatesCronExpressions;
use App\Models\BackupSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBackupScheduleRequest extends FormRequest
{
    use ValidatesCronExpressions;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->schedule());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('backup_schedules', 'name')->ignore($this->schedule()->id)],
            'expression' => ['nullable', 'string', 'max:100', $this->cronRule()],
            'webhook_ids' => ['nullable', 'array'],
            'webhook_ids.*' => ['string', 'exists:webhooks,id'],
        ];
    }

    public function schedule(): BackupSchedule
    {
        /** @var BackupSchedule */
        return $this->route('schedule');
    }

    public function name(): string
    {
        return (string) $this->validated('name');
    }

    public function expression(): ?string
    {
        return $this->cronExpression();
    }

    /**
     * The webhooks called when this schedule runs.
     *
     * @return array<int, string>
     */
    public function webhookIds(): array
    {
        /** @var array<int, string> */
        return array_values(array_filter((array) $this->validated('webhook_ids', []), 'is_string'));
    }
}
