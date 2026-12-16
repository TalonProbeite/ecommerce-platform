<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure;

use App\Infrastructure\ClickHouse\ClickHouseSettings;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ClickHouseSettingsTest extends TestCase
{
    #[Test]
    public function it_reads_settings_from_config_with_safe_defaults(): void
    {
        config([
            'analytics.clickhouse' => [
                'host' => 'clickhouse.local',
                'port' => 8124,
                'database' => 'analytics',
                'username' => 'reader',
                'password' => 'secret',
                'timeout' => 5,
            ],
        ]);

        $settings = ClickHouseSettings::fromConfig();

        self::assertSame('clickhouse.local', $settings->host);
        self::assertSame(8124, $settings->port);
        self::assertSame('analytics', $settings->database);
        self::assertSame('reader', $settings->username);
        self::assertSame('secret', $settings->password);
        self::assertSame(5.0, $settings->timeout);
    }

    #[Test]
    public function it_falls_back_when_config_values_are_missing_or_invalid(): void
    {
        config([
            'analytics.clickhouse' => [
                'host' => '',
                'port' => 'not-an-int',
                'database' => '',
                'username' => '',
                'password' => null,
                'timeout' => 'not-a-number',
            ],
        ]);

        $settings = ClickHouseSettings::fromConfig();

        self::assertSame('clickhouse', $settings->host);
        self::assertSame(8123, $settings->port);
        self::assertSame('analytics', $settings->database);
        self::assertSame('default', $settings->username);
        self::assertSame('', $settings->password);
        self::assertSame(10.0, $settings->timeout);
    }

    #[Test]
    public function it_builds_urls_with_the_database_and_query_parameters(): void
    {
        $settings = new ClickHouseSettings('127.0.0.1', 8123, 'analytics', 'reader', 'secret', 5.0);

        self::assertSame(
            'http://127.0.0.1:8123/?database=analytics',
            $settings->url(),
        );
        self::assertSame(
            'http://127.0.0.1:8123/?database=analytics&param_from=2026-12-01',
            $settings->url(['param_from' => '2026-12-01']),
        );
        self::assertSame(
            'http://127.0.0.1:8123/?param_from=2026-12-01',
            $settings->url(['param_from' => '2026-12-01'], false),
        );
    }

    #[Test]
    public function it_rejects_an_invalid_database_identifier(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid ClickHouse database identifier.');

        new ClickHouseSettings('127.0.0.1', 8123, 'analytics; DROP DATABASE x', 'reader', 'secret', 5.0);
    }

    #[Test]
    public function it_rejects_an_invalid_port(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid ClickHouse port.');

        new ClickHouseSettings('127.0.0.1', 0, 'analytics', 'reader', 'secret', 5.0);
    }

    #[Test]
    public function it_rejects_a_non_positive_timeout(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid ClickHouse timeout.');

        new ClickHouseSettings('127.0.0.1', 8123, 'analytics', 'reader', 'secret', 0.0);
    }
}
