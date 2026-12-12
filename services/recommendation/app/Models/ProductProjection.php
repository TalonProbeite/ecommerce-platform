<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\AsVector;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $product_id
 * @property string $store_id
 * @property string $name
 * @property string|null $description
 * @property int $price_per_hour
 * @property int $deposit_amount
 * @property bool $is_active
 * @property bool $available
 * @property string $search_text
 * @property string|null $embedding_hash
 * @property string|null $embedding_model
 * @property array<int, float>|null $embedding
 * @property \Illuminate\Support\Carbon $source_updated_at
 */
class ProductProjection extends Model
{
    use SoftDeletes;

    protected $table = 'product_projections';

    protected $primaryKey = 'product_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @var list<string> */
    protected $fillable = [
        'product_id',
        'store_id',
        'name',
        'description',
        'price_per_hour',
        'deposit_amount',
        'is_active',
        'available',
        'search_text',
        'embedding_hash',
        'embedding_model',
        'embedding',
        'source_updated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_per_hour' => 'integer',
            'deposit_amount' => 'integer',
            'is_active' => 'boolean',
            'available' => 'boolean',
            'embedding' => AsVector::class,
            'source_updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}
