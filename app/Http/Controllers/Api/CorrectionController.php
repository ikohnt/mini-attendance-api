<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\GeminiCorrectionException;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Correction;
use App\Models\Shift;
use App\Models\WorkSite;
use App\Services\AttendanceService;
use App\Services\GeminiCorrectionParser;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CorrectionController extends Controller
{
    public function __construct(
        private readonly GeminiCorrectionParser $parser,
        private readonly AttendanceService $attendanceService,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'text' => ['required', 'string', 'max:500'],
        ]);

        $now = now('Asia/Jakarta');

        try {
            $parsed = $this->parser->parse($validated['text'], $now);
        } catch (GeminiCorrectionException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], $e->statusCode);
        }

        $date = $parsed['date'];
        $time = $parsed['time'];
        $reason = $parsed['reason'];

        $errors = [];
        $normalizedTime = null;

        if ($date === null) {
            $errors['date'][] = 'Tanggal tidak ditemukan pada teks koreksi.';
        } elseif (! $this->isValidDate($date)) {
            $errors['date'][] = 'Format tanggal hasil parsing tidak valid (harus YYYY-MM-DD).';
        }

        if ($time === null) {
            $errors['time'][] = 'Jam tidak ditemukan pada teks koreksi.';
        } else {
            $normalizedTime = $this->normalizeTime($time);
            if ($normalizedTime === null) {
                $errors['time'][] = 'Format jam hasil parsing tidak valid (harus HH:MM).';
            }
        }

        if ($errors !== []) {
            return response()->json([
                'message' => 'Teks koreksi harus mencantumkan tanggal dan jam yang jelas.',
                'errors' => $errors,
            ], 422);
        }

        $requestedAt = Carbon::createFromFormat(
            'Y-m-d H:i:s',
            "{$date} {$normalizedTime}",
            'Asia/Jakarta'
        );

        if ($requestedAt->greaterThan($now)) {
            return response()->json([
                'message' => 'Tanggal dan jam koreksi tidak boleh di masa depan.',
                'errors' => [
                    'date_time' => ['Tanggal dan jam koreksi berada di masa depan.'],
                ],
            ], 422);
        }

        $correction = Correction::create([
            'user_id' => $request->user()->id,
            'raw_text' => $validated['text'],
            'requested_date' => $date,
            'requested_time' => $normalizedTime,
            'reason' => $reason,
            'status' => 'pending',
        ]);

        return response()->json([
            'id' => $correction->id,
            'status' => $correction->status,
            'requested_date' => $correction->requested_date,
            'requested_time' => $correction->requested_time,
            'reason' => $correction->reason,
            'raw_text' => $correction->raw_text,
        ], 201);
    }

    public function approve(Request $request, Correction $correction): JsonResponse
    {
        if ($request->user()->role !== 'monitor') {
            return response()->json([
                'message' => 'Only users with the monitor role can review corrections.',
            ], 403);
        }

        if ($correction->user_id === $request->user()->id) {
            return response()->json([
                'message' => 'You cannot approve your own correction.',
            ], 403);
        }

        try {
            return DB::transaction(function () use ($request, $correction): JsonResponse {
                $locked = Correction::whereKey($correction->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->status !== 'pending') {
                    return response()->json([
                        'message' => 'Correction has already been reviewed.',
                    ], 409);
                }

                $attendanceExists = Attendance::where('user_id', $locked->user_id)
                    ->where('check_in_date', $locked->requested_date)
                    ->exists();

                if ($attendanceExists) {
                    return response()->json([
                        'message' => 'Attendance record already exists for this date.',
                    ], 409);
                }

                $shift = Shift::first();
                $site = WorkSite::first();

                if (! $shift || ! $site) {
                    return response()->json([
                        'message' => 'Konfigurasi shift atau lokasi kerja belum tersedia.',
                    ], 422);
                }

                $checkInAt = Carbon::createFromFormat(
                    'Y-m-d H:i:s',
                    "{$locked->requested_date} {$locked->requested_time}",
                    'Asia/Jakarta'
                );

                $attendanceStatus = $this->attendanceService->resolveStatus($checkInAt, $shift);

                $attendance = Attendance::create([
                    'user_id' => $locked->user_id,
                    'shift_id' => $shift->id,
                    'site_id' => $site->id,
                    'check_in_at' => $checkInAt,
                    'check_in_date' => $locked->requested_date,
                    'lat' => null,
                    'lng' => null,
                    'distance_m' => null,
                    'status' => $attendanceStatus,
                    'source' => 'correction',
                ]);

                $reviewedAt = now('Asia/Jakarta');

                $locked->update([
                    'status' => 'approved',
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => $reviewedAt,
                ]);

                return response()->json([
                    'id' => $locked->id,
                    'status' => $locked->status,
                    'requested_date' => $locked->requested_date,
                    'requested_time' => $locked->requested_time,
                    'reviewed_by' => $locked->reviewed_by,
                    'reviewed_at' => $reviewedAt->toIso8601String(),
                    'attendance' => [
                        'id' => $attendance->id,
                        'status' => $attendance->status,
                        'source' => $attendance->source,
                        'check_in_at' => $attendance->check_in_at->timezone('Asia/Jakarta')->toIso8601String(),
                    ],
                ], 200);
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json([
                'message' => 'Attendance record already exists for this date.',
            ], 409);
        }
    }

    public function reject(Request $request, Correction $correction): JsonResponse
    {
        if ($request->user()->role !== 'monitor') {
            return response()->json([
                'message' => 'Only users with the monitor role can review corrections.',
            ], 403);
        }

        if ($correction->user_id === $request->user()->id) {
            return response()->json([
                'message' => 'You cannot approve your own correction.',
            ], 403);
        }

        return DB::transaction(function () use ($request, $correction): JsonResponse {
            $locked = Correction::whereKey($correction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'pending') {
                return response()->json([
                    'message' => 'Correction has already been reviewed.',
                ], 409);
            }

            $reviewedAt = now('Asia/Jakarta');

            $locked->update([
                'status' => 'rejected',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => $reviewedAt,
            ]);

            return response()->json([
                'id' => $locked->id,
                'status' => $locked->status,
                'requested_date' => $locked->requested_date,
                'requested_time' => $locked->requested_time,
                'reviewed_by' => $locked->reviewed_by,
                'reviewed_at' => $reviewedAt->toIso8601String(),
            ], 200);
        });
    }

    private function isValidDate(string $date): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }

        $parsed = Carbon::createFromFormat('!Y-m-d', $date, 'Asia/Jakarta');

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    private function normalizeTime(string $time): ?string
    {
        if (! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $time)) {
            return null;
        }

        return strlen($time) === 5 ? "{$time}:00" : $time;
    }
}
