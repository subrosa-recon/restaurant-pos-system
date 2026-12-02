<?php

use App\Http\Controllers\Auth\StaffLogoutController;
use App\Http\Controllers\Pos\ReceiptPrintController;
use App\Http\Controllers\Reports\ReportExportController;
use App\Http\Controllers\Setup\TableQrDownloadController;
use App\Http\Controllers\SystemHealthController;
use App\Livewire\Auth\StaffLogin;
use App\Livewire\Kitchen\KitchenDisplay;
use App\Livewire\Orders\LiveOrdersBoard;
use App\Livewire\Orders\TableFloorBoard;
use App\Livewire\Pos\PosTerminal;
use App\Livewire\Reports\AuditLogViewer;
use App\Livewire\Reports\SalesAnalyticsReport;
use App\Livewire\Setup\CategoryManager;
use App\Livewire\Setup\InventoryManager;
use App\Livewire\Setup\MenuItemManager;
use App\Livewire\Setup\ModifierManager;
use App\Livewire\Setup\PromoCodeManager;
use App\Livewire\Setup\RestaurantSettingsForm;
use App\Livewire\Setup\SetupDashboard;
use App\Livewire\Setup\StaffManager;
use App\Livewire\Setup\TableQrManager;
use Illuminate\Support\Facades\Route;

Route::get('/', static function () {
    $user = auth()->user();

    return redirect()->route($user?->role->defaultRoute() ?? 'staff.login');
})->name('home');

Route::get('/health', SystemHealthController::class)->name('health');

Route::get('/staff/login', StaffLogin::class)
    ->middleware('guest')
    ->name('staff.login');

Route::get('/login', static fn () => redirect()->route('staff.login'))->name('login');

Route::post('/staff/logout', StaffLogoutController::class)
    ->middleware('auth')
    ->name('staff.logout');

Route::middleware(['auth', 'staff.active'])->group(function (): void {
    Route::get('/orders', LiveOrdersBoard::class)
        ->middleware('role:super_admin,manager,cashier,waiter')
        ->name('orders.index');

    Route::get('/orders/tables', TableFloorBoard::class)
        ->middleware('role:super_admin,manager,cashier,waiter')
        ->name('orders.tables');

    Route::middleware('role:super_admin,manager,cashier')->prefix('pos')->name('pos.')->group(function (): void {
        Route::get('/', PosTerminal::class)->name('terminal');
        Route::get('/receipt/{order}', [ReceiptPrintController::class, 'receipt'])->name('receipt.print');
        Route::get('/shifts/{shift}/z-report', [ReceiptPrintController::class, 'zReport'])->name('shift.z-report');
    });

    Route::get('/kitchen/kds', KitchenDisplay::class)
        ->middleware('role:super_admin,manager,kitchen')
        ->name('kitchen.kds');

    Route::prefix('setup')->name('setup.')->middleware('role:super_admin,manager')->group(function (): void {
        Route::get('/', SetupDashboard::class)->name('index');
        Route::get('/categories', CategoryManager::class)->name('categories');
        Route::get('/menu-items', MenuItemManager::class)->name('menu-items');
        Route::get('/inventory', InventoryManager::class)->name('inventory');
        Route::get('/modifiers', ModifierManager::class)->name('modifiers');

        Route::get('/tables/print-sheet', [TableQrDownloadController::class, 'printSheet'])->name('tables.print-sheet');
        Route::get('/tables/{table}/qr-download', [TableQrDownloadController::class, 'downloadSvg'])->name('tables.qr-download');
        Route::get('/tables', TableQrManager::class)->name('tables');

        Route::get('/promos', PromoCodeManager::class)->name('promos');
        Route::get('/settings', RestaurantSettingsForm::class)->name('settings');
    });

    Route::middleware('role:super_admin,manager')->group(function (): void {
        Route::get('/reports', SalesAnalyticsReport::class)->name('reports.index');
        Route::get('/reports/export-csv', [ReportExportController::class, 'exportCsv'])->name('reports.export-csv');
        Route::get('/reports/audit-logs', AuditLogViewer::class)->name('reports.audit-logs');
    });

    Route::get('/staff/users', StaffManager::class)
        ->middleware('role:super_admin,manager')
        ->name('staff.users');
});
