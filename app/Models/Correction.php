<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable([
    'user_id',
    'raw_text',
    'requested_date',
    'requested_time',
    'reason',
    'status',
    'reviewed_by',
    'reviewed_at',
])]
class Correction extends Model
{
    protected static function booted(): void
    {
        static::saving(function (self $correction): void {
            if (! empty($correction->requested_date)) {
                $correction->requested_date = Carbon::parse($correction->requested_date)->toDateString();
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
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
