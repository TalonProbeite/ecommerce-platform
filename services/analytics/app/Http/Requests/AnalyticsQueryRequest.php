<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Contracts\Validation\ValidationRule;

final class AnalyticsQueryRequest extends ApiFormRequest
{
    private const string ISO_8601_PATTERN = '/^\d{4}-\d{2}-\d{2}(?:T\d{2}:\d{2}(?::\d{2}(?:\.\d{1,9})?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/';

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'string', 'date', 'regex:' . self::ISO_8601_PATTERN],
            'to' => ['required', 'string', 'date', 'regex:' . self::ISO_8601_PATTERN],
            'group' => ['nullable', 'string', 'in:day,week,month'],
            'store_id' => ['nullable', 'string', 'uuid'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $from = AnalyticsDateBoundary::from((string) $this->query('from'));
            $to = AnalyticsDateBoundary::to((string) $this->query('to'));

            if ($from->greaterThan($to)) {
                $validator->errors()->add('to', 'The to field must be greater than or equal to from.');
            }
        });
    }
}
