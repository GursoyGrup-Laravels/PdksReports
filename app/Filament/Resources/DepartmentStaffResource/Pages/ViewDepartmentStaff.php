<?php

namespace App\Filament\Resources\DepartmentStaffResource\Pages;

use App\Filament\Resources\DepartmentStaffResource;
use App\Filament\Resources\EmployeeResource\Pages\ViewEmployee;

class ViewDepartmentStaff extends ViewEmployee
{
    protected static string $resource = DepartmentStaffResource::class;

    protected function authorizeAccess(): void
    {
        abort_unless(DepartmentStaffResource::canViewAny(), 403);

        parent::authorizeAccess();
    }
}
