<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Auth\AuthUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChatRequest;
use App\Http\Resources\ProductResource;
use App\Recommendation\Services\RecommendationService;
use Illuminate\Http\JsonResponse;

final class ChatController extends Controller
{
    public function __invoke(ChatRequest $request, RecommendationService $service): JsonResponse
    {
        $user = $request->attributes->get(AuthUser::ATTRIBUTE);

        if (! $user instanceof AuthUser) {
            abort(401);
        }

        $validated = $request->validated();

        $result = $service->chat(
            userId: $user->id,
            storeId: (string) $validated['store_id'],
            message: (string) $validated['message'],
            conversationId: isset($validated['conversation_id'])
                ? (string) $validated['conversation_id']
                : null,
            limit: isset($validated['limit']) ? (int) $validated['limit'] : null,
        );

        return response()->json([
            'conversation_id' => $result->conversationId,
            'answer' => $result->answer,
            'extracted_filters' => $result->extractedFilters,
            'products' => ProductResource::collection($result->products)->resolve($request),
        ]);
    }
}
