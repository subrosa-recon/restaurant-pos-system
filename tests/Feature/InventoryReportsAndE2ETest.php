<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Livewire\Reports\AuditLogViewer;
use App\Livewire\Setup\InventoryManager;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\InventoryTransaction;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\OrderSubmissionService;
use App\Services\OrderWorkflowService;
use App\Services\PosCheckoutService;
use App\Services\SalesReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class InventoryReportsAndE2ETest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function staff(string $username): User
    {
        return User::query()->where('username', $username)->firstOrFail();
    }

    private function order(OrderStatus $status = OrderStatus::PENDING_CONFIRMATION, ?User $actor = null): Order
    {
        return app(OrderSubmissionService::class)->createOrder(
            orderType: OrderType::TAKEAWAY,
            cartLines: [[
                'menu_item_id' => MenuItem::query()->where('sku', 'NASI-AYAM')->value('id'),
                'quantity' => 2,
                'modifier_ids' => [],
            ]],
            createdBy: $actor,
            initialStatus: $status,
        );
    }

    public function test_confirmed_order_deducts_bom_once_and_cancel_restocks_once(): void
    {
        $manager = $this->staff('manager');
        $chicken = Ingredient::query()->where('sku', 'ING-CHICKEN')->firstOrFail();
        $before = (float) $chicken->current_stock;
        $order = $this->order(actor: $manager);
        $workflow = app(OrderWorkflowService::class);

        $workflow->transitionOrderStatus($order, OrderStatus::CONFIRMED, $manager);
        app(InventoryService::class)->deductForOrder($order->fresh(), $manager->id);

        $deduction = InventoryTransaction::query()->where('order_id', $order->id)->where('type', 'sale_deduction')->firstOrFail();
        $this->assertEquals(-0.5, (float) $deduction->quantity_change);
        $this->assertEquals($before - 0.5, (float) $chicken->fresh()->current_stock);
        $this->assertSame(3, InventoryTransaction::query()->where('order_id', $order->id)->where('type', 'sale_deduction')->count());

        $workflow->transitionOrderStatus($order->fresh(), OrderStatus::CANCELLED, $manager, 'Guest cancelled');
        app(InventoryService::class)->restockForOrder($order->fresh(), $manager->id);
        $this->assertEquals($before, (float) $chicken->fresh()->current_stock);
        $this->assertSame(3, InventoryTransaction::query()->where('order_id', $order->id)->where('type', 'void_restock')->count());
    }

    public function test_confirmed_pos_order_deducts_stock_and_refund_restock_is_idempotent(): void
    {
        $cashier = $this->staff('cashier1');
        $chicken = Ingredient::query()->where('sku', 'ING-CHICKEN')->firstOrFail();
        $before = (float) $chicken->current_stock;
        $order = app(PosCheckoutService::class)->createWalkInOrder([[
            'menu_item_id' => MenuItem::query()->where('sku', 'NASI-AYAM')->value('id'),
            'quantity' => 1,
            'modifier_ids' => [],
        ]], $cashier);
        $this->assertEquals($before - 0.25, (float) $chicken->fresh()->current_stock);
        app(PosCheckoutService::class)->voidOrRefundOrder($order, $cashier, 'Duplicate order', '123456');
        app(InventoryService::class)->restockForOrder($order->fresh(), $cashier->id);
        $this->assertEquals($before, (float) $chicken->fresh()->current_stock);
    }

    public function test_stock_movements_normalize_sign_audit_and_reject_negative_balance(): void
    {
        $manager = $this->staff('manager');
        $ingredient = Ingredient::query()->where('sku', 'ING-TEA')->firstOrFail();
        $service = app(InventoryService::class);
        $before = (float) $ingredient->current_stock;
        $purchase = $service->recordStockMovement($ingredient, 'purchase_in', -2.5, $manager->id, 'Supplier delivery');
        $this->assertEquals(2.5, (float) $purchase->quantity_change);
        $waste = $service->recordStockMovement($ingredient, 'wastage', 0.5, $manager->id, 'Spill');
        $this->assertEquals(-0.5, (float) $waste->quantity_change);
        $adjustment = $service->recordStockMovement($ingredient, 'manual_adjustment', 1.25, $manager->id);
        $this->assertEquals(1.25, (float) $adjustment->quantity_change);
        $this->assertEquals($before + 3.25, (float) $ingredient->fresh()->current_stock);
        $this->assertDatabaseHas('audit_logs', ['action' => 'inventory.stock_movement', 'auditable_id' => $ingredient->id]);

        try {
            $service->recordStockMovement($ingredient, 'wastage', 999, $manager->id);
            $this->fail('Movement should not permit a negative balance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }
    }

    public function test_low_stock_count_includes_active_at_or_below_reorder_threshold(): void
    {
        $ingredient = Ingredient::query()->where('sku', 'ING-CHICKEN')->firstOrFail();
        $ingredient->forceFill(['current_stock' => $ingredient->reorder_level])->save();
        $this->assertTrue($ingredient->fresh()->isLowStock());
        $this->assertGreaterThanOrEqual(1, app(InventoryService::class)->getLowStockCount());
    }

    public function test_sales_tax_payment_type_daily_and_product_mix_summary_are_accurate(): void
    {
        $manager = $this->staff('manager');
        $order = $this->order(OrderStatus::CONFIRMED, $manager);
        app(PosCheckoutService::class)->settleOrder($order, [[
            'method' => 'card',
            'amount' => (float) $order->grand_total,
            'tendered' => (float) $order->grand_total,
        ]], $manager);

        $summary = app(SalesReportService::class)->generateSummary(today(), today());
        $this->assertGreaterThanOrEqual(1, $summary['paid_orders_count']);
        $this->assertGreaterThan(0, $summary['net_revenue']);
        $this->assertEquals($summary['net_revenue'] / $summary['paid_orders_count'], $summary['average_order_value']);
        $this->assertSame('Credit / Debit Card', collect($summary['payment_methods'])->firstWhere('method', 'card')['label']);
        $this->assertSame(2, collect($summary['top_items'])->firstWhere('item_name', 'Nasi Lemak Ayam Berempah')['qty_sold']);
        $this->assertNotEmpty($summary['daily_sales']);
    }

    public function test_inventory_and_report_pages_and_exports_are_role_protected(): void
    {
        foreach (['cashier1', 'waiter1', 'kitchen1'] as $username) {
            $this->actingAs($this->staff($username))->get('/setup/inventory')->assertForbidden();
            $this->actingAs($this->staff($username))->get('/reports')->assertForbidden();
            $this->actingAs($this->staff($username))->get('/reports/export-csv?start_date=2026-01-01&end_date=2026-01-01')->assertForbidden();
            $this->actingAs($this->staff($username))->get('/reports/audit-logs')->assertForbidden();
        }
        $manager = $this->staff('manager');
        $this->actingAs($manager)->get('/setup/inventory')->assertOk()->assertSee('Inventory & Stock');
        $this->actingAs($manager)->get('/reports')->assertOk()->assertSee('Sales & Tax Analytics');
        $this->actingAs($manager)->get('/reports/audit-logs')->assertOk()->assertSee('System Audit Logs');
        $this->actingAs($manager)->get('/reports/export-csv?start_date='.today()->toDateString().'&end_date='.today()->toDateString())
            ->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_inventory_livewire_records_movement_and_audit_viewer_inspects_diffs(): void
    {
        $manager = $this->staff('manager');
        $ingredient = Ingredient::query()->where('sku', 'ING-MILK')->firstOrFail();
        Livewire::actingAs($manager)->test(InventoryManager::class)
            ->call('openMovement', $ingredient->id)
            ->set('movementType', 'purchase_in')
            ->set('movementQuantity', '1.2500')
            ->set('movementNotes', 'Test delivery')
            ->call('recordMovement')
            ->assertHasNoErrors()
            ->assertSee('Stock movement recorded');

        $log = AuditLog::query()->where('action', 'inventory.stock_movement')->latest('created_at')->firstOrFail();
        Livewire::actingAs($manager)->test(AuditLogViewer::class)
            ->assertSee('inventory.stock_movement')
            ->call('inspect', $log->id)
            ->assertSee('New values')
            ->assertSee('purchase_in');
    }

    public function test_end_to_end_order_to_inventory_payment_and_report_flow(): void
    {
        $manager = $this->staff('manager');
        $chicken = Ingredient::query()->where('sku', 'ING-CHICKEN')->firstOrFail();
        $before = (float) $chicken->current_stock;
        $order = $this->order(actor: $manager);
        app(OrderWorkflowService::class)->transitionOrderStatus($order, OrderStatus::CONFIRMED, $manager);
        $this->assertEquals($before - 0.5, (float) $chicken->fresh()->current_stock);

        app(PosCheckoutService::class)->settleOrder($order->fresh(), [[
            'method' => 'qr_duitnow',
            'amount' => (float) $order->grand_total,
        ]], $manager);
        $report = app(SalesReportService::class)->generateSummary(today(), today());
        $this->assertGreaterThanOrEqual(1, $report['paid_orders_count']);
        $this->assertGreaterThan(0, collect($report['payment_methods'])->firstWhere('method', 'qr_duitnow')['total_amount']);
        $this->assertDatabaseHas('inventory_transactions', [
            'order_id' => $order->id,
            'type' => 'sale_deduction',
        ]);
    }
}
