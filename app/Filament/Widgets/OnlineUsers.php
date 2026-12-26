<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\UserResource;
use Filament\Widgets\Widget;
use Livewire\Attributes\Locked;

/**
 * Şu an panelde olan diğer kullanıcılar; kişisel bilgi olduğu için yalnızca super_admin görür.
 */
class OnlineUsers extends Widget
{
    public const LIMIT = 12;

    protected static string $view = 'filament.widgets.online-users';

    protected static ?int $sort = 50;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    #[Locked]
    public string $onlineIds = '';

    public static function canView(): bool
    {
        return UserResource::seesActivity();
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
        return UserResource::getEloquentQuery()->online()->orderBy('id')->pluck('id')->implode(',');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $users = UserResource::getEloquentQuery()->online()->with('roles')->orderBy('name')->get();

        return [
            'total' => $users->count(),
            'users' => $users->take(self::LIMIT),
            'listUrl' => UserResource::canViewAny() ? UserResource::getUrl('index', ['activeTab' => 'online']) : null,
        ];
    }
}
