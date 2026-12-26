<?php

namespace App\Models;

use App\Enums\AnnouncementStatusEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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

    /**
     * Panele girebildiği hâlde duyuruyu henüz kapatmamış kullanıcılar; erişimi kapalı olanlar beklenmez.
     *
     * @return Collection<int, User>
     */
    public function nonReaders(): Collection
    {
        return User::query()
            ->with('employee')
            ->whereNotIn('id', $this->readers()->select('users.id'))
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user): bool => $user->panelAccess()->allowsLogin())
            ->values();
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

    /**
     * Başlığın başına yazılan simge; pencerede başlıktan ayrı, rozet içinde gösterilir.
     */
    public function symbol(): ?string
    {
        return preg_match('/^[\x{2190}-\x{2BFF}\x{1F000}-\x{1FAFF}][\x{FE0F}\x{200D}\x{2190}-\x{2BFF}\x{1F000}-\x{1FAFF}]*(?=\s*\S)/u', $this->title, $match) ? $match[0] : null;
    }

    public function titleWithoutSymbol(): string
    {
        return trim(mb_substr($this->title, mb_strlen((string) $this->symbol())));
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
