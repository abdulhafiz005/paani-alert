<?php

namespace App\Http\Controllers\Api;

use App\Enums\LeakTicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListLeakTicketsRequest;
use App\Http\Resources\LeakTicketResource;
use App\Models\LeakTicket;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LeakTicketController extends Controller
{
    public function index(ListLeakTicketsRequest $request): AnonymousResourceCollection
    {
        $status = $request->filled('status')
            ? LeakTicketStatus::from($request->string('status')->toString())
            : null;

        $tickets = LeakTicket::query()
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->with([
                'leakReports' => fn (HasMany $query) => $query->latest()->limit(1),
            ])
            ->orderByDesc('first_seen_at')
            ->orderByDesc('id')
            ->get();

        return LeakTicketResource::collection($tickets);
    }

    public function show(LeakTicket $leakTicket): LeakTicketResource
    {
        $leakTicket->load([
            'leakReports' => fn (HasMany $query) => $query->latest()->orderByDesc('id'),
        ]);

        return new LeakTicketResource($leakTicket);
    }
}
