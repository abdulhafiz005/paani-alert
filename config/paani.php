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
    'supply_cooldown_minutes' => (int) env('PAANI_SUPPLY_COOLDOWN_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Supply Summary Window (hours)
    |--------------------------------------------------------------------------
    |
    | Rolling lookback window used to aggregate supply reports per area.
    |
    */
    'supply_window_hours' => (int) env('PAANI_SUPPLY_WINDOW_HOURS', 24),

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
