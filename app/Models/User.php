<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\BooleanStatusEnum;
use App\Enums\ManagerStatusEnum;
use App\Enums\PanelAccessEnum;
use App\Enums\UserTypeEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Permission\Traits\HasRoles;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use App\Enums\ActiveStatusEnum;
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;
    use SoftDeletes;
    use HasRoles;

    /**
     * Açık ve görünen her panel sekmesi 30 saniyede bir sunucuya uğrar; bu süre içinde uğrayan panelde sayılır.
     */
    public const ONLINE_SECONDS = 90;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'employee_id',
        'name',
        'email',
        'phone',
        'status',
        'is_manager',
        'password',
        'project_id',
        'project_name',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => ManagerStatusEnum::class,
            'is_manager' => BooleanStatusEnum::class,
            'access_decision' => 'boolean',
            'access_decided_at' => 'datetime',
            'invited_at' => 'datetime',
        ];
    }

    // Relation with managers
    public function managers()
    {
        return $this->hasOne(Manager::class, 'employee_id', 'employee_id');
    }

    // Relation with employee
    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'id');
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->panelAccess()->allowsLogin();
    }

    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if ($user->isDirty('password')) {
                $user->invited_at = null;
            }

            if ($user->isDirty('employee_id')) {
                $user->forceFill(['access_decision' => null, 'access_decided_by' => null, 'access_decided_at' => null]);
            }
        });
    }

    /**
     * Erişim personelin güncel durumuna bağlıdır; personele bağlı olmayan hesapta yalnızca kullanıcının durumu geçerlidir.
     */
    public function panelAccess(): PanelAccessEnum
    {
        if ($this->status !== ManagerStatusEnum::ACTIVE) {
            return PanelAccessEnum::Closed;
        }

        if ($this->hasLostEmployee()) {
            return PanelAccessEnum::Closed;
        }

        return match ($this->employee?->status) {
            null, ManagerStatusEnum::ACTIVE => PanelAccessEnum::Open,
            ManagerStatusEnum::INACTIVE => PanelAccessEnum::Closed,
            ManagerStatusEnum::UNDEFINED => match ($this->access_decision) {
                null => PanelAccessEnum::Pending,
                true => PanelAccessEnum::Open,
                false => PanelAccessEnum::Closed,
            },
        };
    }

    /**
     * Bağlı olduğu personel silinmiş ya da PDKS listesinden çıkmışsa kişi ayrılmış sayılır.
     */
    public function hasLostEmployee(): bool
    {
        return $this->employee_id > 0 && ($this->employee === null || $this->employee->isMissingFromSource());
    }

    public function panelAccessReason(): ?string
    {
        if ($this->status !== ManagerStatusEnum::ACTIVE) {
            return __('ui.panel_access_reason_user');
        }

        if ($this->hasLostEmployee()) {
            return __('ui.panel_access_reason_missing');
        }

        return match ($this->employee?->status) {
            ManagerStatusEnum::INACTIVE => __('ui.panel_access_reason_passive'),
            ManagerStatusEnum::UNDEFINED => $this->access_decision === null
                ? __('ui.panel_access_reason_undefined')
                : __('ui.panel_access_reason_decided', [
                    'name' => $this->accessDecidedBy?->name ?? '-',
                    'date' => $this->access_decided_at?->format('d.m.Y H:i'),
                ]),
            default => null,
        };
    }

    public function decideAccess(bool $open, User $decidedBy): void
    {
        abort_unless($decidedBy->hasRole('super_admin') && ($open || ! $decidedBy->is($this)), 403);
        abort_unless($this->employee?->status === ManagerStatusEnum::UNDEFINED, 409);

        $this->forceFill(['access_decision' => $open, 'access_decided_by' => $decidedBy->id, 'access_decided_at' => now()])->save();
    }

    public function scopeAwaitingAccessDecision(Builder $query): Builder
    {
        return $query->where('status', ManagerStatusEnum::ACTIVE)
            ->whereNull('access_decision')
            ->whereHas('employee', fn (Builder $query): Builder => $query->inSource()->where('status', ManagerStatusEnum::UNDEFINED));
    }

    public function scopeWithLastActivity(Builder $query): Builder
    {
        $activity = fn (string $column): \Illuminate\Database\Query\Builder => DB::table('user_activities')->select($column)->whereColumn('user_activities.user_id', 'users.id');

        return $query->addSelect(['last_seen_at' => $activity('last_seen_at'), 'signed_out' => $activity('signed_out')])
            ->withCasts(['last_seen_at' => 'datetime', 'signed_out' => 'boolean']);
    }

    public function scopeOnline(Builder $query): Builder
    {
        return $query->where('status', ManagerStatusEnum::ACTIVE)
            ->whereIn('id', DB::table('user_activities')
                ->select('user_id')
                ->where('signed_out', false)
                ->where('last_seen_at', '>=', now()->subSeconds(static::ONLINE_SECONDS)))
            ->where(fn (Builder $query): Builder => $query
                ->where('employee_id', '<=', 0)
                ->orWhereHas('employee', fn (Builder $query): Builder => $query->inSource()->where('status', ManagerStatusEnum::ACTIVE))
                ->orWhere(fn (Builder $query): Builder => $query
                    ->whereHas('employee', fn (Builder $query): Builder => $query->inSource()->where('status', ManagerStatusEnum::UNDEFINED))
                    ->where(fn (Builder $query): Builder => $query->whereNull('access_decision')->orWhere('access_decision', true))));
    }

    /**
     * Erişimi kapatılan kişinin açık kalan sekmesi sunucuya uğramaya devam eder ama panelde sayılmaz.
     */
    public function isOnline(): bool
    {
        return $this->last_seen_at !== null
            && ! $this->signed_out
            && $this->last_seen_at->gte(now()->subSeconds(static::ONLINE_SECONDS))
            && $this->panelAccess()->allowsLogin();
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/u', trim($this->name), -1, PREG_SPLIT_NO_EMPTY);

        return mb_substr($words[0] ?? '', 0, 1).(count($words) > 1 ? mb_substr(end($words), 0, 1) : '');
    }

    public function accessDecidedBy(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'access_decided_by');
    }

    /**
     * Kimse kendi izinlerinden fazlasını veya super_admin rolünü veremez.
     */
    public function canGrantRole(\Spatie\Permission\Models\Role $role): bool
    {
        if ($this->hasRole('super_admin')) {
            return true;
        }

        return $role->name !== 'super_admin'
            && $role->permissions->pluck('id')->diff($this->getAllPermissions()->pluck('id'))->isEmpty();
    }

    /**
     * @return list<int>
     */
    public function grantableRoleIds(): array
    {
        return \Spatie\Permission\Models\Role::with('permissions')->get()
            ->filter(fn ($role): bool => $this->canGrantRole($role))
            ->pluck('id')
            ->values()
            ->all();
    }

    public function canManageUser(User $target): bool
    {
        return $target->roles->every(fn ($role): bool => $this->canGrantRole($role))
            && ($this->hasRole('super_admin')
                || $target->permissions->pluck('id')->diff($this->getAllPermissions()->pluck('id'))->isEmpty());
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

//    public static function query()
//    {
//        $hasPermission = auth()->user()->hasRole('super_admin') || auth()->user()->can('view_all_users');
//
//        if ($hasPermission) {
//            return parent::query();
//        } else {
//            return parent::query()->where('created_by', auth()->id());
//        }
//    }
}
