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
    | Next-Supply Estimate Settings
    |--------------------------------------------------------------------------
    |
    | Thresholds used to detect supply events (using supply_window_hours,
    | supply_min_distinct_devices, and supply_max_devices_per_ip), compute
    | median-gap estimates, classify confidence from normalized MAD, and
    | render predicted time ranges in Asia/Karachi.
    |
    | event_quiet_gap_hours: once an event is confirmed, later "came" reports
    | keep extending it until the area goes this long without a qualifying
    | one. Only then may a new event start, so one long supply is never
    | counted twice.
    |
    | event_extension_min_distinct_ips: a "came" report qualifies to extend an
    | event only when at least this many distinct IP hashes reported "came"
    | for the area within the supply_window_hours ending at that report, so
    | a single network cannot keep an event open.
    |
    */
    'estimate' => [
        'event_quiet_gap_hours' => (int) env('PAANI_ESTIMATE_EVENT_QUIET_GAP_HOURS', 6),
        'event_extension_min_distinct_ips' => (int) env('PAANI_ESTIMATE_EVENT_EXTENSION_MIN_DISTINCT_IPS', 2),
        'display_timezone' => env('PAANI_DISPLAY_TIMEZONE', 'Asia/Karachi'),
        'lookback_days' => (int) env('PAANI_ESTIMATE_LOOKBACK_DAYS', 30),
        'history_days' => (int) env('PAANI_ESTIMATE_HISTORY_DAYS', 14),
        'min_events' => (int) env('PAANI_ESTIMATE_MIN_EVENTS', 4),
        'high_confidence_max_variability' => (float) env('PAANI_ESTIMATE_HIGH_MAX_VARIABILITY', 0.15),
        'medium_confidence_max_variability' => (float) env('PAANI_ESTIMATE_MEDIUM_MAX_VARIABILITY', 0.35),
        'range_half_width_minutes' => [
            'high' => (int) env('PAANI_ESTIMATE_HIGH_HALF_WIDTH_MINUTES', 60),
            'medium' => (int) env('PAANI_ESTIMATE_MEDIUM_HALF_WIDTH_MINUTES', 120),
            'low' => (int) env('PAANI_ESTIMATE_LOW_HALF_WIDTH_MINUTES', 240),
        ],
    ],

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
    | Leak Ticket Priority
    |--------------------------------------------------------------------------
    |
    | Admin dashboard ranking for open and in-progress leak tickets:
    | score = distinct reporting devices x device_weight + whole days open x
    | day_weight. At most max_devices_per_ip devices from the same hashed IP
    | network count, so one phone or one network cannot inflate a ticket.
    |
    */
    'leak_priority' => [
        'device_weight' => (float) env('PAANI_LEAK_PRIORITY_DEVICE_WEIGHT', 2.0),
        'day_weight' => (float) env('PAANI_LEAK_PRIORITY_DAY_WEIGHT', 1.0),
        'max_devices_per_ip' => (int) env('PAANI_LEAK_PRIORITY_MAX_DEVICES_PER_IP', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Report In Your Own Words (Gemini)
    |--------------------------------------------------------------------------
    |
    | Free text (English, Urdu or Roman Urdu) is sent to Gemini only to
    | suggest an area and status for the user to confirm. The text is never
    | logged or stored; only the confirmed report is saved, through the
    | normal supply report endpoint with its cooldown and IP limits.
    |
    */
    'free_text' => [
        'max_characters' => (int) env('PAANI_FREE_TEXT_MAX_CHARACTERS', 300),
        'rate_limits' => [
            'per_device_per_minute' => (int) env('PAANI_FREE_TEXT_PER_DEVICE_PER_MINUTE', 5),
            'per_device_per_hour' => (int) env('PAANI_FREE_TEXT_PER_DEVICE_PER_HOUR', 30),
            'per_ip_per_minute' => (int) env('PAANI_FREE_TEXT_PER_IP_PER_MINUTE', 30),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Saanjha Tanker (Shared Tanker Groups)
    |--------------------------------------------------------------------------
    |
    | Residents split one water tanker into shares. No payments happen in the
    | app: the cost per share is only an estimate from the entered total.
    |
    | driver_link_hours: how long an admin-issued driver link keeps working.
    | Rate limits are per hour, per device and per hashed IP network.
    |
    */
    'tanker' => [
        'min_shares' => (int) env('PAANI_TANKER_MIN_SHARES', 2),
        'max_shares' => (int) env('PAANI_TANKER_MAX_SHARES', 20),
        'min_total_price_pkr' => (int) env('PAANI_TANKER_MIN_TOTAL_PRICE_PKR', 500),
        'max_total_price_pkr' => (int) env('PAANI_TANKER_MAX_TOTAL_PRICE_PKR', 200000),
        'driver_link_hours' => (int) env('PAANI_TANKER_DRIVER_LINK_HOURS', 12),
        'rate_limits' => [
            'create_per_device_per_hour' => (int) env('PAANI_TANKER_CREATE_PER_DEVICE_PER_HOUR', 3),
            'create_per_ip_per_hour' => (int) env('PAANI_TANKER_CREATE_PER_IP_PER_HOUR', 20),
            'join_per_device_per_hour' => (int) env('PAANI_TANKER_JOIN_PER_DEVICE_PER_HOUR', 10),
            'join_per_ip_per_hour' => (int) env('PAANI_TANKER_JOIN_PER_IP_PER_HOUR', 60),
            'location_per_minute' => (int) env('PAANI_TANKER_LOCATION_PER_MINUTE', 30),
        ],
    ],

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
