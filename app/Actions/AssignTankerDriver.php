<?php

namespace App\Actions;

use App\Enums\TankerGroupStatus;
use App\Models\TankerGroup;
use App\Models\User;
use App\Support\TankerToken;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignTankerDriver
{
    /**
     * Assign (or reassign) a driver to a full group and issue a fresh expiring driver link.
     *
     * Any previous driver link stops working because only the new token's hash is stored.
     *
     * @return array{group: TankerGroup, token: string, expires_at: CarbonImmutable}
     *
     * @throws ValidationException
     */
    public function handle(TankerGroup $group, string $driverName, string $driverPhone, User $admin): array
    {
        $driverToken = TankerToken::generate();
        $expiresAt = now()->toImmutable()->addHours(max(1, (int) config('paani.tanker.driver_link_hours', 12)));

        $assigned = DB::transaction(function () use ($group, $driverName, $driverPhone, $admin, $driverToken, $expiresAt): TankerGroup {
            $locked = TankerGroup::query()->whereKey($group->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->canAssignDriver()) {
                throw ValidationException::withMessages([
                    'driver_name' => 'A driver can only be assigned once the group is full and not yet delivered.',
                ]);
            }

            $locked->driver_name = $driverName;
            $locked->driver_phone = $driverPhone;
            $locked->driver_token_hash = $driverToken['hash'];
            $locked->driver_link_expires_at = $expiresAt;
            $locked->driver_assigned_at = now();
            $locked->driver_assigned_by = $admin->id;
            $locked->status = TankerGroupStatus::DriverAssigned;
            $locked->clearTankerLocation();
            $locked->save();

            return $locked;
        });

        return ['group' => $assigned, 'token' => $driverToken['token'], 'expires_at' => $expiresAt];
    }
}
