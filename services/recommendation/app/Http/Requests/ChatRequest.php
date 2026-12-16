<?php

declare(strict_types=1);

namespace App\Http\Requests;

final class ChatRequest extends ApiFormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:500'],
            'store_id' => ['required', 'uuid'],
            'conversation_id' => ['nullable', 'uuid'],
            'limit' => ['nullable', 'integer', 'between:1,20'],
        ];
    }
}
