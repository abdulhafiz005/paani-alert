<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Supply Report Cooldown (minutes)
    |--------------------------------------------------------------------------
    |
    | Minimum time before the same device can submit another supply report
    | for the same area.
    |
    */
    'supply_cooldown_minutes' => (int) env('PAANI_SUPPLY_COOLDOWN_MINUTES', 60),

    /*
    |--------------------------------------------------------------------------
    | Supply Summary Window (hours)
    |--------------------------------------------------------------------------
    |
    | Rolling lookback window used to aggregate supply reports per area.
    |
    */
    'supply_window_hours' => (int) env('PAANI_SUPPLY_WINDOW_HOURS', 3),

    /*
    |--------------------------------------------------------------------------
    | Minimum Distinct Devices For Area Status
    |--------------------------------------------------------------------------
    |
    | Areas with fewer distinct reporting devices in the rolling window show
    | "not enough reports" instead of a directional supply status.
    |
    */
    'supply_min_distinct_devices' => (int) env('PAANI_SUPPLY_MIN_DISTINCT_DEVICES', 3),

    /*
    |--------------------------------------------------------------------------
    | Maximum Distinct Devices Counted Per IP Hash
    |--------------------------------------------------------------------------
    |
    | Caps how many distinct devices from a single hashed IP network count
    | toward both the area status threshold and majority vote.
    |
    */
    'supply_max_devices_per_ip' => (int) env('PAANI_SUPPLY_MAX_DEVICES_PER_IP', 2),

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Set to "*" or a comma-separated list of proxy IPs/CIDRs in production
    | so $request->ip() reflects the real client address behind a load balancer.
    |
    */
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    /*
    |--------------------------------------------------------------------------
    | Rate Limits
    |--------------------------------------------------------------------------
    |
    | Per-device limits throttle rapid repeats, while generous IP-only limits
    | stop clients from bypassing throttles by rotating X-Device-Id without
    | blocking shared mobile carrier NAT addresses.
    |
    */
    'rate_limits' => [
        'supply_per_device_per_minute' => (int) env('PAANI_SUPPLY_DEVICE_RATE_LIMIT_PER_MINUTE', 10),
        'supply_per_ip_per_minute' => (int) env('PAANI_SUPPLY_IP_RATE_LIMIT_PER_MINUTE', 60),
        'leak_per_device_per_minute' => (int) env('PAANI_LEAK_DEVICE_RATE_LIMIT_PER_MINUTE', 5),
        'leak_per_ip_per_minute' => (int) env('PAANI_LEAK_IP_RATE_LIMIT_PER_MINUTE', 20),
    ],

    /*
    |--------------------------------------------------------------------------
    | Leak Clustering Radius (metres)
    |--------------------------------------------------------------------------
    |
    | Incoming leak reports within this distance of an open or in-progress
    | leak ticket are grouped into that existing ticket.
    |
    */
    'leak_cluster_radius_meters' => (int) env('PAANI_LEAK_CLUSTER_RADIUS_METERS', 100),

    /*
    |--------------------------------------------------------------------------
    | Include Demo Reports By Default
    |--------------------------------------------------------------------------
    |
    | Whether area summaries include seeded demo supply reports when the
    | request does not explicitly pass include_demo.
    |
    */
    'include_demo_reports' => (bool) env('PAANI_INCLUDE_DEMO_REPORTS', true),
];
