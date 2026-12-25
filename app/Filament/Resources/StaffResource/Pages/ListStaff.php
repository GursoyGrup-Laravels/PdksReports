<?php

namespace App\Filament\Resources\StaffResource\Pages;

use App\Filament\Resources\DepartmentStaffResource;
use App\Filament\Resources\StaffResource;
use App\Models\Scopes\UserAccess;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListStaff extends ListRecords
{
    protected static string $resource = StaffResource::class;

    public function mount(): void
    {
        parent::mount();

        if (UserAccess::listsStaffByDepartment(auth()->user())) {
            $this->redirect(DepartmentStaffResource::getUrl());
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
