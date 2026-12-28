<?php

namespace App\Services;

use App\Models\Shift;
use App\Models\WorkSite;
use Illuminate\Support\Carbon;

class AttendanceService
{
    private const EARTH_RADIUS_METERS = 6371000.0;

    public function haversineDistanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round(self::EARTH_RADIUS_METERS * $c, 2);
    }

    /**
     * Find the nearest work site and its Haversine distance in meters.
     *
     * @return array{site: WorkSite, distance_m: float}|null
     */
    public function findNearestSite(float $lat, float $lng): ?array
    {
        $sites = WorkSite::all();

        if ($sites->isEmpty()) {
            return null;
        }

        $nearest = null;
        $minDistance = null;

        foreach ($sites as $site) {
            $distance = $this->haversineDistanceMeters($lat, $lng, (float) $site->lat, (float) $site->lng);

            if ($minDistance === null || $distance < $minDistance) {
                $minDistance = $distance;
                $nearest = $site;
            }
        }

        return [
            'site' => $nearest,
            'distance_m' => $minDistance,
        ];
    }

    public function resolveStatus(Carbon $checkInAt, Shift $shift): string
    {
        $jakartaTime = $checkInAt->copy()->timezone('Asia/Jakarta');

        $deadline = Carbon::createFromFormat(
            'Y-m-d H:i:s',
            $jakartaTime->toDateString().' '.$shift->start_time,
            'Asia/Jakarta'
        )->addMinutes($shift->late_tolerance_minutes);

        return $jakartaTime->greaterThan($deadline) ? 'late' : 'on_time';
    }
}
