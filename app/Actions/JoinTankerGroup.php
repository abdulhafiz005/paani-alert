<?php

namespace App\Actions;

use App\Enums\TankerGroupStatus;
use App\Models\TankerGroup;
use App\Models\TankerGroupMember;
use App\Support\TankerToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JoinTankerGroup
{
    /**
     * Add a member to a forming group, refusing to over-fill it, and mark it full on the last share.
     *
     * The group row is locked so two neighbours taking the last share at once cannot both succeed.
     *
     * @param  array{name: string, phone: string, shares: int}  $data
     * @return array{group: TankerGroup, member: TankerGroupMember, token: string}
     *
     * @throws ValidationException
     */
    public function handle(TankerGroup $group, array $data, string $deviceHash, string $ipHash): array
    {
        $memberToken = TankerToken::generate();

        /** @var array{group: TankerGroup, member: TankerGroupMember} $joined */
        $joined = DB::transaction(function () use ($group, $data, $deviceHash, $ipHash, $memberToken): array {
            $locked = TankerGroup::query()->whereKey($group->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== TankerGroupStatus::Forming) {
                throw ValidationException::withMessages([
                    'shares' => 'This group is already full.',
                ]);
            }

            if ($locked->members()->where('device_hash', $deviceHash)->exists()) {
                throw ValidationException::withMessages([
                    'form' => 'This phone has already joined this group. Use the private link you got when you joined.',
                ]);
            }

            $sharesTaken = (int) $locked->members()->sum('shares');
            $remaining = $locked->shares_needed - $sharesTaken;

            if ($data['shares'] > $remaining) {
                throw ValidationException::withMessages([
                    'shares' => "Only {$remaining} ".($remaining === 1 ? 'share is' : 'shares are').' left in this group.',
                ]);
            }

            $member = $locked->members()->create([
                'name' => $data['name'],
                'phone' => $data['phone'],
                'shares' => $data['shares'],
                'token_hash' => $memberToken['hash'],
                'device_hash' => $deviceHash,
                'ip_hash' => $ipHash,
            ]);

            if ($sharesTaken + $data['shares'] === $locked->shares_needed) {
                $locked->status = TankerGroupStatus::Full;
                $locked->save();
            }

            return ['group' => $locked, 'member' => $member];
        });

        return [...$joined, 'token' => $memberToken['token']];
    }
}
