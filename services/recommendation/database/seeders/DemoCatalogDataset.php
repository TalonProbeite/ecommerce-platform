<?php

declare(strict_types=1);

namespace Database\Seeders;

use Ramsey\Uuid\Uuid;

/**
 * Deterministic product rows shared with the catalog and search DEMO seeds.
 *
 * @phpstan-type ProductRow array{
 *     product_id: string,
 *     store_id: string,
 *     category_id: string,
 *     name: string,
 *     description: string,
 *     price_per_hour: int,
 *     deposit_amount: int,
 *     stock_quantity: int,
 *     is_active: bool
 * }
 */
final class DemoCatalogDataset
{
    private const UUID_NAMESPACE = 'https://rentify.example/demo/catalog/v1/';

    /** @var array<string, string> */
    private const STORES = [
        'studio' => 'studio',
        'digital' => 'digital',
        'workshop' => 'workshop',
    ];

    /**
     * @var list<array{
     *     store: string,
     *     key: string,
     *     price_per_hour: int,
     *     deposit_amount: int,
     *     items: list<string>
     * }>
     */
    private const CATEGORIES = [
        [
            'store' => 'studio',
            'key' => 'photo-video',
            'price_per_hour' => 18000,
            'deposit_amount' => 40000,
            'items' => ['Камера', 'Видеокамера', 'Экшн-камера', 'Штатив', 'Стабилизатор', 'Суфлёр'],
        ],
        [
            'store' => 'studio',
            'key' => 'lenses',
            'price_per_hour' => 10000,
            'deposit_amount' => 20000,
            'items' => [
                'Объектив широкоугольный',
                'Объектив портретный',
                'Объектив макро',
                'Объектив зум',
                'Объектив фикс',
                'Объектив универсальный',
            ],
        ],
        [
            'store' => 'studio',
            'key' => 'lighting',
            'price_per_hour' => 5000,
            'deposit_amount' => 6000,
            'items' => [
                'Светодиодная панель',
                'Софтбокс',
                'Цветной светильник',
                'Стойка для света',
                'Отражатель',
                'Импульсная вспышка',
            ],
        ],
        [
            'store' => 'studio',
            'key' => 'sound',
            'price_per_hour' => 7000,
            'deposit_amount' => 10000,
            'items' => [
                'Микрофон для интервью',
                'Петличный микрофон',
                'Аудиорекордер',
                'Микшер',
                'Студийный микрофон',
                'Поп-фильтр',
            ],
        ],
        [
            'store' => 'digital',
            'key' => 'computers',
            'price_per_hour' => 15000,
            'deposit_amount' => 50000,
            'items' => ['Ноутбук', 'Рабочая станция', 'Монитор', 'Док-станция', 'Клавиатура', 'Веб-камера'],
        ],
        [
            'store' => 'digital',
            'key' => 'projectors',
            'price_per_hour' => 12000,
            'deposit_amount' => 25000,
            'items' => [
                'Проектор',
                'Проекционный экран',
                'Медиаплеер',
                'Крепление для проектора',
                'Кабель HDMI',
                'Презентер',
            ],
        ],
        [
            'store' => 'digital',
            'key' => 'sound',
            'price_per_hour' => 5000,
            'deposit_amount' => 10000,
            'items' => [
                'Наушники',
                'Портативная колонка',
                'Саундбар',
                'Аудиоинтерфейс',
                'Стойка для акустики',
                'Кабель XLR',
            ],
        ],
        [
            'store' => 'digital',
            'key' => 'mobile-testing',
            'price_per_hour' => 8000,
            'deposit_amount' => 15000,
            'items' => [
                'Смартфон',
                'Планшет',
                'Чехол для теста',
                'Держатель для смартфона',
                'Кабель зарядки',
                'Тестовый адаптер',
            ],
        ],
        [
            'store' => 'workshop',
            'key' => 'tools',
            'price_per_hour' => 4000,
            'deposit_amount' => 5000,
            'items' => [
                'Дрель',
                'Шуруповёрт',
                'Перфоратор',
                'Электролобзик',
                'Шлифовальная машина',
                'Лазерный уровень',
            ],
        ],
    ];

    /** @var list<string> */
    private const VARIANTS = ['Стандарт', 'Компакт', 'Профи', 'Люкс'];

    /**
     * @return list<ProductRow>
     */
    public function products(): array
    {
        $products = [];

        foreach (self::CATEGORIES as $category) {
            $categoryKey = $category['store'] . '/' . $category['key'];
            $storeId = $this->id('store/' . self::STORES[$category['store']]);
            $categoryId = $this->id('category/' . $categoryKey);
            $position = 0;

            foreach ($category['items'] as $itemIndex => $item) {
                foreach (self::VARIANTS as $variantIndex => $variant) {
                    $position++;

                    $products[] = [
                        'product_id' => $this->id('product/' . $categoryKey . '/' . $position),
                        'store_id' => $storeId,
                        'category_id' => $categoryId,
                        'name' => 'DEMO ' . $item . ' ' . $variant,
                        'description' => sprintf(
                            'DEMO: %s (%s) — демонстрационный товар для аренды. Название, характеристики и условия вымышлены.',
                            $item,
                            $variant,
                        ),
                        'price_per_hour' => $category['price_per_hour'] + $variantIndex * 500,
                        'deposit_amount' => $category['deposit_amount'] + $variantIndex * 1000,
                        'stock_quantity' => 2 + (($itemIndex + $variantIndex) % 7),
                        'is_active' => true,
                    ];
                }
            }
        }

        return $products;
    }

    private function id(string $key): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, self::UUID_NAMESPACE . $key)->toString();
    }
}
