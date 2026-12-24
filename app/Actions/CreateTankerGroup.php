<?php

namespace App\Actions;

use App\Enums\TankerGroupStatus;
use App\Models\Area;
use App\Models\TankerGroup;
use App\Models\TankerGroupMember;
use App\Support\TankerToken;
use Illuminate\Support\Facades\DB;

class CreateTankerGroup
{
    /**
     * Start a forming tanker group in an area with the creator as its first member.
     *
     * @param  array{lane_landmark: string, shares_needed: int, total_price_pkr: int, name: string, phone: string, shares: int}  $data
     * @return array{group: TankerGroup, member: TankerGroupMember, token: string}
     */
    public function handle(Area $area, array $data, string $deviceHash, string $ipHash): array
    {
        $memberToken = TankerToken::generate();

        /** @var array{group: TankerGroup, member: TankerGroupMember} $created */
        $created = DB::transaction(function () use ($area, $data, $deviceHash, $ipHash, $memberToken): array {
            $group = TankerGroup::query()->create([
                'area_id' => $area->id,
                'lane_landmark' => $data['lane_landmark'],
                'shares_needed' => $data['shares_needed'],
                'total_price_pkr' => $data['total_price_pkr'],
                'status' => TankerGroupStatus::Forming,
            ]);

            $member = $group->members()->create([
                'name' => $data['name'],
                'phone' => $data['phone'],
                'shares' => $data['shares'],
                'is_creator' => true,
                'token_hash' => $memberToken['hash'],
                'device_hash' => $deviceHash,
                'ip_hash' => $ipHash,
            ]);

            return ['group' => $group, 'member' => $member];
        });

        return [...$created, 'token' => $memberToken['token']];
    }
}
