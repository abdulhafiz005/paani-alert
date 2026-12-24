<?php

namespace App\Http\Controllers;

use App\Enums\LeakTicketStatus;
use App\Http\Requests\ListLeakTicketsRequest;
use App\Http\Resources\LeakTicketResource;
use App\Models\LeakTicket;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LeakPageController extends Controller
{
    public function index(ListLeakTicketsRequest $request): Response
    {
        $status = $request->filled('status')
            ? LeakTicketStatus::from($request->string('status')->toString())
            : null;

        $tickets = LeakTicket::query()
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->with([
                'leakReports' => fn (HasMany $query) => $query->latest()->orderByDesc('id')->limit(1),
            ])
            ->orderByDesc('first_seen_at')
            ->orderByDesc('id')
            ->get();

        return Inertia::render('leaks/index', [
            'tickets' => LeakTicketResource::collection($tickets)->resolve($request),
            'activeStatus' => $status?->value,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('leaks/report', [
            'defaultCenter' => [
                'lat' => 24.8607,
                'lng' => 67.0104,
            ],
            'clusterRadiusMeters' => (int) config('paani.leak_cluster_radius_meters', 100),
        ]);
    }

    public function show(Request $request, LeakTicket $leakTicket): Response
    {
        $leakTicket->load([
            'leakReports' => fn (HasMany $query) => $query->latest()->orderByDesc('id'),
        ]);

        return Inertia::render('leaks/show', [
            'ticket' => (new LeakTicketResource($leakTicket))->resolve($request),
        ]);
    }
}
