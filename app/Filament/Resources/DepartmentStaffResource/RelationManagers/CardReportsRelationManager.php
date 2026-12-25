<?php

namespace App\Filament\Resources\DepartmentStaffResource\RelationManagers;

use App\Filament\Resources\StaffResource\RelationManagers\ReportsRelationManager;
use App\Models\Scopes\AuthorizedReportScope;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Departman değiştiren kişinin eski departmanındaki günler İK'ya açılmasın diye kayıtlar ayrıca yetkiden geçer.
 */
class CardReportsRelationManager extends ReportsRelationManager
{
    protected static string $relationship = 'cardReports';

    public function table(Table $table): Table
    {
        return parent::table($table)
            ->modifyQueryUsing(fn (Builder $query): Builder => AuthorizedReportScope::apply($query, auth()->user()));
    }
}
