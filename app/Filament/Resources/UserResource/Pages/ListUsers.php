<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Enums\ManagerStatusEnum;
use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    #[Locked]
    public ?string $activityKey = null;

    public function mount(): void
    {
        parent::mount();

        $this->activityKey = $this->currentActivityKey();
    }

    /**
     * Birkaç saniyede bir çağrılır; liste ancak panele giren veya çıkan olduğunda, bir de
     * "5 dakika önce" yazıları için dakikada bir yeniden çizilir.
     */
    public function refreshActivity(): void
    {
        $key = $this->currentActivityKey();

        if ($key === $this->activityKey) {
            $this->skipRender();

            return;
        }

        $this->activityKey = $key;
    }

    private function currentActivityKey(): ?string
    {
        return UserResource::seesActivity()
            ? UserResource::getEloquentQuery()->online()->orderBy('id')->pluck('id')->implode(',').'|'.now()->format('H:i')
            : null;
    }

    public function getFooter(): ?View
    {
        return UserResource::seesActivity() ? view('filament.components.online-poll') : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        $tabs = [];
        $count = fn (?ManagerStatusEnum $status = null): int => UserResource::getEloquentQuery()
            ->when($status, fn ($query) => $query->where('status', $status))
            ->count();

        $tabs['all'] = Tab::make(__('ui.all'))
            ->badge($count());

        if (UserResource::seesActivity()) {
            $tabs['online'] = Tab::make(__('ui.online_now'))
                ->badge(UserResource::getEloquentQuery()->online()->count())
                ->badgeIcon('heroicon-m-signal')
                ->badgeColor('success')
                ->modifyQueryUsing(fn ($query) => $query->online());
        }

        $tabs['active'] = Tab::make(__('ui.active'))
            ->badge($count(ManagerStatusEnum::ACTIVE))
            ->badgeIcon('heroicon-o-check-circle')
            ->badgeColor('success')
            ->modifyQueryUsing(fn ($query) => $query->where('status', ManagerStatusEnum::ACTIVE));

        $tabs['inactive'] = Tab::make(__('ui.inactive'))
            ->badge($count(ManagerStatusEnum::INACTIVE))
            ->badgeIcon('heroicon-o-x-circle')
            ->badgeColor('danger')
            ->modifyQueryUsing(fn ($query) => $query->where('status', ManagerStatusEnum::INACTIVE));

        return $tabs;
    }
}
