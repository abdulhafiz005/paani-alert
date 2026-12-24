<?php

namespace App\Actions;

use App\Enums\LeakTicketStatus;
use App\Models\LeakReport;
use App\Models\LeakTicket;
use App\Support\GeoDistance;
use App\Support\SanitizedImageEncoder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ReportLeak
{
    public function __construct(
        private SanitizedImageEncoder $imageEncoder = new SanitizedImageEncoder,
    ) {}

    /**
     * Store a sanitized leak report photo and cluster it into a nearby active ticket when one exists.
     *
     * @return array{ticket: LeakTicket, report: LeakReport, clustered: bool}
     */
    public function handle(
        float $lat,
        float $lng,
        UploadedFile $photo,
        ?string $note,
        string $deviceHash,
        string $ipHash,
    ): array {
        $encoded = $this->imageEncoder->encode($photo);
        $photoPath = 'leaks/'.$encoded['filename'];

        if (! Storage::disk('public')->put($photoPath, $encoded['contents'])) {
            throw new \RuntimeException('Failed to store leak photo.');
        }

        $radiusMeters = (float) config('paani.leak_cluster_radius_meters', 100);
        $box = GeoDistance::boundingBox($lat, $lng, $radiusMeters);

        try {
            /** @var array{ticket: LeakTicket, report: LeakReport, clustered: bool} $result */
            $result = DB::transaction(function () use ($lat, $lng, $photoPath, $note, $deviceHash, $ipHash, $radiusMeters, $box): array {
                $candidates = LeakTicket::query()
                    ->whereIn('status', [LeakTicketStatus::Open, LeakTicketStatus::InProgress])
                    ->whereBetween('lat', [$box['min_lat'], $box['max_lat']])
                    ->whereBetween('lng', [$box['min_lng'], $box['max_lng']])
                    ->orderBy('first_seen_at')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $matchingTicket = null;
                $shortestDistance = null;

                foreach ($candidates as $candidate) {
                    $distance = GeoDistance::metersBetween($lat, $lng, $candidate->lat, $candidate->lng);

                    if ($distance <= $radiusMeters && ($shortestDistance === null || $distance < $shortestDistance)) {
                        $matchingTicket = $candidate;
                        $shortestDistance = $distance;
                    }
                }

                $clustered = $matchingTicket !== null;

                if ($matchingTicket !== null) {
                    $matchingTicket->increment('report_count');
                    $ticket = $matchingTicket->refresh();
                } else {
                    $ticket = LeakTicket::query()->create([
                        'lat' => $lat,
                        'lng' => $lng,
                        'status' => LeakTicketStatus::Open,
                        'report_count' => 1,
                        'first_seen_at' => now(),
                    ]);
                }

                $report = LeakReport::query()->create([
                    'leak_ticket_id' => $ticket->id,
                    'photo_path' => $photoPath,
                    'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                    'lat' => $lat,
                    'lng' => $lng,
                    'device_hash' => $deviceHash,
                    'ip_hash' => $ipHash,
                ]);

                return [
                    'ticket' => $ticket,
                    'report' => $report,
                    'clustered' => $clustered,
                ];
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($photoPath);

            throw $exception;
        }

        return $result;
    }
}
