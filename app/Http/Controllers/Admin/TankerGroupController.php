<?php

namespace App\Http\Controllers\Admin;

use App\Actions\AssignTankerDriver;
use App\Enums\TankerGroupStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssignTankerDriverRequest;
use App\Models\TankerGroup;
use App\Models\User;
use App\Support\TankerGroupData;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class TankerGroupController extends Controller
{
    /**
     * Number of most recently delivered groups listed below the active ones.
     */
    private const int RECENTLY_DELIVERED_LIMIT = 10;

    /**
     * Display order: groups waiting for a driver first, then trips under way, then forming.
     */
    private const array STATUS_ORDER = [
        'full' => 0,
        'on_the_way' => 1,
        'driver_assigned' => 2,
        'forming' => 3,
    ];

    public function index(): Response
    {
        $active = TankerGroup::query()
            ->where('status', '!=', TankerGroupStatus::Delivered)
            ->with(['area', 'members'])
            ->get()
            ->sortBy(fn (TankerGroup $group): array => [
                self::STATUS_ORDER[$group->status->value] ?? 9,
                $group->created_at?->getTimestamp() ?? 0,
            ])
            ->values();

        $delivered = TankerGroup::query()
            ->where('status', TankerGroupStatus::Delivered)
            ->with(['area', 'members'])
            ->orderByDesc('delivered_at')
            ->orderByDesc('id')
            ->limit(self::RECENTLY_DELIVERED_LIMIT)
            ->get();

        return Inertia::render('admin/tankers', [
            'groups' => $active->map(fn (TankerGroup $group): array => $this->adminData($group))->all(),
            'recentlyDelivered' => $delivered->map(fn (TankerGroup $group): array => $this->adminData($group))->all(),
            'driverLink' => session('tanker_driver_link'),
            'driverLinkHours' => max(1, (int) config('paani.tanker.driver_link_hours', 12)),
        ]);
    }

    /**
     * Assign a driver and show the new private link once (only its hash is stored).
     */
    public function assignDriver(AssignTankerDriverRequest $request, TankerGroup $tankerGroup, AssignTankerDriver $action): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        $result = $action->handle(
            $tankerGroup,
            $request->string('driver_name')->toString(),
            $request->string('driver_phone')->toString(),
            $admin,
        );

        return redirect()
            ->route('admin.tankers.index')
            ->with('tanker_driver_link', [
                'group_id' => $tankerGroup->id,
                'url' => route('tanker.driver.show', $result['token']),
                'expires_at' => $result['expires_at']->toIso8601String(),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function adminData(TankerGroup $group): array
    {
        return [
            ...TankerGroupData::forAdmin($group),
            'driver_link_expires_at' => $group->driver_link_expires_at?->toIso8601String(),
            'driver_link_expired' => $group->driverLinkExpired(),
            'can_assign_driver' => $group->status->canAssignDriver(),
        ];
    }
}
