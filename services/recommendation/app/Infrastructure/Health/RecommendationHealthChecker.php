<?php

declare(strict_types=1);

namespace App\Infrastructure\Health;

use App\Models\ProductProjection;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RecommendationHealthChecker
{
    public function __construct(
        private readonly RabbitMqProbe $rabbitMq,
    ) {
    }

    /**
     * @return array{
     *     database: array{ok: bool, latency_ms: float},
     *     index: array{ok: bool, count: int|null, latency_ms: float},
     *     rabbitmq: array{ok: bool, latency_ms: float}
     * }
     */
    public function check(): array
    {
        return [
            'database' => $this->probe(static fn () => DB::select('select 1')),
            'index' => $this->indexProbe(),
            'rabbitmq' => $this->probe(fn () => $this->rabbitMq->check()),
        ];
    }

    /**
     * @param  array<string, array{ok: bool}>  $checks
     */
    public function isHealthy(array $checks): bool
    {
        foreach ($checks as $check) {
            if (! $check['ok']) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{ok: bool, latency_ms: float}
     */
    private function probe(Closure $probe): array
    {
        $startedAt = hrtime(true);

        try {
            $probe();
            $ok = true;
        } catch (Throwable $exception) {
            Log::warning('Recommendation health probe failed', ['exception' => $exception->getMessage()]);
            $ok = false;
        }

        return [
            'ok' => $ok,
            'latency_ms' => round((hrtime(true) - $startedAt) / 1e6, 1),
        ];
    }

    /**
     * @return array{ok: bool, count: int|null, latency_ms: float}
     */
    private function indexProbe(): array
    {
        $startedAt = hrtime(true);

        try {
            $count = ProductProjection::query()->count();
            $ok = true;
        } catch (Throwable $exception) {
            Log::warning('Recommendation index health probe failed', ['exception' => $exception->getMessage()]);
            $count = null;
            $ok = false;
        }

        return [
            'ok' => $ok,
            'count' => $count,
            'latency_ms' => round((hrtime(true) - $startedAt) / 1e6, 1),
        ];
    }
}
