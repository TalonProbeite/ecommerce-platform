<?php

declare(strict_types=1);

namespace App\Messaging;

use App\Messaging\Exceptions\InvalidMessageException;
use Illuminate\Support\Facades\Validator;

final class PayloadValidator
{
    /**
     * @param  array<array-key, mixed>  $payload
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     *
     * @throws InvalidMessageException
     */
    public static function validate(array $payload, array $rules): array
    {
        $validator = Validator::make($payload, $rules);

        if ($validator->fails()) {
            $errors = array_map(array_values(...), $validator->errors()->toArray());

            throw new InvalidMessageException($errors);
        }

        return $validator->validated();
    }

    private function __construct()
    {
    }
}
