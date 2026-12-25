<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Enums\ManagerTypeEnum;
use App\Models\Manager;
use App\Models\Scopes\AuthorizedManagerScope;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

/**
 * Kişinin şimdiki ve önceki amirleri; kullanıcının göremediği amirler listelenmez.
 */
class ManagersRelationManager extends RelationManager
{
    protected static string $relationship = 'staffs';

    protected static ?string $icon = 'heroicon-o-user';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('ui.manager_history');
    }

    #[On('managers-assigned')]
    public function refreshAfterAssignment(): void {}

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('ui.manager_history'))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->withTrashed()
                ->whereIn('manager_id', AuthorizedManagerScope::apply(Manager::query(), auth()->user())
                    ->where('type', ManagerTypeEnum::MANAGER)
                    ->select('managers.id'))
                ->with(['manager.employee.department', 'createdBy']))
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25, 50])
            ->emptyStateHeading(__('ui.no_manager'))
            ->columns([
                Tables\Columns\TextColumn::make('manager.employee.full_name')
                    ->label(__('ui.manager'))
                    ->weight(FontWeight::SemiBold),
                Tables\Columns\TextColumn::make('manager.employee.department.display_name')
                    ->label(__('ui.department'))
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('ui.assigned_at'))
                    ->dateTime()
                    ->sortable(),
                Tables\Columns\TextColumn::make('deleted_at')
                    ->label(__('ui.assignment_ended_at'))
                    ->dateTime()
                    ->placeholder(__('ui.assignment_continues')),
                Tables\Columns\TextColumn::make('createdBy.name')
                    ->label(__('ui.created_by'))
                    ->placeholder('-'),
            ]);
    }
}
