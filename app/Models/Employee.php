<?php

namespace App\Models;

use App\Enums\BooleanStatusEnum;
use App\Enums\ManagerStatusEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\HtmlString;

class Employee extends Model
{
    use Notifiable, SoftDeletes;

    protected $fillable = [
        'emp_code',
        'department_id',
        'tc_no',
        'first_name',
        'last_name',
        'email',
        'status',
        'create_time',
        'update_time',
        'is_manager',
        'is_staff',
        'is_mailable',
        'deleted_by',
    ];

    protected $casts = [
        'status' => ManagerStatusEnum::class,
        'is_manager' => BooleanStatusEnum::class,
        'is_staff' => BooleanStatusEnum::class,
        'is_mailable' => BooleanStatusEnum::class,
        'missing_since' => 'datetime',
    ];

    /**
     * Personelin durumu değişince "Tanımsız" için verilmiş erişim kararı düşer.
     */
    protected static function booted(): void
    {
        static::updated(function (Employee $employee): void {
            if ($employee->wasChanged('status')) {
                User::where('employee_id', $employee->id)->whereNotNull('access_decided_at')->toBase()
                    ->update(['access_decision' => null, 'access_decided_by' => null, 'access_decided_at' => null]);
            }
        });
    }

    /**
     * Tek bir eksik liste kimsenin erişimini kapatmasın diye bu süre boyunca (en az iki eşitleme) beklenir.
     */
    public const MISSING_GRACE_MINUTES = 20;

    /**
     * PDKS listesinde bulunan (veya yeni kaybolmuş) personel.
     */
    public function scopeInSource(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where(fn (\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder => $query
            ->whereNull('employees.missing_since')
            ->orWhere('employees.missing_since', '>', now()->subMinutes(self::MISSING_GRACE_MINUTES)));
    }

    public function isMissingFromSource(): bool
    {
        return $this->missing_since !== null && $this->missing_since->lte(now()->subMinutes(self::MISSING_GRACE_MINUTES));
    }

    //relation with Report model
    public function reports()
    {
        return $this->hasMany(Report::class, 'employee_id', 'employee_id');
    }

    /**
     * Pasif dönemler dahil kart kayıtları; reports() ilişkisinin yerel anahtarı employees tablosunda bulunmadığı için ayrı tanımlıdır.
     */
    public function cardReports(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Report::class, 'employee_id', 'id');
    }

    // Accessor for full name
    /**
     * TC numarasını ilk 3 ve son 3 hanesi görünecek şekilde maskeler.
     */
    public static function maskTcNo(?string $tcNo): ?string
    {
        $tcNo = trim((string) $tcNo);

        if ($tcNo === '') {
            return null;
        }

        if (mb_strlen($tcNo) <= 6) {
            return str_repeat('*', mb_strlen($tcNo));
        }

        return mb_substr($tcNo, 0, 3).str_repeat('*', mb_strlen($tcNo) - 6).mb_substr($tcNo, -3);
    }

    /**
     * Yetkili kullanıcıya varsayılan olarak maskeli, göz düğmesiyle açılabilen TC gösterimi.
     */
    public static function revealableTcNo(?string $tcNo): ?HtmlString
    {
        $masked = self::maskTcNo($tcNo);

        if ($masked === null) {
            return null;
        }

        return new HtmlString(view('filament.components.tc-no', ['tcNo' => trim((string) $tcNo), 'masked' => $masked])->render());
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    // Amaç: En son raporu alarak çalışanın en güncel bilgilerine erişmek, çünkü bazı sütunlar employee tablosunda değil, report tablosunda bulunuyor.
    // Örneğin: department_name, position_name gibi.
    public function latestReport()
    {
        return $this->hasOne(Report::class, 'employee_id', 'id')->latestOfMany();
    }

    public function department(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    //relation with Manager model
    public function manager()
    {
        return $this->hasOne(Manager::class, 'employee_id', 'id');
    }

    /**
     * Bu kişi amirse kendisine bağlı atamalar.
     */
    public function team(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(Staff::class, Manager::class, 'employee_id', 'manager_id', 'id', 'id');
    }

    //relation with Staff model
    public function staffs()
    {
        return $this->hasMany(Staff::class, 'employee_id', 'id');
    }

}
