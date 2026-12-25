<?php

namespace App\Filament\Pages\Auth;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Auth\Login as BaseLogin;
use Illuminate\Validation\ValidationException;

class Login extends BaseLogin
{
    /**
     * Şifresi doğru ama erişimi kapalı olan kişi nedenini görür; yanlış şifrede hesap hakkında bilgi verilmez.
     */
    protected function throwFailureValidationException(): never
    {
        $credentials = $this->getCredentialsFromFormData($this->form->getState());
        $provider = Filament::auth()->getProvider();
        $user = $provider->retrieveByCredentials($credentials);

        if ($user instanceof User && $provider->validateCredentials($user, $credentials) && ! $user->panelAccess()->allowsLogin()) {
            throw ValidationException::withMessages(['data.email' => __('ui.panel_access_closed_login')]);
        }

        parent::throwFailureValidationException();
    }
}
