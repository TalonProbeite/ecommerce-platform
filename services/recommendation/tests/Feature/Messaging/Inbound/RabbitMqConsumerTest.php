<?php

declare(strict_types=1);

namespace Tests\Feature\Messaging\Inbound;

use App\Infrastructure\Messaging\Topology;
use App\Messaging\RoutingKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\EmbeddingsPrompt;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EventFixtures;
use Tests\TestCase;
use Throwable;

final class RabbitMqConsumerTest extends TestCase
{
    use RefreshDatabase;

    private int $embeddingCalls = 0;

    protected function setUp(): void
    {
        if (! filter_var(getenv('RUN_RABBITMQ_TESTS'), FILTER_VALIDATE_BOOLEAN)) {
            $this->markTestSkipped('Set RUN_RABBITMQ_TESTS=1 to run RabbitMQ integration tests.');
        }

        parent::setUp();

        $this->fakeEmbeddings();
        $this->purgeQueues();
    }

    #[Test]
    public function the_command_consumes_a_product_created_event(): void
    {
        $this->publish(
            RoutingKeys::PRODUCT_CREATED,
            (string) json_encode(EventFixtures::payload('product_created'), JSON_THROW_ON_ERROR),
        );

        $this->artisan('recommendation:consume', ['--max-messages' => 1])
            ->assertExitCode(0);

        $this->assertDatabaseHas('product_projections', [
            'product_id' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d',
            'name' => 'Drill',
            'available' => false,
        ]);
        self::assertSame(1, $this->embeddingCalls);
    }

    #[Test]
    public function an_invalid_message_is_dead_lettered(): void
    {
        $body = '{"event_id":';

        $this->publish(RoutingKeys::PRODUCT_CREATED, $body);

        $this->artisan('recommendation:consume', ['--max-messages' => 1])
            ->assertExitCode(0);

        $deadMessage = $this->findInDeadQueue();

        self::assertNotNull($deadMessage);
        self::assertSame($body, $deadMessage->getBody());
        $this->assertDatabaseCount('product_projections', 0);
    }

    private function publish(string $routingKey, string $body): void
    {
        $connection = $this->connect();

        try {
            $channel = $connection->channel();
            Topology::declareInbound($channel);

            $channel->basic_publish(
                new AMQPMessage($body, [
                    'content_type' => 'application/json',
                ]),
                (string) config('inbound.exchange'),
                $routingKey,
            );

            $channel->close();
        } finally {
            $this->close(null, $connection);
        }
    }

    private function findInDeadQueue(): ?AMQPMessage
    {
        $connection = $this->connect();

        try {
            $channel = $connection->channel();
            Topology::declareInbound($channel);

            for ($attempt = 0; $attempt < 20; $attempt++) {
                $message = $channel->basic_get((string) config('inbound.dead_queue'), true);

                if ($message instanceof AMQPMessage) {
                    $channel->close();

                    return $message;
                }

                usleep(100_000);
            }

            $channel->close();

            return null;
        } finally {
            $this->close(null, $connection);
        }
    }

    private function purgeQueues(): void
    {
        $connection = $this->connect();

        try {
            $channel = $connection->channel();
            Topology::declareInbound($channel);
            $channel->queue_purge((string) config('inbound.queue'));
            $channel->queue_purge((string) config('inbound.dead_queue'));
            $channel->close();
        } finally {
            $this->close(null, $connection);
        }
    }

    private function connect(): AMQPStreamConnection
    {
        return new AMQPStreamConnection(
            (string) config('rabbitmq.host'),
            (int) config('rabbitmq.port'),
            (string) config('rabbitmq.user'),
            (string) config('rabbitmq.password'),
            (string) config('rabbitmq.vhost'),
            connection_timeout: (float) config('rabbitmq.connection_timeout'),
            read_write_timeout: (float) config('rabbitmq.read_write_timeout'),
            keepalive: true,
            heartbeat: (int) config('rabbitmq.heartbeat'),
            channel_rpc_timeout: (float) config('rabbitmq.channel_rpc_timeout'),
        );
    }

    private function close(?AMQPChannel $channel = null, ?AMQPStreamConnection $connection = null): void
    {
        try {
            $channel?->close();
        } catch (Throwable) {
        }

        try {
            $connection?->close();
        } catch (Throwable) {
        }
    }

    private function fakeEmbeddings(): void
    {
        $this->embeddingCalls = 0;

        Embeddings::fake(function (EmbeddingsPrompt $prompt): array {
            $this->embeddingCalls++;

            return array_map(
                fn (string $input): array => $this->vector(crc32($input) % 16),
                $prompt->inputs,
            );
        });
    }

    /**
     * @return array<int, float>
     */
    private function vector(int $index): array
    {
        $vector = array_fill(0, 768, 0.0);
        $vector[$index] = 1.0;

        return $vector;
    }
}
