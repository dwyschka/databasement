<?php

namespace App\Http\Requests\Web\Configuration;

use App\Http\Requests\Web\Configuration\Concerns\ValidatesCronExpressions;
use App\Http\Requests\Web\Configuration\Concerns\ValidatesScheduleWebhooks;
use App\Models\BackupSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateBackupScheduleRequest extends FormRequest
{
    use ValidatesCronExpressions, ValidatesScheduleWebhooks;

    public function authorize(): bool
    {
        return $this->user()->can('create', BackupSchedule::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('backup_schedules', 'name')],
            'expression' => ['nullable', 'string', 'max:100', $this->cronRule()],
            ...$this->scheduleWebhookRules(),
        ];
    }

    public function name(): string
    {
        return (string) $this->validated('name');
    }

    public function expression(): ?string
    {
        return $this->cronExpression();
    }
}
