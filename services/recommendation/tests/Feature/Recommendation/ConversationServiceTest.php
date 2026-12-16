<?php

declare(strict_types=1);

namespace Tests\Feature\Recommendation;

use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Recommendation\DTO\ChatMessage;
use App\Recommendation\Services\ConversationService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ConversationServiceTest extends TestCase
{
    use RefreshDatabase;

    private ConversationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-01-01 12:00:00'));

        $this->service = $this->app->make(ConversationService::class);
    }

    #[Test]
    public function create_sets_last_activity_and_absolute_expiry(): void
    {
        $userId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();

        $conversation = $this->service->create($userId, $storeId);

        self::assertSame($userId, $conversation->user_id);
        self::assertSame($storeId, $conversation->store_id);
        self::assertTrue($conversation->last_activity_at->equalTo(Carbon::parse('2026-01-01 12:00:00')));
        self::assertTrue($conversation->expires_at->equalTo(Carbon::parse('2026-01-02 12:00:00')));
        self::assertTrue(Str::isUuid($conversation->id));
    }

    #[Test]
    public function find_active_returns_own_conversation_until_idle_ttl_expires(): void
    {
        $userId = (string) Str::uuid7();
        $conversation = $this->service->create($userId, (string) Str::uuid7());

        $this->travel(29)->minutes();
        self::assertTrue($this->service->findActive($userId, $conversation->id)->is($conversation));

        $this->travel(1)->minutes();
        $this->expectException(ModelNotFoundException::class);
        $this->service->findActive($userId, $conversation->id);
    }

    #[Test]
    public function find_active_rejects_a_conversation_past_absolute_expiry(): void
    {
        $userId = (string) Str::uuid7();
        $conversation = $this->service->create($userId, (string) Str::uuid7());

        Conversation::query()->whereKey($conversation->id)->update([
            'last_activity_at' => now(),
            'expires_at' => now()->subMinute(),
        ]);

        $this->expectException(ModelNotFoundException::class);
        $this->service->findActive($userId, $conversation->id);
    }

    #[Test]
    public function find_active_rejects_a_conversation_owned_by_another_user(): void
    {
        $ownerId = (string) Str::uuid7();
        $otherUserId = (string) Str::uuid7();
        $conversation = $this->service->create($ownerId, (string) Str::uuid7());

        $this->expectException(ModelNotFoundException::class);
        $this->service->findActive($otherUserId, $conversation->id);
    }

    #[Test]
    public function find_active_rejects_an_invalid_conversation_id(): void
    {
        $this->expectException(ModelNotFoundException::class);
        $this->service->findActive((string) Str::uuid7(), 'not-a-uuid');
    }

    #[Test]
    public function append_creates_a_message_and_updates_activity_without_moving_expiry(): void
    {
        $userId = (string) Str::uuid7();
        $conversation = $this->service->create($userId, (string) Str::uuid7());
        $expiresAt = $conversation->expires_at->copy();

        $this->travel(5)->minutes();

        $message = $this->service->append($conversation, 'user', 'I need a camera.', ['source' => 'chat']);

        self::assertInstanceOf(ConversationMessage::class, $message);
        self::assertSame($conversation->id, $message->conversation_id);
        self::assertSame('user', $message->role);
        self::assertSame('I need a camera.', $message->content);
        self::assertSame(['source' => 'chat'], $message->fresh()?->meta);

        $conversation->refresh();

        self::assertTrue($conversation->last_activity_at->equalTo(Carbon::parse('2026-01-01 12:05:00')));
        self::assertTrue($conversation->expires_at->equalTo($expiresAt));
    }

    #[Test]
    public function recent_history_returns_the_last_six_messages_in_chronological_order(): void
    {
        $conversation = $this->service->create((string) Str::uuid7(), (string) Str::uuid7());

        for ($i = 1; $i <= 8; $i++) {
            $this->service->append($conversation, $i % 2 === 0 ? 'assistant' : 'user', 'message-' . $i);
        }

        $history = $this->service->recentHistory($conversation);

        self::assertCount(6, $history);
        self::assertContainsOnlyInstancesOf(ChatMessage::class, $history);
        self::assertSame(
            ['message-3', 'message-4', 'message-5', 'message-6', 'message-7', 'message-8'],
            array_map(static fn (ChatMessage $message): string => $message->content, $history),
        );
        self::assertSame('assistant', $history[1]->role);
    }

    #[Test]
    public function recent_history_truncates_long_message_content(): void
    {
        $conversation = $this->service->create((string) Str::uuid7(), (string) Str::uuid7());
        $longContent = str_repeat('a', Conversation::CONTENT_MAX_LENGTH + 500);

        $this->service->append($conversation, 'user', $longContent);

        $history = $this->service->recentHistory($conversation);

        self::assertCount(1, $history);
        self::assertSame(Conversation::CONTENT_MAX_LENGTH, mb_strlen($history[0]->content));
    }

    #[Test]
    public function delete_removes_the_conversation_and_cascades_to_messages(): void
    {
        $userId = (string) Str::uuid7();
        $conversation = $this->service->create($userId, (string) Str::uuid7());
        $this->service->append($conversation, 'user', 'first');
        $this->service->append($conversation, 'assistant', 'second');

        $this->service->delete($userId, $conversation->id);

        self::assertNull(Conversation::query()->find($conversation->id));
        self::assertSame(0, ConversationMessage::query()->where('conversation_id', $conversation->id)->count());
    }

    #[Test]
    public function delete_rejects_a_conversation_owned_by_another_user(): void
    {
        $conversation = $this->service->create((string) Str::uuid7(), (string) Str::uuid7());

        try {
            $this->service->delete((string) Str::uuid7(), $conversation->id);
            self::fail('Expected ModelNotFoundException.');
        } catch (ModelNotFoundException) {
            self::assertNotNull(Conversation::query()->find($conversation->id));
        }
    }

    #[Test]
    public function prune_removes_idle_and_expired_conversations_with_their_messages(): void
    {
        $active = $this->service->create((string) Str::uuid7(), (string) Str::uuid7());
        $expired = $this->service->create((string) Str::uuid7(), (string) Str::uuid7());
        $idle = $this->service->create((string) Str::uuid7(), (string) Str::uuid7());

        $this->service->append($active, 'user', 'active');
        $this->service->append($expired, 'user', 'expired');
        $this->service->append($idle, 'user', 'idle');

        Conversation::query()->whereKey($expired->id)->update([
            'last_activity_at' => now(),
            'expires_at' => now()->subMinute(),
        ]);

        Conversation::query()->whereKey($idle->id)->update([
            'last_activity_at' => now()->subMinutes(Conversation::IDLE_TTL_MINUTES + 1),
            'expires_at' => now()->addHour(),
        ]);

        $this->artisan('recommendation:prune')
            ->expectsOutput('Pruned 2 conversation(s).')
            ->assertSuccessful();

        self::assertNotNull(Conversation::query()->find($active->id));
        self::assertNull(Conversation::query()->find($expired->id));
        self::assertNull(Conversation::query()->find($idle->id));

        self::assertSame(1, ConversationMessage::query()->where('conversation_id', $active->id)->count());
        self::assertSame(0, ConversationMessage::query()->where('conversation_id', $expired->id)->count());
        self::assertSame(0, ConversationMessage::query()->where('conversation_id', $idle->id)->count());
    }

    #[Test]
    public function prune_command_is_scheduled_every_ten_minutes(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('recommendation:prune')
            ->expectsOutputToContain('*/10 * * * *')
            ->assertSuccessful();
    }
}
