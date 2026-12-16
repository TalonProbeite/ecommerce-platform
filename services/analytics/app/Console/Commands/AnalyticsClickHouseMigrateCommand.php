<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Infrastructure\ClickHouse\ClickHouseMigrator;
use Illuminate\Console\Command;

final class AnalyticsClickHouseMigrateCommand extends Command
{
    protected $signature = 'analytics:clickhouse:migrate';

    protected $description = 'Apply pending ClickHouse SQL migrations';

    public function handle(ClickHouseMigrator $migrator): int
    {
        $applied = $migrator->migrate(database_path('clickhouse'));

        if ($applied === []) {
            $this->info('ClickHouse migrations are already up to date.');

            return self::SUCCESS;
        }

        foreach ($applied as $version) {
            $this->info(sprintf('Applied ClickHouse migration: %s', $version));
        }

        return self::SUCCESS;
    }
}
