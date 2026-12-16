<?php

declare(strict_types=1);

namespace App\Messaging;

use App\Messaging\Exceptions\InvalidMessageException;
use App\Messaging\Exceptions\UnknownRoutingKeyException;
use JsonException;
use PhpAmqpLib\Message\AMQPMessage;
use Psr\Log\LoggerInterface;
use stdClass;
use Throwable;

final readonly class MessageRouter
{
    public function __construct(
        private HandlerRegistry $registry,
        private LoggerInterface $logger,
    ) {
    }

    public function dispatch(AMQPMessage $message): MessageOutcome
    {
        $routingKey = $message->getRoutingKey() ?? '';
        $messageId = $message->has('message_id') ? (string) $message->get('message_id') : null;
        $eventId = null;

        try {
            $handler = $this->registry->get($routingKey);
            $rawBody = $message->getBody();

            try {
                $decoded = json_decode($rawBody, false, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new InvalidMessageException([], sprintf('Failed to decode JSON: %s', $exception->getMessage()), $exception);
            }

            if (! $decoded instanceof stdClass) {
                throw new InvalidMessageException([], 'Message body must be a JSON object.');
            }

            try {
                /** @var array<array-key, mixed> $payload */
                $payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new InvalidMessageException([], sprintf('Failed to decode JSON payload: %s', $exception->getMessage()), $exception);
            }

            if (isset($payload['event_id']) && is_string($payload['event_id'])) {
                $eventId = $payload['event_id'];
            }

            if (isset($payload['schema_version']) && $payload['schema_version'] !== 1) {
                throw new InvalidMessageException(
                    ['schema_version' => ['Only schema_version 1 is supported.']],
                    'Unsupported schema version.',
                );
            }

            $handler->handle($payload);

            $this->logger->info(
                'Analytics event handled successfully.',
                $this->buildLogContext($routingKey, $messageId, $eventId),
            );

            return MessageOutcome::Ack;
        } catch (InvalidMessageException | UnknownRoutingKeyException $exception) {
            $this->logger->warning(
                $exception->getMessage(),
                $this->buildLogContext($routingKey, $messageId, $eventId, [
                    'exception' => $exception,
                ]),
            );

            return MessageOutcome::Reject;
        } catch (Throwable $exception) {
            $this->logger->error(
                $exception->getMessage(),
                $this->buildLogContext($routingKey, $messageId, $eventId, [
                    'exception' => $exception,
                ]),
            );

            return MessageOutcome::Retry;
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function buildLogContext(
        string $routingKey,
        ?string $messageId,
        ?string $eventId,
        array $extra = [],
    ): array {
        $context = ['routing_key' => $routingKey];

        if ($messageId !== null) {
            $context['message_id'] = $messageId;
        }

        if ($eventId !== null) {
            $context['event_id'] = $eventId;
        }

        return array_merge($context, $extra);
    }
}
