<?php

namespace App\Policies;

use App\Models\User;
use Filament\Actions\Exports\Models\Export;

class ExportPolicy
{
    /**
     * İndirme adresi panel dışında kaldığı için erişimi kapanan kullanıcı burada da durdurulur.
     */
    public function view(User $user, Export $export): bool
    {
        return $export->user()->is($user) && $user->panelAccess()->allowsLogin();
    }
}
