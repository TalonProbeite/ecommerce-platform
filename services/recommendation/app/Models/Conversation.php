<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $user_id
 * @property string $store_id
 * @property \Illuminate\Support\Carbon $last_activity_at
 * @property \Illuminate\Support\Carbon $expires_at
 */
class Conversation extends Model
{
    use HasUuids;
    use MassPrunable;

    public const IDLE_TTL_MINUTES = 30;

    public const ABSOLUTE_TTL_HOURS = 24;

    public const HISTORY_LIMIT = 6;

    public const CONTENT_MAX_LENGTH = 2000;

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = [
        'id',
        'user_id',
        'store_id',
        'last_activity_at',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_activity_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<ConversationMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class);
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return $this->newQuery()->where(function (Builder $query): void {
            $query->where('expires_at', '<', now())
                ->orWhere('last_activity_at', '<', now()->subMinutes(self::IDLE_TTL_MINUTES));
        });
    }
}
