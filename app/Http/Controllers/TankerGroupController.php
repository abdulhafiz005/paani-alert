<?php

namespace App\Http\Controllers;

use App\Actions\CreateTankerGroup;
use App\Enums\TankerGroupStatus;
use App\Http\Requests\StoreTankerGroupRequest;
use App\Models\Area;
use App\Models\TankerGroup;
use App\Support\DeviceHash;
use App\Support\TankerGroupData;
use App\Support\TankerRateLimit;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class TankerGroupController extends Controller
{
    /**
     * Public list of an area's active tanker groups. Only non-identifying fields are sent.
     */
    public function index(Area $area): Response
    {
        $groups = TankerGroup::query()
            ->whereBelongsTo($area)
            ->where('status', '!=', TankerGroupStatus::Delivered)
            ->withCount('members')
            ->withSum('members', 'shares')
            ->get()
            ->sortBy(fn (TankerGroup $group): array => [
                $group->status === TankerGroupStatus::Forming ? 0 : 1,
                -($group->created_at?->getTimestamp() ?? 0),
            ])
            ->values()
            ->map(fn (TankerGroup $group): array => TankerGroupData::public($group))
            ->all();

        return Inertia::render('tanker/area', [
            'area' => [
                'id' => $area->id,
                'name' => $area->name,
                'name_ur' => $area->name_ur,
            ],
            'groups' => $groups,
            'limits' => [
                'min_shares' => max(2, (int) config('paani.tanker.min_shares', 2)),
                'max_shares' => max(2, (int) config('paani.tanker.max_shares', 20)),
                'min_total_price_pkr' => (int) config('paani.tanker.min_total_price_pkr', 500),
                'max_total_price_pkr' => (int) config('paani.tanker.max_total_price_pkr', 200000),
            ],
        ]);
    }

    /**
     * Start a group and send the creator to their private member page.
     */
    public function store(StoreTankerGroupRequest $request, Area $area, CreateTankerGroup $action): RedirectResponse
    {
        TankerRateLimit::attempt($request, 'create');

        /** @var array{lane_landmark: string, shares_needed: int|string, total_price_pkr: int|string, name: string, phone: string, shares: int|string} $validated */
        $validated = $request->validated();

        $result = $action->handle(
            $area,
            [
                'lane_landmark' => $validated['lane_landmark'],
                'shares_needed' => (int) $validated['shares_needed'],
                'total_price_pkr' => (int) $validated['total_price_pkr'],
                'name' => $validated['name'],
                'phone' => $validated['phone'],
                'shares' => (int) $validated['shares'],
            ],
            DeviceHash::fromRequest($request),
            DeviceHash::ipFromRequest($request),
        );

        return redirect()->route('tanker.members.show', $result['token']);
    }
}
