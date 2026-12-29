<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable([
    'user_id',
    'shift_id',
    'site_id',
    'check_in_at',
    'check_in_date',
    'lat',
    'lng',
    'distance_m',
    'status',
    'source',
])]
class Attendance extends Model
{
    protected $table = 'attendance';

    protected static function booted(): void
    {
        static::saving(function (self $attendance): void {
            if (! empty($attendance->check_in_date)) {
                $attendance->check_in_date = Carbon::parse($attendance->check_in_date)->toDateString();
            } elseif ($attendance->check_in_at !== null) {
                $attendance->check_in_date = Carbon::parse($attendance->check_in_at)->toDateString();
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'check_in_at' => 'datetime',
            'lat' => 'float',
            'lng' => 'float',
            'distance_m' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(WorkSite::class, 'site_id');
    }
}
