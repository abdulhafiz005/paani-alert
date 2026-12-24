<?php

namespace App\Support;

use App\Enums\TankerGroupStatus;
use App\Models\TankerGroup;
use App\Models\TankerGroupMember;

/**
 * Serializes tanker groups for each audience.
 *
 * Public output never includes the lane landmark, phone numbers, driver details or tanker
 * coordinates. Members additionally see the landmark, tanker position, other members' first
 * names and share counts, and only the creator's phone. Admins see everything.
 */
class TankerGroupData
{
    /**
     * Safe fields for the public area page.
     *
     * @return array{id: int, status: string, is_demo: bool, shares_needed: int, shares_taken: int, member_count: int, total_price_pkr: int, cost_per_share: int, created_at: string|null}
     */
    public static function public(TankerGroup $group): array
    {
        return [
            'id' => $group->id,
            'status' => $group->status->value,
            'is_demo' => $group->is_demo,
            'shares_needed' => $group->shares_needed,
            'shares_taken' => self::sharesTaken($group),
            'member_count' => $group->members_count ?? $group->members->count(),
            'total_price_pkr' => $group->total_price_pkr,
            'cost_per_share' => $group->costPerShare(),
            'created_at' => $group->created_at?->toIso8601String(),
        ];
    }

    /**
     * What a group member may see. Other members appear only as first name and share count;
     * the only phone number shown is the group creator's (plus the viewer's own).
     *
     * @return array<string, mixed>
     */
    public static function forMember(TankerGroup $group, TankerGroupMember $viewer): array
    {
        $group->loadMissing(['area', 'members']);

        return [
            ...self::sharedDetails($group),
            'members' => $group->members
                ->sortBy('id')
                ->values()
                ->map(function (TankerGroupMember $member) use ($viewer): array {
                    $isYou = $member->id === $viewer->id;

                    return [
                        'id' => $member->id,
                        'name' => $isYou ? $member->name : self::firstName($member->name),
                        'phone' => $isYou || $member->is_creator ? $member->phone : null,
                        'shares' => $member->shares,
                        'is_creator' => $member->is_creator,
                        'is_you' => $isYou,
                    ];
                })
                ->all(),
            'driver' => $group->driver_name !== null ? [
                'name' => $group->driver_name,
                'phone' => null,
                'assigned_at' => $group->driver_assigned_at?->toIso8601String(),
            ] : null,
        ];
    }

    /**
     * Everything, including every member's full name and phone and the driver's phone. Admins only.
     *
     * @return array<string, mixed>
     */
    public static function forAdmin(TankerGroup $group): array
    {
        $group->loadMissing(['area', 'members']);

        return [
            ...self::sharedDetails($group),
            'members' => $group->members
                ->sortBy('id')
                ->values()
                ->map(fn (TankerGroupMember $member): array => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'phone' => $member->phone,
                    'shares' => $member->shares,
                    'is_creator' => $member->is_creator,
                    'is_you' => false,
                ])
                ->all(),
            'driver' => $group->driver_name !== null ? [
                'name' => $group->driver_name,
                'phone' => $group->driver_phone,
                'assigned_at' => $group->driver_assigned_at?->toIso8601String(),
            ] : null,
        ];
    }

    /**
     * First word of a name, so members never see each other's full names.
     */
    public static function firstName(string $name): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($name)) ?? trim($name);

        return explode(' ', $collapsed)[0];
    }

    /**
     * Group details shared by members and admins (landmark, area, live tanker position).
     *
     * @return array<string, mixed>
     */
    private static function sharedDetails(TankerGroup $group): array
    {
        $isTracking = $group->status === TankerGroupStatus::OnTheWay
            && $group->tanker_lat !== null
            && $group->tanker_lng !== null;

        return [
            ...self::public($group),
            'area' => [
                'id' => $group->area->id,
                'name' => $group->area->name,
                'name_ur' => $group->area->name_ur,
                'lat' => $group->area->lat,
                'lng' => $group->area->lng,
            ],
            'lane_landmark' => $group->lane_landmark,
            'tanker' => $isTracking ? [
                'lat' => $group->tanker_lat,
                'lng' => $group->tanker_lng,
                'updated_at' => $group->tanker_location_at?->toIso8601String(),
            ] : null,
            'delivered_at' => $group->delivered_at?->toIso8601String(),
        ];
    }

    /**
     * Shares already claimed, using a preloaded sum when available.
     */
    public static function sharesTaken(TankerGroup $group): int
    {
        if ($group->members_sum_shares !== null) {
            return (int) $group->members_sum_shares;
        }

        return (int) ($group->relationLoaded('members')
            ? $group->members->sum('shares')
            : $group->members()->sum('shares'));
    }
}
