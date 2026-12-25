<?php

namespace App\Models;

use App\Enums\AnnouncementStatusEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Announcement extends Model
{
    protected $fillable = [
        'title',
        'body',
        'is_active',
        'starts_at',
        'ends_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'starts_at' => 'date',
        'ends_at' => 'date',
    ];

    public function readers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'announcement_reads')->withPivot('read_at');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Bugün yayında olanlar; bitiş günü dahildir.
     */
    public function scopePublished(Builder $query): void
    {
        $today = today()->toDateString();

        $query->where('is_active', true)
            ->whereDate('starts_at', '<=', $today)
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', $today));
    }

    public function scopeUnreadBy(Builder $query, User $user): void
    {
        $query->whereDoesntHave('readers', fn (Builder $query) => $query->whereKey($user->getKey()));
    }

    public function getStatusAttribute(): AnnouncementStatusEnum
    {
        return match (true) {
            ! $this->is_active => AnnouncementStatusEnum::Off,
            $this->starts_at->isAfter(today()) => AnnouncementStatusEnum::Scheduled,
            $this->ends_at?->isBefore(today()) ?? false => AnnouncementStatusEnum::Ended,
            default => AnnouncementStatusEnum::Published,
        };
    }
}
