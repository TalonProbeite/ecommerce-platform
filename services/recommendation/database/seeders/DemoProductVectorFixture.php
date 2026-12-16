<?php

declare(strict_types=1);

namespace Database\Seeders;

use JsonException;
use RuntimeException;

/**
 * Loads precomputed Gemini embeddings for the deterministic DEMO catalog.
 *
 * The fixture is generated with the same embedding model and dimensions used
 * by the recommendation runtime, so seeding does not call an external API.
 *
 * @phpstan-type Fixture array{
 *     model: string,
 *     dimensions: int,
 *     vectors: array<string, list<float>>
 * }
 */
final class DemoProductVectorFixture
{
    public const DIMENSIONS = 768;

    private const PATH = __DIR__ . '/data/demo_product_embeddings.json.gz';

    /**
     * @return Fixture
     */
    public function load(): array
    {
        $encoded = file_get_contents(self::PATH);

        if ($encoded === false) {
            throw new RuntimeException('Unable to read DEMO product embedding fixture.');
        }

        $decoded = gzdecode($encoded);

        if ($decoded === false) {
            throw new RuntimeException('Unable to decompress DEMO product embedding fixture.');
        }

        try {
            $payload = json_decode($decoded, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('DEMO product embedding fixture is not valid JSON.', 0, $exception);
        }

        if (! is_array($payload)) {
            throw new RuntimeException('DEMO product embedding fixture must decode to an object.');
        }

        $model = $payload['model'] ?? null;
        $dimensions = $payload['dimensions'] ?? null;
        $vectors = $payload['vectors'] ?? null;

        if (! is_string($model) || trim($model) === '') {
            throw new RuntimeException('DEMO product embedding fixture has no model.');
        }

        if ($dimensions !== self::DIMENSIONS) {
            throw new RuntimeException('DEMO product embedding fixture has an unexpected dimensions value.');
        }

        if (! is_array($vectors)) {
            throw new RuntimeException('DEMO product embedding fixture has no vectors.');
        }

        /** @var array<string, list<float>> $validated */
        $validated = [];

        foreach ($vectors as $productId => $vector) {
            if (! is_string($productId) || ! is_array($vector) || count($vector) !== self::DIMENSIONS) {
                throw new RuntimeException('DEMO product embedding fixture contains an invalid vector.');
            }

            $values = [];

            foreach ($vector as $value) {
                if (! is_int($value) && ! is_float($value)) {
                    throw new RuntimeException('DEMO product embedding fixture contains a non-numeric value.');
                }

                $values[] = (float) $value;
            }

            $validated[$productId] = $values;
        }

        return [
            'model' => $model,
            'dimensions' => self::DIMENSIONS,
            'vectors' => $validated,
        ];
    }
}
