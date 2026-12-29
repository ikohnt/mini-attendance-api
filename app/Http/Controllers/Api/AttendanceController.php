<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Shift;
use App\Services\AttendanceService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService
    ) {}

    public function checkIn(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $user = $request->user();
        $now = now('Asia/Jakarta');
        $today = $now->toDateString();

        $alreadyCheckedIn = Attendance::where('user_id', $user->id)
            ->where('check_in_date', $today)
            ->exists();

        if ($alreadyCheckedIn) {
            return response()->json([
                'message' => 'Anda sudah check-in hari ini.',
            ], 409);
        }

        $shift = Shift::first();
        $nearest = $this->attendanceService->findNearestSite(
            (float) $validated['lat'],
            (float) $validated['lng']
        );

        if (! $shift || ! $nearest) {
            return response()->json([
                'message' => 'Konfigurasi shift atau lokasi kerja belum tersedia.',
            ], 422);
        }

        $site = $nearest['site'];
        $distanceM = $nearest['distance_m'];

        if ($distanceM > $site->radius_m) {
            return response()->json([
                'message' => 'Lokasi Anda di luar radius yang diizinkan.',
                'distance_m' => $distanceM,
                'radius_m' => (int) $site->radius_m,
            ], 422);
        }

        $status = $this->attendanceService->resolveStatus($now, $shift);

        try {
            $attendance = Attendance::create([
                'user_id' => $user->id,
                'shift_id' => $shift->id,
                'site_id' => $site->id,
                'check_in_at' => $now,
                'check_in_date' => $today,
                'lat' => (float) $validated['lat'],
                'lng' => (float) $validated['lng'],
                'distance_m' => $distanceM,
                'status' => $status,
                'source' => 'gps',
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json([
                'message' => 'Anda sudah check-in hari ini.',
            ], 409);
        }

        return response()->json([
            'status' => $attendance->status,
            'distance_m' => (float) $attendance->distance_m,
            'check_in_at' => $attendance->check_in_at->timezone('Asia/Jakarta')->toIso8601String(),
        ], 201);
    }

    public function me(Request $request): JsonResponse
    {
        $records = $request->user()
            ->attendances()
            ->with(['shift:id,name,start_time,end_time', 'site:id,name,radius_m'])
            ->orderByDesc('check_in_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Attendance $attendance) => [
                'id' => $attendance->id,
                'status' => $attendance->status,
                'source' => $attendance->source ?? 'gps',
                'distance_m' => $attendance->distance_m !== null ? (float) $attendance->distance_m : null,
                'lat' => $attendance->lat !== null ? (float) $attendance->lat : null,
                'lng' => $attendance->lng !== null ? (float) $attendance->lng : null,
                'check_in_at' => $attendance->check_in_at->timezone('Asia/Jakarta')->toIso8601String(),
                'site' => $attendance->site?->name,
                'shift' => $attendance->shift?->name,
            ])
            ->values();

        return response()->json([
            'data' => $records,
        ]);
    }
}
