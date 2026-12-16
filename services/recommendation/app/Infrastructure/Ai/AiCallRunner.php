<?php

declare(strict_types=1);

namespace App\Infrastructure\Ai;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs Gemini calls with a bounded number of retries.
 *
 * Only transient provider and transport failures are retried. Invalid
 * credentials and other client errors are surfaced immediately. Logs never
 * contain prompts or user message text.
 */
final readonly class AiCallRunner
{
    private const int MAX_ATTEMPTS_LIMIT = 5;

    public function __construct(
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @template T
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(Closure $callback, string $operation): mixed
    {
        /** @var T $result */
        $result = retry(
            $this->maxAttempts(),
            $callback,
            $this->retryDelayMilliseconds(),
            function (Throwable $exception) use ($operation): bool {
                if (! $this->isRetryable($exception)) {
                    return false;
                }

                $this->logger->warning('Gemini call failed; retrying.', [
                    'operation' => $operation,
                    'exception_class' => $exception::class,
                ]);

                return true;
            },
        );

        return $result;
    }

    private function maxAttempts(): int
    {
        return max(
            1,
            min(
                self::MAX_ATTEMPTS_LIMIT,
                (int) config('recommendation.ai_max_attempts', 3),
            ),
        );
    }

    private function retryDelayMilliseconds(): int
    {
        return max(0, (int) config('recommendation.ai_retry_delay_ms', 200));
    }

    private function isRetryable(Throwable $exception): bool
    {
        if ($exception instanceof RateLimitedException
            || $exception instanceof ProviderOverloadedException
            || $exception instanceof ProviderConnectionException
            || $exception instanceof ConnectionException) {
            return true;
        }

        if ($exception instanceof RequestException) {
            return $exception->response->status() === 429
                || $exception->response->serverError();
        }

        return false;
    }
}
