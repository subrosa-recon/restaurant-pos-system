<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

#[Layout('layouts.public')]
#[Title('Staff Login — Restaurant POS')]
class StaffLogin extends Component
{
    #[Validate('required|string|max:60')]
    public string $username = '';

    #[Validate('required|string|min:6|max:120')]
    public string $password = '';

    public bool $remember = false;

    public function authenticate(): void
    {
        $password = $this->password;
        try {
            $this->validate();
        } finally {
            $this->password = '';
        }

        $username = trim($this->username);
        $ip = (string) request()->ip();
        $throttleKey = Str::lower($username).'|'.$ip;
        $sourceKey = 'staff-login-source:'.$ip;

        if (RateLimiter::tooManyAttempts($throttleKey, 5) || RateLimiter::tooManyAttempts($sourceKey, 30)) {
            $this->addError('username', 'Too many sign-in attempts. Try again in a minute.');

            return;
        }

        $user = User::query()->where('username', $username)->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            RateLimiter::hit($throttleKey, 60);
            RateLimiter::hit($sourceKey, 60);
            AuditLog::record(
                'staff.login_failed',
                $user,
                null,
                ['username' => Str::limit($username, 60)],
            );
            $this->addError('username', 'Invalid staff username or password.');
            return;
        }

        if (! $user->is_active || $user->deleted_at !== null) {
            RateLimiter::hit($throttleKey, 60);
            RateLimiter::hit($sourceKey, 60);
            AuditLog::record(
                'staff.login_inactive',
                $user,
                null,
                ['username' => $username],
                $user->id,
            );
            $this->addError('username', 'This staff account has been deactivated. Contact a manager.');
            return;
        }

        RateLimiter::clear($throttleKey);
        Auth::login($user, $this->remember);
        session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();
        AuditLog::record(
            'staff.login',
            $user,
            null,
            ['role' => $user->role->value],
            $user->id,
        );

        $this->redirectIntended(
            default: route($user->role->defaultRoute()),
            navigate: true,
        );
    }

    public function render()
    {
        return view('livewire.auth.staff-login');
    }
}
