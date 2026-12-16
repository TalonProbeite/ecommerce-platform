<?php

declare(strict_types=1);

namespace Tests\Support;

use JsonException;
use RuntimeException;

final class EventFixtures
{
    /**
     * @return array<string, mixed>
     */
    public static function payload(string $name): array
    {
        $path = base_path('tests/Fixtures/Messaging/' . $name . '.json');

        if (! is_file($path)) {
            throw new RuntimeException(sprintf('Event fixture "%s" was not found.', $path));
        }

        try {
            /** @var array<string, mixed> $payload */
            $payload = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException(sprintf('Event fixture "%s" is not valid JSON.', $path), 0, $exception);
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function payloadWith(string $name, array $overrides): array
    {
        return array_merge(self::payload($name), $overrides);
    }

    private function __construct()
    {
    }
}
