<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Livewire\Auth\StaffLogin;
use App\Livewire\Setup\StaffManager;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\PinOverrideService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

class StaffAuthAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_staff_login_routes_exist_without_customer_registration_routes(): void
    {
        $this->get('/login')->assertRedirect(route('staff.login'));
        $response = $this->get('/staff/login')->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertSee('Staff access')->assertDontSee('Local development accounts');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertFalse(Route::has('register'));
    }

    public function test_guests_are_redirected_to_staff_login_for_protected_workspaces(): void
    {
        foreach (['/orders', '/orders/tables', '/pos', '/kitchen/kds', '/setup', '/reports', '/staff/users'] as $path) {
            $this->get($path)->assertRedirect(route('staff.login'));
        }
    }

    public function test_staff_sessions_use_the_mssql_sessions_table(): void
    {
        $this->assertSame('database', config('session.driver'));
        $this->assertSame('sessions', config('session.table'));
    }

    public function test_each_seeded_staff_role_lands_in_its_canonical_workspace(): void
    {
        $landings = [
            'superadmin' => '/orders',
            'manager' => '/orders',
            'cashier1' => '/pos',
            'waiter1' => '/orders/tables',
            'kitchen1' => '/kitchen/kds',
        ];

        foreach ($landings as $username => $path) {
            Auth::logout();

            Livewire::test(StaffLogin::class)
                ->set('username', $username)
                ->set('password', 'Password123!')
                ->call('authenticate')
                ->assertSet('password', '')
                ->assertRedirect(route(
                    match ($username) {
                        'superadmin', 'manager' => 'orders.index',
                        'cashier1' => 'pos.terminal',
                        'waiter1' => 'orders.tables',
                        default => 'kitchen.kds',
                    },
                ));

            $this->assertAuthenticated();
            $this->get($path)->assertOk();
        }

        $this->assertSame(5, AuditLog::query()->where('action', 'staff.login')->count());
    }

    public function test_rbac_denies_roles_outside_their_workspace_matrix(): void
    {
        $denials = [
            'kitchen1' => ['/pos', '/setup', '/reports', '/staff/users'],
            'waiter1' => ['/pos', '/setup', '/staff/users'],
            'cashier1' => ['/setup', '/reports', '/staff/users'],
        ];

        foreach ($denials as $username => $paths) {
            foreach ($paths as $path) {
                $this->actingAs(User::query()->where('username', $username)->firstOrFail())
                    ->get($path)
                    ->assertForbidden()
                    ->assertSee('Return to My Workspace');
            }
        }
    }

    public function test_authorized_roles_can_open_their_workspaces(): void
    {
        $allowed = [
            'superadmin' => ['/orders', '/orders/tables', '/pos', '/kitchen/kds', '/setup', '/reports', '/staff/users'],
            'manager' => ['/orders', '/orders/tables', '/pos', '/kitchen/kds', '/setup', '/reports', '/staff/users'],
            'cashier1' => ['/orders', '/orders/tables', '/pos'],
            'waiter1' => ['/orders', '/orders/tables'],
            'kitchen1' => ['/kitchen/kds'],
        ];

        foreach ($allowed as $username => $paths) {
            foreach ($paths as $path) {
                $this->actingAs(User::query()->where('username', $username)->firstOrFail())
                    ->get($path)
                    ->assertOk();
            }
        }
    }

    public function test_gate_permissions_and_sidebar_navigation_follow_the_role_matrix(): void
    {
        $cashier = User::query()->where('username', 'cashier1')->firstOrFail();
        $this->actingAs($cashier);

        $this->assertTrue(Gate::allows('pos.access'));
        $this->assertFalse(Gate::allows('setup.manage'));

        $this->get('/orders')
            ->assertOk()
            ->assertSee('POS Terminal')
            ->assertDontSee('Sales Reports')
            ->assertDontSee('Staff & Roles');
    }

    public function test_inactive_staff_cannot_sign_in_or_continue_an_existing_session(): void
    {
        $staff = User::query()->where('username', 'cashier1')->firstOrFail();

        $staff->forceFill(['is_active' => false])->save();

        Livewire::test(StaffLogin::class)
            ->set('username', 'cashier1')
            ->set('password', 'Password123!')
            ->call('authenticate')
            ->assertHasErrors('username')
            ->assertSee('This staff account has been deactivated');

        $staff->forceFill(['is_active' => true])->save();
        $this->actingAs($staff);

        $staff->forceFill(['is_active' => false])->save();

        $this->get('/orders')
            ->assertRedirect(route('staff.login'))
            ->assertSessionHas('error', 'Your staff account is inactive. Please contact a manager.');

        $this->assertGuest();
    }

    public function test_sixth_failed_login_attempt_is_rate_limited(): void
    {
        RateLimiter::clear('cashier1|127.0.0.1');

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            Livewire::test(StaffLogin::class)
                ->set('username', 'cashier1')
                ->set('password', 'Incorrect123!')
                ->call('authenticate')
                ->assertHasErrors('username')
                ->assertSee('Invalid staff username or password.');
        }

        Livewire::test(StaffLogin::class)
            ->set('username', 'cashier1')
            ->set('password', 'Incorrect123!')
            ->call('authenticate')
            ->assertHasErrors('username')
            ->assertSee('Too many sign-in attempts');

        $this->assertSame(5, AuditLog::query()->where('action', 'staff.login_failed')->count());
    }

    public function test_pin_override_accepts_only_active_management_pins_and_audits_both_outcomes(): void
    {
        $service = app(PinOverrideService::class);
        $verifiedStaff = $service->verifyManagerPin('123456', 'void-order');

        $this->assertInstanceOf(User::class, $verifiedStaff);
        $this->assertTrue($verifiedStaff->isManagement());
        $this->assertNull($service->verifyManagerPin('111111', 'refund-order'));
        $this->assertNull($service->verifyManagerPin('12345', 'invalid-format'));
        $this->assertSame(1, AuditLog::query()->where('action', 'staff.pin_override_verified')->count());
        $this->assertSame(2, AuditLog::query()->where('action', 'staff.pin_override_failed')->count());
    }

    public function test_logout_records_audit_and_invalidates_the_staff_session(): void
    {
        $staff = User::query()->where('username', 'waiter1')->firstOrFail();
        $this->actingAs($staff);

        $this->post(route('staff.logout'))
            ->assertRedirect(route('staff.login'))
            ->assertSessionHas('status', 'You have been signed out.');

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $staff->id,
            'action' => 'staff.logout',
        ]);
    }

    public function test_manager_can_create_waiter_and_toggle_access_without_secret_audit_data(): void
    {
        $manager = User::query()->where('username', 'manager')->firstOrFail();

        $this->actingAs($manager);

        Livewire::test(StaffManager::class)
            ->call('createStaff')
            ->set('name', 'New Floor Server')
            ->set('username', 'newserver')
            ->set('email', 'newserver@example.test')
            ->set('role', StaffRole::WAITER->value)
            ->set('password', 'SecurePassword123!')
            ->set('password_confirmation', 'SecurePassword123!')
            ->set('pin_code', '')
            ->set('is_active', true)
            ->call('saveStaff')
            ->assertHasNoErrors()
            ->assertSet('formOpen', false);

        $created = User::query()->where('username', 'newserver')->firstOrFail();
        $this->assertSame(StaffRole::WAITER, $created->role);
        $this->assertTrue(password_verify('SecurePassword123!', $created->password));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'staff.created',
            'auditable_id' => $created->id,
            'new_values' => '{"name":"New Floor Server","username":"newserver","email":"newserver@example.test","role":"waiter","is_active":true,"password":"[REDACTED]"}',
        ]);

        Livewire::test(StaffManager::class)
            ->call('toggleActive', $created->id)
            ->assertHasNoErrors();

        $this->assertFalse($created->fresh()->is_active);
        $this->assertSame(1, AuditLog::query()->where('action', 'staff.status_toggled')->count());
    }

    public function test_manager_cannot_promote_or_edit_super_admin_or_deactivate_self(): void
    {
        $manager = User::query()->where('username', 'manager')->firstOrFail();
        $owner = User::query()->where('username', 'superadmin')->firstOrFail();
        $this->actingAs($manager);

        Livewire::test(StaffManager::class)
            ->call('createStaff')
            ->set('name', 'Attempted Owner')
            ->set('username', 'attempted-owner')
            ->set('email', '')
            ->set('role', StaffRole::SUPER_ADMIN->value)
            ->set('password', 'SecurePassword123!')
            ->set('password_confirmation', 'SecurePassword123!')
            ->call('saveStaff')
            ->assertHasErrors('role');

        $this->assertDatabaseMissing('users', ['username' => 'attempted-owner']);

        Livewire::test(StaffManager::class)
            ->call('editStaff', $owner->id)
            ->assertForbidden();

        Livewire::test(StaffManager::class)
            ->call('toggleActive', $manager->id)
            ->assertHasErrors('staff');

        $this->assertTrue($manager->fresh()->is_active);
        $this->assertSame(1, User::query()->where('role', StaffRole::SUPER_ADMIN->value)->count());
    }

    public function test_staff_manager_component_requires_management(): void
    {
        Livewire::actingAs(User::query()->where('username', 'waiter1')->firstOrFail())
            ->test(StaffManager::class)
            ->assertForbidden();
    }
}
