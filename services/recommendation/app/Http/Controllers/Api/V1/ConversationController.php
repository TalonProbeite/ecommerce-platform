<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Auth\AuthUser;
use App\Http\Controllers\Controller;
use App\Models\ConversationMessage;
use App\Recommendation\Services\ConversationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ConversationController extends Controller
{
    public function show(Request $request, string $id, ConversationService $conversations): JsonResponse
    {
        $user = $this->user($request);
        $model = $conversations->findOwned($user->id, $id);
        $messages = $model->messages()->orderBy('id')->get();

        return response()->json([
            'conversation_id' => $model->id,
            'store_id' => $model->store_id,
            'messages' => $messages->map(static fn (ConversationMessage $message): array => [
                'role' => $message->role,
                'content' => $message->content,
                'meta' => $message->meta,
                'created_at' => $message->created_at->toIso8601String(),
            ])->all(),
        ]);
    }

    public function destroy(Request $request, string $id, ConversationService $conversations): Response
    {
        $user = $this->user($request);
        $conversations->delete($user->id, $id);

        return response()->noContent();
    }

    private function user(Request $request): AuthUser
    {
        $user = $request->attributes->get(AuthUser::ATTRIBUTE);

        if (! $user instanceof AuthUser) {
            abort(Response::HTTP_UNAUTHORIZED);
        }

        return $user;
    }
}
