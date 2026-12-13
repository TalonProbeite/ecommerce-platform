<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Conversation;
use Illuminate\Console\Command;

final class RecommendationPruneCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'recommendation:prune';

    /**
     * @var string
     */
    protected $description = 'Delete expired recommendation conversations';

    public function handle(): int
    {
        $pruned = (new Conversation())->pruneAll();

        $this->info(sprintf('Pruned %d conversation(s).', $pruned));

        return self::SUCCESS;
    }
}
