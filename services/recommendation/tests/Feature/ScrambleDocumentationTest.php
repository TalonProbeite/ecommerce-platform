<?php

declare(strict_types=1);

namespace Tests\Feature;

use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ScrambleDocumentationTest extends TestCase
{
    #[Test]
    public function it_documents_every_recommendation_endpoint(): void
    {
        $this->withoutMiddleware(RestrictedDocsAccess::class);

        $response = $this->getJson('/docs/api.json')->assertOk();

        /** @var list<string> $paths */
        $paths = array_keys($response->json('paths') ?? []);

        self::assertContains('/recommendations/chat', $paths);
        self::assertContains('/recommendations/conversations/{id}', $paths);
        self::assertContains('/recommendations/health', $paths);
        self::assertContains('/recommendations/reindex', $paths);
    }
}
