<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Recommendation\Contracts\ProductIndex;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class ReindexProductIndex implements ShouldQueue
{
    use Queueable;

    public function handle(ProductIndex $index): void
    {
        $index->reindex();
    }
}
