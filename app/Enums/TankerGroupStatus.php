<?php

namespace App\Enums;

enum TankerGroupStatus: string
{
    case Forming = 'forming';
    case Full = 'full';
    case DriverAssigned = 'driver_assigned';
    case OnTheWay = 'on_the_way';
    case Delivered = 'delivered';

    /**
     * Whether an admin may assign (or reassign) a driver in this status.
     */
    public function canAssignDriver(): bool
    {
        return in_array($this, [self::Full, self::DriverAssigned, self::OnTheWay], true);
    }
}
