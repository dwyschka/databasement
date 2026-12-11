<?php

namespace App\Http\Requests\Api\V1;

use Cron\CronExpression;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveBackupScheduleRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var \App\Models\BackupSchedule|null $schedule */
        $schedule = $this->route('backup_schedule');
        $scheduleId = $schedule?->id;

        return [
            'name' => ['required', 'string', 'max:255', 'unique:backup_schedules,name,'.$scheduleId],
            'expression' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $this->validateCronExpression($validator);
        });
    }

    /**
     * A missing expression makes the schedule manual only, so only a submitted
     * one has to be a valid cron expression.
     */
    private function validateCronExpression(Validator $validator): void
    {
        $expression = $this->input('expression');

        if ($expression === null || $expression === '') {
            return;
        }

        if (! is_string($expression) || ! CronExpression::isValidExpression($expression)) {
            $validator->errors()->add('expression', 'The expression is not a valid cron expression.');
        }
    }

    /**
     * The submitted expression, with an empty one normalised to null (= manual only).
     */
    public function expression(): ?string
    {
        $expression = $this->input('expression');

        return is_string($expression) && trim($expression) !== '' ? $expression : null;
    }
}
