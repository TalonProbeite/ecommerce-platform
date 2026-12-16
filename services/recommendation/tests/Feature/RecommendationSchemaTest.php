<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\ProductProjection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecommendationSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_pgvector_extension_is_available(): void
    {
        $this->assertTrue(
            (bool) DB::selectOne("select count(*) as total from pg_extension where extname = 'vector'")->total,
        );
    }

    public function test_product_projections_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('product_projections', [
            'product_id',
            'store_id',
            'name',
            'description',
            'price_per_hour',
            'deposit_amount',
            'is_active',
            'available',
            'search_text',
            'embedding_hash',
            'embedding_model',
            'embedding',
            'source_updated_at',
            'deleted_at',
            'created_at',
            'updated_at',
        ]));

        $columnTypes = DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->where('table_name', 'product_projections')
            ->pluck('data_type', 'column_name');

        $this->assertSame('bigint', $columnTypes['price_per_hour']);
        $this->assertSame('bigint', $columnTypes['deposit_amount']);
        $this->assertSame('boolean', $columnTypes['is_active']);
        $this->assertSame('boolean', $columnTypes['available']);
        $this->assertSame('USER-DEFINED', $columnTypes['embedding']);

        $embeddingType = DB::selectOne(
            "select format_type(atttypid, atttypmod) as type
             from pg_attribute
             where attrelid = 'product_projections'::regclass and attname = 'embedding'",
        )->type;

        $this->assertSame('vector(768)', $embeddingType);
    }

    public function test_product_projections_has_hnsw_cosine_and_lookup_indexes(): void
    {
        $indexes = DB::table('pg_indexes')
            ->where('schemaname', 'public')
            ->where('tablename', 'product_projections')
            ->pluck('indexdef')
            ->implode("\n");

        $this->assertMatchesRegularExpression(
            '/using hnsw \(embedding vector_cosine_ops\)/i',
            $indexes,
        );

        $this->assertMatchesRegularExpression(
            '/\(store_id, is_active, available\)/i',
            $indexes,
        );
    }

    public function test_product_projection_can_store_and_read_a_vector(): void
    {
        $embedding = array_fill(0, 768, 0.125);

        $projection = ProductProjection::create([
            'product_id' => (string) Str::uuid7(),
            'store_id' => (string) Str::uuid7(),
            'name' => 'DSLR camera',
            'description' => 'Full-frame camera with a prime lens.',
            'price_per_hour' => 1500,
            'deposit_amount' => 10000,
            'is_active' => true,
            'available' => true,
            'search_text' => 'dslr camera full-frame prime lens',
            'embedding_hash' => hash('sha256', 'dslr-camera'),
            'embedding_model' => 'gemini-embedding-001',
            'embedding' => $embedding,
            'source_updated_at' => now(),
        ]);

        $fresh = ProductProjection::query()->findOrFail($projection->product_id);

        $this->assertIsArray($fresh->embedding);
        $this->assertCount(768, $fresh->embedding);
        $this->assertSame(0.125, $fresh->embedding[0]);
        $this->assertSame(1500, $fresh->price_per_hour);
        $this->assertSame(10000, $fresh->deposit_amount);
        $this->assertTrue($fresh->is_active);
        $this->assertTrue($fresh->available);
    }

    public function test_conversation_and_messages_are_persisted(): void
    {
        $conversation = Conversation::create([
            'user_id' => (string) Str::uuid7(),
            'store_id' => (string) Str::uuid7(),
            'last_activity_at' => now(),
            'expires_at' => now()->addHour(),
        ]);

        $this->assertTrue(Str::isUuid($conversation->id));
        $this->assertSame('7', substr($conversation->id, 14, 1));

        $message = $conversation->messages()->create([
            'role' => 'user',
            'content' => 'I need a camera for tomorrow.',
            'meta' => ['source' => 'chat'],
        ]);

        $this->assertInstanceOf(ConversationMessage::class, $message);
        $this->assertSame($conversation->id, $message->conversation_id);
        $this->assertSame(['source' => 'chat'], $message->fresh()->meta);
        $this->assertNotNull($message->fresh()->created_at);
        $this->assertSame(1, $conversation->messages()->count());
    }
}
