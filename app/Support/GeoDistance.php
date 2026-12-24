<?php

namespace App\Support;

class GeoDistance
{
    private const float EARTH_RADIUS_METERS = 6371000.0;

    /**
     * Calculate the great-circle distance in metres between two WGS84 coordinates.
     */
    public static function metersBetween(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $lat1Rad = deg2rad($lat1);
        $lat2Rad = deg2rad($lat2);
        $deltaLat = deg2rad($lat2 - $lat1);
        $deltaLng = deg2rad($lng2 - $lng1);

        $a = sin($deltaLat / 2) ** 2
            + cos($lat1Rad) * cos($lat2Rad) * sin($deltaLng / 2) ** 2;

        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));

        return self::EARTH_RADIUS_METERS * $c;
    }

    /**
     * Compute a conservative latitude/longitude bounding box around a coordinate.
     *
     * @return array{min_lat: float, max_lat: float, min_lng: float, max_lng: float}
     */
    public static function boundingBox(float $lat, float $lng, float $radiusMeters): array
    {
        $latDelta = rad2deg($radiusMeters / self::EARTH_RADIUS_METERS);
        $cosLat = max(0.01, abs(cos(deg2rad($lat))));
        $lngDelta = rad2deg($radiusMeters / (self::EARTH_RADIUS_METERS * $cosLat));

        return [
            'min_lat' => $lat - $latDelta,
            'max_lat' => $lat + $latDelta,
            'min_lng' => $lng - $lngDelta,
            'max_lng' => $lng + $lngDelta,
        ];
    }
}
