<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TankerGroupMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tanker_group_id
 * @property string $name
 * @property string $phone
 * @property int $shares
 * @property bool $is_creator
 * @property string $token_hash
 * @property string $device_hash
 * @property string|null $ip_hash
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read TankerGroup $tankerGroup
 */
#[Fillable(['tanker_group_id', 'name', 'phone', 'shares', 'is_creator', 'token_hash', 'device_hash', 'ip_hash'])]
#[Hidden(['name', 'phone', 'token_hash', 'device_hash', 'ip_hash'])]
class TankerGroupMember extends Model
{
    /** @use HasFactory<TankerGroupMemberFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'phone' => 'encrypted',
            'shares' => 'integer',
            'is_creator' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<TankerGroup, $this>
     */
    public function tankerGroup(): BelongsTo
    {
        return $this->belongsTo(TankerGroup::class);
    }
}
