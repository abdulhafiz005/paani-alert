<?php

namespace App\Http\Controllers;

use App\Http\Resources\AreaResource;
use App\Queries\AreaSupplySummary;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(Request $request, AreaSupplySummary $summary): Response
    {
        $includeDemo = $request->has('include_demo')
            ? $request->boolean('include_demo')
            : (bool) config('paani.include_demo_reports', true);

        return Inertia::render('supply/index', [
            'areas' => AreaResource::collection($summary->get($includeDemo))->resolve($request),
            'includeDemo' => $includeDemo,
            'windowHours' => (int) config('paani.supply_window_hours', 3),
            'cooldownMinutes' => (int) config('paani.supply_cooldown_minutes', 60),
            'minDistinctDevices' => (int) config('paani.supply_min_distinct_devices', 3),
        ]);
    }
}
