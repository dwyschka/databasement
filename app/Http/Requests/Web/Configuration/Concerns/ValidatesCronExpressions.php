<?php

namespace App\Http\Requests\Web\Configuration\Concerns;

use Closure;
use Cron\CronExpression;

trait ValidatesCronExpressions
{
    /**
     * A missing expression is valid: the schedule then never fires on its own.
     */
    protected function cronRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            if (! is_string($value) || ! CronExpression::isValidExpression($value)) {
                $fail(__('Invalid cron expression.'));
            }
        };
    }

    /**
     * The submitted expression, with an empty one normalised to null (= manual only).
     */
    protected function cronExpression(): ?string
    {
        $expression = $this->validated('expression');

        return is_string($expression) && trim($expression) !== '' ? $expression : null;
    }
}
