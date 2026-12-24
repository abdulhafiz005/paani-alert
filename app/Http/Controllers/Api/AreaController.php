<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AreaResource;
use App\Models\Area;
use App\Queries\AreaSupplySummary;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AreaController extends Controller
{
    public function index(Request $request, AreaSupplySummary $summary): AnonymousResourceCollection
    {
        $includeDemo = $this->shouldIncludeDemo($request);

        return AreaResource::collection($summary->get($includeDemo));
    }

    public function show(Request $request, Area $area, AreaSupplySummary $summary): AreaResource
    {
        $includeDemo = $this->shouldIncludeDemo($request);

        $areaWithSummary = $summary->find($area, $includeDemo);
        $areaWithSummary->load([
            'supplyReports' => function (HasMany $query) use ($includeDemo): void {
                $query->when(! $includeDemo, fn ($inner) => $inner->where('is_demo', false))
                    ->orderByDesc('reported_at')
                    ->orderByDesc('id')
                    ->limit(20);
            },
        ]);

        return new AreaResource($areaWithSummary);
    }

    private function shouldIncludeDemo(Request $request): bool
    {
        if ($request->has('include_demo')) {
            return $request->boolean('include_demo');
        }

        return (bool) config('paani.include_demo_reports', true);
    }
}
