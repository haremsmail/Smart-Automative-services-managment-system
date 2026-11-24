<?php

namespace App\Support;

/**
 * حسابکردنی دووری نێوان دوو خاڵ لەسەر زەوی (Haversine).
 * بۆ دۆزینەوەی نزیکترین لق بە ئۆتۆمبێلی تێکچوو.
 */
class Geo
{
    private const EARTH_RADIUS_KM = 6371;

    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return round(self::EARTH_RADIUS_KM * 2 * atan2(sqrt($a), sqrt(1 - $a)), 2);
    }
}
