<?php

namespace App\Filament\Access;

use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Schemas\Components\Component;

class SetPassword extends ResetPassword
{
    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()->minLength(12)->maxLength(72);
    }
}
