<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Messaging\AmqpConnectionFactoryInterface;
use App\Messaging\MessageOutcome;
use App\Messaging\MessageRouter;
use App\Messaging\Topology;
use Illuminate\Console\Command;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use Psr\Log\LoggerInterface;
use Throwable;

final class AnalyticsConsumeCommand extends Command
{
    protected $signature = 'analytics:consume
                            {--max-messages= : Stop after processing the given number of messages}';

    protected $description = 'Consume analytics events from RabbitMQ';

    private bool $shouldStop = false;

    public function handle(
        MessageRouter $router,
        AmqpConnectionFactoryInterface $connections,
        LoggerInterface $logger,
    ): int {
        $this->registerSignalHandlers($logger);

        $maxMessages = $this->maxMessages();
        $processed = 0;

        $queue = (string) config('rabbitmq.inbound.queue', Topology::QUEUE_NAME);
        $prefetch = (int) config('rabbitmq.inbound.prefetch', 1);
        $retryDelayMs = (int) config('rabbitmq.inbound.retry_delay_ms', 500);
        $reconnectDelayMs = (int) config('rabbitmq.inbound.reconnect_delay_ms', 1000);
        $waitTimeout = (float) config('rabbitmq.inbound.wait_timeout', 1.0);

        while (! $this->shouldStop && ! $this->limitReached($maxMessages, $processed)) {
            $connection = null;
            $channel = null;

            try {
                $connection = $connections->connect();
                $channel = $connection->channel();

                Topology::declareInbound($channel);
                $channel->basic_qos(0, $prefetch, false);

                $channel->basic_consume(
                    $queue,
                    '',
                    false,
                    false,
                    false,
                    false,
                    function (AMQPMessage $message) use (
                        $router,
                        $retryDelayMs,
                        &$processed,
                    ): void {
                        $outcome = $router->dispatch($message);
                        match ($outcome) {
                            MessageOutcome::Ack => $message->ack(),
                            MessageOutcome::Reject => $message->reject(false),
                            MessageOutcome::Retry => $this->retryLater($message, $retryDelayMs),
                        };

                        $processed++;
                        app()->forgetScopedInstances();
                    },
                );

                while ($channel->is_consuming()) {
                    if ($this->shouldStop || $this->limitReached($maxMessages, $processed)) {
                        break;
                    }

                    try {
                        $channel->wait(null, false, $waitTimeout);
                    } catch (AMQPTimeoutException) {
                        continue;
                    }
                }
            } catch (Throwable $exception) {
                if ($this->shouldStop) {
                    break;
                }

                $logger->error('Analytics consumer connection failed; reconnecting.', [
                    'queue' => $queue,
                    'exception' => $exception,
                ]);

                if ($reconnectDelayMs > 0) {
                    usleep($reconnectDelayMs * 1000);
                }
            } finally {
                $this->close($channel, $connection);
            }
        }

        return self::SUCCESS;
    }

    private function maxMessages(): ?int
    {
        $value = $this->option('max-messages');

        if ($value === null || $value === '') {
            return null;
        }

        return max(0, (int) $value);
    }

    private function limitReached(?int $maxMessages, int $processed): bool
    {
        return $maxMessages !== null && $processed >= $maxMessages;
    }

    private function retryLater(AMQPMessage $message, int $delayMs): void
    {
        $message->reject(true);

        if ($delayMs > 0) {
            usleep($delayMs * 1000);
        }
    }

    private function close(?AMQPChannel $channel, ?AMQPStreamConnection $connection): void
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

    private function registerSignalHandlers(LoggerInterface $logger): void
    {
        if (! extension_loaded('pcntl')) {
            return;
        }

        pcntl_async_signals(true);

        pcntl_signal(SIGTERM, function () use ($logger): void {
            $logger->info('Received SIGTERM; stopping analytics consumer after the current message.');
            $this->shouldStop = true;
        });

        pcntl_signal(SIGINT, function () use ($logger): void {
            $logger->info('Received SIGINT; stopping analytics consumer after the current message.');
            $this->shouldStop = true;
        });
    }
}
