<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Orders\TableFloorBoard;
use App\Livewire\Pos\PosTerminal;
use App\Livewire\Reports\AuditLogViewer;
use App\Livewire\Setup\MenuItemManager;
use App\Models\AuditLog;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class ResponsiveLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_public_login_supports_safe_area_zoom_and_touch_controls(): void
    {
        $page = $this->get('/staff/login');
        $this->assertResponsivePage($page);

        $page->assertSee('autocomplete="username"', false)
            ->assertSee('autocomplete="current-password"', false)
            ->assertSee('touch-large flex min-h-12 w-full')
            ->assertSee('text-base')
            ->assertSee('lg:text-sm')
            ->assertDontSee('user-scalable=no');
    }

    public function test_back_office_routes_share_mobile_drawer_and_existing_desktop_sidebar(): void
    {
        $this->actingAs($this->staff('superadmin'));

        foreach ([
            '/orders', '/orders/tables', '/setup', '/setup/categories', '/setup/menu-items',
            '/setup/modifiers', '/setup/tables', '/setup/promos', '/setup/inventory',
            '/setup/settings', '/reports', '/reports/audit-logs', '/staff/users',
        ] as $path) {
            $page = $this->get($path);
            $this->assertResponsivePage($page);

            $page->assertSee('mobileNavOpen')
                ->assertSee('aria-controls="staff-navigation"', false)
                ->assertSee('x-trap.inert.noscroll="mobileNavOpen"', false)
                ->assertSee('w-72 max-w-[85vw]')
                ->assertSee('lg:sticky lg:top-0 lg:flex lg:h-screen');
        }
    }

    public function test_pos_renders_touch_tabs_and_quick_pay_with_desktop_split_panes(): void
    {
        $page = $this->actingAs($this->staff('cashier1'))->get('/pos');
        $this->assertResponsivePage($page);

        $page->assertSee('mobilePane')
            ->assertSee('aria-label="POS workspace"', false)
            ->assertSee('Open Orders (')
            ->assertSee('Ticket (')
            ->assertSee('View Ticket / Pay')
            ->assertSee('sticky bottom-0')
            ->assertSee('lg:h-screen')
            ->assertSee('lg:h-full lg:flex-row lg:overflow-hidden')
            ->assertSee('pos-cart-panel');
    }

    public function test_pos_payment_keeps_one_form_and_uses_scrollable_touch_sheet(): void
    {
        $item = MenuItem::query()->where('sku', 'CENDOL')->firstOrFail();

        $pos = Livewire::actingAs($this->staff('cashier1'))->test(PosTerminal::class)
            ->call('addItem', $item->id)
            ->call('beginWalkInPayment')
            ->assertHasNoErrors()
            ->assertSee('touch-sheet')
            ->assertSeeHtml('aria-labelledby="payment-title"')
            ->assertSee('grid-cols-3 gap-2 sm:grid-cols-5');

        $this->assertSame(1, substr_count($pos->html(), 'wire:model.live="paymentAmount"'));
    }

    public function test_kds_preserves_original_desktop_columns_with_touch_station_controls(): void
    {
        $page = $this->actingAs($this->staff('kitchen1'))->get('/kitchen/kds');
        $this->assertResponsivePage($page);

        $page->assertSee('grid-cols-1 gap-3 sm:grid-cols-2')
            ->assertSee('xl:grid-cols-3 2xl:grid-cols-4')
            ->assertSee('aria-label="Kitchen stations"', false)
            ->assertSee('overflow-x-auto')
            ->assertSee('wire:poll.5s="refreshTickets"', false);
    }

    public function test_back_office_touch_sheets_and_local_table_scrolling_render(): void
    {
        $manager = $this->staff('manager');
        $this->actingAs($manager)->get('/reports')->assertSee('touch-table overflow-x-auto');
        $this->get('/setup/categories')->assertSee('aria-label="Category table"', false)
            ->assertSee('max-lg:no-scrollbar');

        Livewire::actingAs($manager)->test(MenuItemManager::class)
            ->call('openCreate')->assertSee('touch-sheet-body')
            ->assertSeeHtml('wire:submit="saveItem"');

        Livewire::actingAs($manager)->test(TableFloorBoard::class)
            ->call('openWaiterOrderModal', DiningTable::query()->where('is_active', true)->firstOrFail()->id)
            ->assertSee('max-h-[90dvh]')
            ->assertSeeHtml('aria-label="Waiter order sections"')
            ->assertSee('lg:grid-cols-[1fr_340px]');

        $log = AuditLog::record('test.responsive', null, ['value' => 1], ['value' => 2], $manager->id);
        Livewire::actingAs($manager)->test(AuditLogViewer::class)
            ->call('inspect', $log->id)
            ->assertSee('touch-sheet')
            ->assertSee('Old values')
            ->assertSee('New values');
    }

    public function test_theme_is_available_on_access_errors_but_not_on_print_sheets(): void
    {
        $this->actingAs($this->staff('waiter1'))
            ->get('/pos')
            ->assertForbidden()
            ->assertSee('<select data-appearance', false);

        $this->actingAs($this->staff('manager'))
            ->get(route('setup.tables.print-sheet'))
            ->assertOk()
            ->assertSee('color-scheme: light')
            ->assertDontSee('data-appearance');
    }

    private function assertResponsivePage(TestResponse $page): void
    {
        $page->assertOk()
            ->assertSee('width=device-width, initial-scale=1.0, maximum-scale=5.0, viewport-fit=cover')
            ->assertSee('touch-workspace')
            ->assertSee('<select data-appearance', false)
            ->assertSee('<option value="system">System</option>', false)
            ->assertSee('<option value="light">Light</option>', false)
            ->assertSee('<option value="dark">Dark</option>', false);
    }

    private function staff(string $username): User
    {
        return User::query()->where('username', $username)->firstOrFail();
    }
}
