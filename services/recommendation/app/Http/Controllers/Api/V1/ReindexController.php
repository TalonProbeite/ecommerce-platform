<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\ReindexProductIndex;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class ReindexController extends Controller
{
    public function __invoke(): JsonResponse
    {
        ReindexProductIndex::dispatch();

        return response()->json(['status' => 'queued'], Response::HTTP_ACCEPTED);
    }
}
