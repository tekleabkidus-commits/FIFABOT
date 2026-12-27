<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\Hidden;
use Filament\Schemas\Components\Component;

/** Email and password once; the device then stays signed in until Sign out. */
class Login extends BaseLogin
{
    public function getHeading(): string
    {
        return 'Welcome back';
    }

    public function getSubheading(): string
    {
        return 'Sign in once. This device stays signed in until you sign out.';
    }

    protected function getRememberFormComponent(): Component
    {
        return Hidden::make('remember')->default(true)->dehydrateStateUsing(fn (): bool => true);
    }
}
