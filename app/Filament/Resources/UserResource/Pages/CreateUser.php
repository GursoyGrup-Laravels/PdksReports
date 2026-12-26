<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\Employee;
use App\Models\Report;
use App\Models\Scopes\UserAccess;
use App\Services\PasswordLinkService;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        abort_unless(UserAccess::selectableEmployees(auth()->user())->whereKey($data['employee_id'])->exists(), 403);

        $data['created_by'] = auth()->user()->id;
        $data['tc_no'] = $data['employee_id'];

        $employee = Employee::find($data['employee_id']);

        if ($employee) {
            $data['name'] = $employee->full_name;
        } else {
            session()->flash('error', 'Çalışan bulunamadı.');
        }

        // Kimsenin görmediği geçici değer; kişi şifresini davet bağlantısıyla kendisi belirler
        $data['password'] = Str::password(40);

        return $data;
    }

    protected function afterCreate(): void
    {
        UserResource::notifyPasswordLinkResult($this->record, app(PasswordLinkService::class)->invite($this->record));
    }
}
