<?php

namespace App\Http\Controllers\Api;

use App\Actions\RecordSupplyReport;
use App\Enums\SupplyStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSupplyReportRequest;
use App\Http\Resources\SupplyReportResource;
use App\Models\Area;
use App\Support\DeviceHash;
use Illuminate\Http\JsonResponse;

class SupplyReportController extends Controller
{
    public function store(StoreSupplyReportRequest $request, RecordSupplyReport $action): JsonResponse
    {
        $area = Area::query()->findOrFail($request->integer('area_id'));
        $status = SupplyStatus::from($request->string('status')->toString());
        $deviceHash = DeviceHash::fromRequest($request);
        $ipHash = DeviceHash::ipFromRequest($request);

        $report = $action->handle($area, $status, $deviceHash, $ipHash);

        return (new SupplyReportResource($report))
            ->response()
            ->setStatusCode(201);
    }
}
