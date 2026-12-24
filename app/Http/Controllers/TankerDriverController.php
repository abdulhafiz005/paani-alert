<?php

namespace App\Http\Controllers;

use App\Enums\TankerGroupStatus;
use App\Http\Requests\UpdateTankerLocationRequest;
use App\Models\TankerGroup;
use App\Support\TankerToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The driver's private, expiring link. GPS is only accepted between Start and Stop/Delivered.
 *
 * The driver sees the area and group size but not the members' phones or lane landmark;
 * the admin passes on delivery details directly.
 */
class TankerDriverController extends Controller
{
    public function show(Request $request, string $driverToken): Response
    {
        $group = $this->findGroup($driverToken);

        $response = Inertia::render('tanker/driver', [
            'token' => $driverToken,
            'trip' => $this->tripData($group),
        ])->toResponse($request);

        if ($group->driverLinkExpired()) {
            $response->setStatusCode(410);
        }

        return $response;
    }

    /**
     * Driver tapped Start: the group goes "on the way" and location updates are accepted.
     */
    public function start(string $driverToken): JsonResponse
    {
        $group = $this->findActiveGroup($driverToken);

        if ($group->status === TankerGroupStatus::Delivered) {
            return $this->conflict($group, 'This tanker has already been delivered.');
        }

        $group->status = TankerGroupStatus::OnTheWay;
        $group->save();

        return response()->json(['data' => $this->tripData($group)]);
    }

    /**
     * Store the tanker's latest GPS fix. Only one position is kept, never a history.
     */
    public function location(UpdateTankerLocationRequest $request, string $driverToken): JsonResponse
    {
        $group = $this->findActiveGroup($driverToken);

        // Conditional update so a late request cannot revive a position after Stop or Delivered.
        $updated = TankerGroup::query()
            ->whereKey($group->id)
            ->where('status', TankerGroupStatus::OnTheWay)
            ->update([
                'tanker_lat' => round($request->float('lat'), 6),
                'tanker_lng' => round($request->float('lng'), 6),
                'tanker_location_at' => now(),
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            return $this->conflict($group, 'Location sharing is off. Tap Start to share again.');
        }

        return response()->json(['data' => $this->tripData($group->refresh())]);
    }

    /**
     * Driver tapped Stop: sharing ends and the last position is forgotten.
     */
    public function stop(string $driverToken): JsonResponse
    {
        $group = $this->findActiveGroup($driverToken);

        if ($group->status === TankerGroupStatus::OnTheWay) {
            $group->status = TankerGroupStatus::DriverAssigned;
        }

        $group->clearTankerLocation();
        $group->save();

        return response()->json(['data' => $this->tripData($group)]);
    }

    /**
     * Driver tapped Delivered: the trip ends, sharing stops and the position is forgotten.
     */
    public function deliver(string $driverToken): JsonResponse
    {
        $group = $this->findActiveGroup($driverToken);

        if ($group->status !== TankerGroupStatus::Delivered) {
            $group->status = TankerGroupStatus::Delivered;
            $group->delivered_at = now();
        }

        $group->clearTankerLocation();
        $group->save();

        return response()->json(['data' => $this->tripData($group)]);
    }

    private function findGroup(string $driverToken): TankerGroup
    {
        return TankerGroup::query()
            ->where('driver_token_hash', TankerToken::hash($driverToken))
            ->with('area')
            ->firstOrFail();
    }

    /**
     * Resolve the group for a state-changing request, refusing expired links with 410 Gone.
     */
    private function findActiveGroup(string $driverToken): TankerGroup
    {
        $group = $this->findGroup($driverToken);

        abort_if($group->driverLinkExpired(), 410, 'This driver link has expired.');

        return $group;
    }

    private function conflict(TankerGroup $group, string $message): JsonResponse
    {
        return response()->json(['message' => $message, 'data' => $this->tripData($group)], 409);
    }

    /**
     * @return array<string, mixed>
     */
    private function tripData(TankerGroup $group): array
    {
        return [
            'status' => $group->status->value,
            'is_demo' => $group->is_demo,
            'expired' => $group->driverLinkExpired(),
            'expires_at' => $group->driver_link_expires_at?->toIso8601String(),
            'driver_name' => $group->driver_name,
            'shares_needed' => $group->shares_needed,
            'area' => [
                'name' => $group->area->name,
                'name_ur' => $group->area->name_ur,
            ],
            'last_location_at' => $group->tanker_location_at?->toIso8601String(),
        ];
    }
}
