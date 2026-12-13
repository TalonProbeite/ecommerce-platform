<?php

declare(strict_types=1);

namespace App\Recommendation\Services;

use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Recommendation\DTO\ChatMessage;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ConversationService
{
    public function create(string $userId, string $storeId): Conversation
    {
        $now = now();

        return Conversation::create([
            'user_id' => $userId,
            'store_id' => $storeId,
            'last_activity_at' => $now,
            'expires_at' => $now->copy()->addHours(Conversation::ABSOLUTE_TTL_HOURS),
        ]);
    }

    public function findActive(string $userId, string $id): Conversation
    {
        $this->assertUuid($id);

        $now = now();

        return Conversation::query()
            ->where('user_id', $userId)
            ->whereKey($id)
            ->where('expires_at', '>', $now)
            ->where('last_activity_at', '>', $now->copy()->subMinutes(Conversation::IDLE_TTL_MINUTES))
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    public function append(
        Conversation $conversation,
        string $role,
        string $content,
        ?array $meta = null,
    ): ConversationMessage {
        return DB::transaction(function () use ($conversation, $role, $content, $meta): ConversationMessage {
            $message = $conversation->messages()->create([
                'role' => $role,
                'content' => $content,
                'meta' => $meta,
            ]);

            $conversation->forceFill(['last_activity_at' => now()])->save();

            return $message;
        });
    }

    /**
     * @return list<ChatMessage>
     */
    public function recentHistory(Conversation $conversation): array
    {
        $messages = $conversation->messages()
            ->orderByDesc('id')
            ->limit(Conversation::HISTORY_LIMIT)
            ->get()
            ->reverse();

        $history = [];

        foreach ($messages as $message) {
            $history[] = new ChatMessage(
                role: $message->role,
                content: mb_substr($message->content, 0, Conversation::CONTENT_MAX_LENGTH),
            );
        }

        return $history;
    }

    public function delete(string $userId, string $id): void
    {
        $this->findOwned($userId, $id)->delete();
    }

    private function findOwned(string $userId, string $id): Conversation
    {
        $this->assertUuid($id);

        return Conversation::query()
            ->where('user_id', $userId)
            ->whereKey($id)
            ->firstOrFail();
    }

    private function assertUuid(string $id): void
    {
        if (! Str::isUuid($id)) {
            throw (new ModelNotFoundException())->setModel(Conversation::class, [$id]);
        }
    }
}
