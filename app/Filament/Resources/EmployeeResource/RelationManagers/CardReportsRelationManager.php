<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Filament\Resources\StaffResource\RelationManagers\ReportsRelationManager;
use App\Models\Scopes\AuthorizedReportScope;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Departman değiştiren kişinin eski departmanındaki günler İK'ya açılmasın diye kayıtlar ayrıca yetkiden geçer.
 */
class CardReportsRelationManager extends ReportsRelationManager
{
    protected static string $relationship = 'cardReports';

    protected static ?string $icon = 'heroicon-o-clock';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('ui.card_history');
    }

    public function table(Table $table): Table
    {
        $table = parent::table($table)
            ->heading(__('ui.card_history'))
            ->paginated([10, 25, 50])
            ->modifyQueryUsing(fn (Builder $query): Builder => AuthorizedReportScope::apply($query, auth()->user()));

        $table->getFilter('today')?->default(false);

        return $table;
    }
}
