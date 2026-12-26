<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\UserResource;
use App\Models\Scopes\AuthorizedUserScope;
use App\Models\User;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

/**
 * Şu an panelde olan diğer kullanıcılar; kişisel bilgi olduğu için yalnızca super_admin ve ayrıca izin verilenler görür.
 */
class OnlineUsers extends Widget
{
    public const PERMISSION = 'view_online_users';

    public const LIMIT = 11;

    protected static string $view = 'filament.widgets.online-users';

    protected static ?int $sort = 50;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    #[Locked]
    public string $onlineIds = '';

    public static function canView(): bool
    {
        return auth()->user()->hasRole('super_admin') || auth()->user()->can(self::PERMISSION);
    }

    public function mount(): void
    {
        $this->onlineIds = $this->currentIds();
    }

    /**
     * Birkaç saniyede bir çağrılır, kart yalnızca panele giren veya çıkan olduğunda yeniden çizilir.
     */
    public function refreshOnline(): void
    {
        abort_unless(static::canView(), 403);

        $ids = $this->currentIds();

        if ($ids === $this->onlineIds) {
            $this->skipRender();

            return;
        }

        $this->onlineIds = $ids;
    }

    private function currentIds(): string
    {
        return $this->online()->orderBy('id')->pluck('id')->implode(',');
    }

    /**
     * İzin bütün kullanıcıları kapsar; kullanıcı listesindeki kapsamdan bağımsızdır.
     */
    private function online(): Builder
    {
        return User::query()
            ->whereKeyNot([auth()->id(), AuthorizedUserScope::PHANTOM_USER_ID])
            ->online();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $users = $this->online()->with('roles')->orderBy('name')->get();
        $listUrl = UserResource::seesActivity() && UserResource::canViewAny() ? UserResource::getUrl('index', ['activeTab' => 'online']) : null;

        return [
            'total' => $users->count(),
            'users' => $listUrl ? $users->take(self::LIMIT) : $users,
            'listUrl' => $listUrl,
        ];
    }
}
