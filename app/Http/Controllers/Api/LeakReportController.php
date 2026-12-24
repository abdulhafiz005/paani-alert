<?php

namespace App\Http\Controllers\Api;

use App\Actions\ReportLeak;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLeakReportRequest;
use App\Http\Resources\LeakReportResource;
use App\Http\Resources\LeakTicketResource;
use App\Support\DeviceHash;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;

class LeakReportController extends Controller
{
    public function store(StoreLeakReportRequest $request, ReportLeak $action): JsonResponse
    {
        /** @var UploadedFile $photo */
        $photo = $request->file('photo');
        $note = $request->filled('note') ? $request->string('note')->toString() : null;

        $result = $action->handle(
            lat: $request->float('lat'),
            lng: $request->float('lng'),
            photo: $photo,
            note: $note,
            deviceHash: DeviceHash::fromRequest($request),
            ipHash: DeviceHash::ipFromRequest($request),
        );

        return response()->json([
            'data' => [
                'clustered' => $result['clustered'],
                'ticket' => (new LeakTicketResource($result['ticket']))->resolve($request),
                'report' => (new LeakReportResource($result['report']))->resolve($request),
            ],
        ], 201);
    }
}
