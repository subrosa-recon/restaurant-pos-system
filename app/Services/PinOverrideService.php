<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\StaffRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class PinOverrideService
{
    public function verifyManagerPin(string $plainPin, string $context = 'general', ?User $operator = null): ?User
    {
        $actorId = $operator?->id ?? auth()->id();
        $key = 'manager-pin:'.($actorId === null ? 'ip:'.request()->ip() : 'staff:'.$actorId);
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return null;
        }

        if (preg_match('/\A[0-9]{6}\z/', $plainPin) === 1) {
            $candidates = User::query()
                ->where('is_active', true)
                ->whereIn('role', [StaffRole::SUPER_ADMIN->value, StaffRole::MANAGER->value])
                ->whereNotNull('pin_code')
                ->get();

            foreach ($candidates as $candidate) {
                if (Hash::check($plainPin, $candidate->pin_code)) {
                    AuditLog::record(
                        'staff.pin_override_verified',
                        $candidate,
                        null,
                        ['context' => $context, 'authorized_by_id' => $candidate->id],
                        $actorId ?? $candidate->id,
                    );

                    return $candidate;
                }
            }
        }

        RateLimiter::hit($key, 300);
        AuditLog::record(
            'staff.pin_override_failed',
            null,
            null,
            ['context' => $context],
            $actorId,
        );

        return null;
    }
}
