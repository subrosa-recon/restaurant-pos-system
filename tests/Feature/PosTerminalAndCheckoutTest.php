<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Livewire\Pos\PosTerminal;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\RestaurantSetting;
use App\Models\User;
use App\Services\OrderPricingService;
use App\Services\OrderSubmissionService;
use App\Services\PosCheckoutService;
use App\Services\PosShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PosTerminalAndCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function cashier(): User
    {
        return User::query()->where('username', 'cashier1')->firstOrFail();
    }

    private function item(): MenuItem
    {
        return MenuItem::query()->where('sku', 'NASI-AYAM')->firstOrFail();
    }

    private function order(array $overrides = []): Order
    {
        return app(OrderSubmissionService::class)->createOrder(
            orderType: $overrides['type'] ?? OrderType::TAKEAWAY,
            cartLines: $overrides['lines'] ?? [['menu_item_id' => $this->item()->id, 'quantity' => 1, 'modifier_ids' => []]],
            diningTable: $overrides['table'] ?? null,
            customerName: $overrides['customer_name'] ?? null,
            createdBy: $overrides['creator'] ?? null,
            posShiftId: $overrides['shift_id'] ?? null,
            initialStatus: $overrides['status'] ?? OrderStatus::CONFIRMED,
        );
    }

    public function test_shift_open_close_reconciliation_and_single_active_shift(): void
    {
        $cashier = $this->cashier();
        $service = app(PosShiftService::class);
        $shift = $service->openShift($cashier, 100.257);
        $this->assertSame('100.26', $shift->opening_cash);
        $this->assertSame($shift->id, $service->getActiveShift()?->id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'pos_shift.opened', 'auditable_id' => $shift->id]);

        try {
            $service->openShift($cashier, 0);
            $this->fail('A second active shift was opened.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('opening_cash', $exception->errors());
        }

        $closed = $service->closeShift($shift, $cashier, 99.00, 'Short by one dollar');
        $this->assertSame('100.26', $closed->expected_cash);
        $this->assertSame('99.00', $closed->actual_cash);
        $this->assertSame('-1.26', $closed->cash_variance);
        $this->assertSame('closed', $closed->status);
        $this->assertNull($service->getActiveShift());
        $this->assertDatabaseHas('audit_logs', ['action' => 'pos_shift.closed', 'auditable_id' => $shift->id]);
    }

    public function test_pos_route_is_role_protected_and_terminal_renders_for_cashier(): void
    {
        $this->get('/pos')->assertRedirect(route('staff.login'));
        $this->actingAs(User::query()->where('username', 'waiter1')->firstOrFail())
            ->get('/pos')->assertForbidden();

        $this->actingAs($this->cashier())
            ->get('/pos')->assertOk()->assertSee('New Walk-In Ticket');

        Livewire::actingAs($this->cashier())
            ->test(PosTerminal::class)
            ->assertSee('Menu catalog')
            ->assertSee('Open Cash Drawer Shift');
    }

    public function test_cash_settlement_requires_open_shift_and_paid_total_matches_captured_payments(): void
    {
        $cashier = $this->cashier();
        $order = $this->order();
        $service = app(PosCheckoutService::class);

        try {
            $service->settleOrder($order, [[
                'method' => PaymentMethod::CASH,
                'amount' => (float) $order->grand_total,
                'tendered' => (float) $order->grand_total,
            ]], $cashier);
            $this->fail('Cash was accepted with no active shift.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('shift', $exception->errors());
        }

        app(PosShiftService::class)->openShift($cashier, 50);
        $cashTotal = app(OrderPricingService::class)->calculate([[
            'unit_price' => (float) $this->item()->price,
            'modifiers_total' => 0,
            'quantity' => 1,
        ]], OrderType::TAKEAWAY, null, true)['grand_total'];
        $order = $service->settleOrder($order, [[
            'method' => PaymentMethod::CASH,
            'amount' => $cashTotal,
            'tendered' => $cashTotal + 5,
        ]], $cashier);

        $this->assertSame(PaymentStatus::PAID, $order->payment_status);
        $this->assertSame((float) $order->grand_total, (float) $order->payments()->where('status', 'captured')->sum('amount_due'));
        $this->assertSame('5.00', $order->payments()->firstOrFail()->change_given);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.settled_pos', 'auditable_id' => $order->id]);
    }

    public function test_split_tender_and_cash_rounding_persist_payment_breakdown(): void
    {
        $cashier = $this->cashier();
        app(PosShiftService::class)->openShift($cashier, 0);
        $order = $this->order();
        $total = app(OrderPricingService::class)->calculate([[
            'unit_price' => (float) $this->item()->price,
            'modifiers_total' => 0,
            'quantity' => 1,
        ]], OrderType::TAKEAWAY, null, true)['grand_total'];
        $first = round($total / 2, 2);
        $order = app(PosCheckoutService::class)->settleOrder($order, [
            ['method' => 'cash', 'amount' => $first, 'tendered' => $first],
            ['method' => 'card', 'amount' => round($total - $first, 2), 'tendered' => round($total - $first, 2), 'external_txn_ref' => 'TERM-123'],
        ], $cashier);

        $this->assertSame(PaymentStatus::PAID, $order->payment_status);
        $this->assertCount(2, $order->payments);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'external_txn_ref' => 'TERM-123', 'payment_method' => 'card']);

        $this->assertSame(-0.02, app(OrderPricingService::class)->calculateFiveSenRounding(10.02));
        $this->assertSame(0.02, app(OrderPricingService::class)->calculateFiveSenRounding(10.03));
    }

    public function test_open_order_cash_checkout_rounds_both_ways_and_returns_a_printable_receipt(): void
    {
        $cashier = $this->cashier();
        app(PosShiftService::class)->openShift($cashier, 0);
        RestaurantSetting::setValue('sst_enabled', false, 'tax', 'boolean');
        RestaurantSetting::setValue('cash_rounding_enabled', true, 'pos', 'boolean');
        $terminal = Livewire::actingAs($cashier)->test(PosTerminal::class);

        foreach (['10.02' => '10.00', '10.03' => '10.05'] as $price => $cashTotal) {
            $this->item()->update(['price' => $price]);
            $order = $this->order();
            $receipt = route('pos.receipt.print', $order, absolute: false);

            $terminal->call('loadOrder', $order->id)
                ->call('beginExistingPayment')
                ->assertSet('paymentAmount', $cashTotal)
                ->assertSet('cashTendered', $cashTotal)
                ->call('completePayment')
                ->assertHasNoErrors()
                ->assertReturned($receipt)
                ->assertSee('Payment complete')
                ->assertSee('Print 80mm receipt')
                ->assertSet('tenders', []);

            $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);
            $this->assertSame($cashTotal, $order->payments()->sole()->amount_due);
            $this->get($receipt)->assertOk()->assertSee($order->order_number);
        }
    }

    public function test_open_order_split_checkout_applies_the_final_tender_before_printing(): void
    {
        $cashier = $this->cashier();
        app(PosShiftService::class)->openShift($cashier, 0);
        RestaurantSetting::setValue('sst_enabled', false, 'tax', 'boolean');
        RestaurantSetting::setValue('cash_rounding_enabled', true, 'pos', 'boolean');
        $this->item()->update(['price' => '10.03']);
        $order = $this->order();

        Livewire::actingAs($cashier)->test(PosTerminal::class)
            ->call('loadOrder', $order->id)
            ->call('beginExistingPayment')
            ->set('paymentAmount', '5.00')
            ->set('cashTendered', '5.00')
            ->call('addTender')
            ->assertSet('paymentAmount', '5.05')
            ->set('paymentMethod', 'card')
            ->assertSet('paymentAmount', '5.05')
            ->set('externalTxnRef', 'SPLIT-CHECKOUT')
            ->call('completePayment')
            ->assertHasNoErrors()
            ->assertReturned(route('pos.receipt.print', $order, absolute: false));

        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);
        $this->assertCount(2, $order->payments);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'payment_method' => 'card', 'amount_due' => '5.05', 'external_txn_ref' => 'SPLIT-CHECKOUT']);
    }

    public function test_open_order_checkout_collects_only_the_balance_after_an_earlier_payment(): void
    {
        $cashier = $this->cashier();
        app(PosShiftService::class)->openShift($cashier, 0);
        RestaurantSetting::setValue('sst_enabled', false, 'tax', 'boolean');
        RestaurantSetting::setValue('cash_rounding_enabled', true, 'pos', 'boolean');
        $this->item()->update(['price' => '10.03']);
        $order = app(PosCheckoutService::class)->settleOrder($this->order(), [
            ['method' => 'cash', 'amount' => 10.03, 'tendered' => 10.03],
        ], $cashier);
        $this->assertSame(PaymentStatus::PARTIALLY_PAID, $order->payment_status);

        Livewire::actingAs($cashier)->test(PosTerminal::class)
            ->call('loadOrder', $order->id)
            ->call('beginExistingPayment')
            ->assertSet('paymentAmount', '0.02')
            ->call('completePayment')
            ->assertHasNoErrors()
            ->assertReturned(route('pos.receipt.print', $order, absolute: false))
            ->call('completePayment')
            ->assertReturned(null);

        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);
        $this->assertSame(2, $order->payments()->count());
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'amount_due' => '0.02']);
    }

    public function test_rejected_cash_checkout_shows_the_reason_and_can_be_retried_as_card(): void
    {
        RestaurantSetting::setValue('sst_enabled', false, 'tax', 'boolean');
        RestaurantSetting::setValue('cash_rounding_enabled', true, 'pos', 'boolean');
        $this->item()->update(['price' => '10.03']);
        $order = $this->order();
        $terminal = Livewire::actingAs($this->cashier())->test(PosTerminal::class)
            ->call('loadOrder', $order->id)
            ->call('beginExistingPayment')
            ->set('paymentAmount', '5.00')
            ->call('completePayment')
            ->assertHasErrors('paymentAmount')
            ->assertSee('Apply the remaining balance or use Add split tender first.')
            ->call('setTenderAmount', 10.05)
            ->call('completePayment')
            ->assertHasErrors('shift')
            ->assertSee('Please open a Cash Drawer Shift before accepting cash payments.')
            ->assertSet('tenders', [])
            ->assertSet('showPaymentModal', true);

        $this->assertSame(PaymentStatus::UNPAID, $order->fresh()->payment_status);
        $this->assertFalse($order->payments()->exists());

        $terminal->set('paymentMethod', 'card')
            ->assertSet('paymentAmount', '10.03')
            ->call('completePayment')
            ->assertHasNoErrors()
            ->assertReturned(route('pos.receipt.print', $order, absolute: false));

        $this->assertSame(PaymentStatus::PAID, $order->fresh()->payment_status);
        $this->assertSame('10.03', $order->payments()->sole()->amount_due);
    }

    public function test_walk_in_order_creates_snapshots_and_occupies_table(): void
    {
        $cashier = $this->cashier();
        $table = DiningTable::query()->where('is_active', true)->firstOrFail();
        $order = app(PosCheckoutService::class)->createWalkInOrder(
            cartLines: [['menu_item_id' => $this->item()->id, 'quantity' => 2, 'modifier_ids' => []]],
            cashier: $cashier,
            orderType: OrderType::DINE_IN,
            diningTable: $table,
        );

        $this->assertSame(OrderStatus::CONFIRMED, $order->status);
        $this->assertSame(PaymentStatus::UNPAID, $order->payment_status);
        $this->assertEquals($cashier->id, $order->created_by);
        $this->assertSame('occupied', $table->fresh()->status);
        $this->assertSame(1, $order->items->count());
        $this->assertSame(2, $order->items->first()->quantity);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.created_pos', 'auditable_id' => $order->id]);
    }

    public function test_settlement_releases_table_and_rejects_overpayment(): void
    {
        $cashier = $this->cashier();
        app(PosShiftService::class)->openShift($cashier, 0);
        $table = DiningTable::query()->where('is_active', true)->firstOrFail();
        $table->forceFill(['status' => 'occupied'])->save();
        $order = $this->order(['type' => OrderType::DINE_IN, 'table' => $table]);
        $service = app(PosCheckoutService::class);
        $amount = (float) $order->grand_total;

        try {
            $service->settleOrder($order, [['method' => 'card', 'amount' => $amount + 1, 'tendered' => $amount + 1]], $cashier);
            $this->fail('Overpayment allocation was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('tenders', $exception->errors());
        }

        $order = $service->settleOrder($order, [['method' => 'qr_duitnow', 'amount' => $amount]], $cashier);
        $this->assertSame(PaymentStatus::PAID, $order->payment_status);
        $this->assertSame('available', $table->fresh()->status);
    }

    public function test_manager_pin_gates_cashier_void_and_refund_and_audits_reason(): void
    {
        $cashier = $this->cashier();
        $service = app(PosCheckoutService::class);
        $unpaid = $this->order(['creator' => $cashier]);
        $service->voidOrRefundOrder($unpaid, $cashier, 'Duplicate ticket', '123456');
        $this->assertSame(PaymentStatus::VOIDED, $unpaid->fresh()->payment_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.voided_or_refunded', 'auditable_id' => $unpaid->id]);

        app(PosShiftService::class)->openShift($cashier, 0);
        $paid = $this->order(['creator' => $cashier]);
        $service->settleOrder($paid, [['method' => 'card', 'amount' => (float) $paid->grand_total, 'tendered' => (float) $paid->grand_total]], $cashier);
        $service->voidOrRefundOrder($paid, $cashier, 'Customer cancellation', '123456');
        $this->assertSame(PaymentStatus::REFUNDED, $paid->fresh()->payment_status);
        $this->assertSame('refunded', $paid->payments()->firstOrFail()->status);
    }

    public function test_receipt_and_shift_z_report_routes_render_print_content(): void
    {
        $cashier = $this->cashier();
        $shift = app(PosShiftService::class)->openShift($cashier, 25);
        $order = $this->order(['shift_id' => $shift->id, 'creator' => $cashier]);
        app(PosCheckoutService::class)->settleOrder($order, [[
            'method' => 'card',
            'amount' => (float) $order->grand_total,
            'tendered' => (float) $order->grand_total,
        ]], $cashier);

        $this->actingAs($cashier)
            ->get(route('pos.receipt.print', $order))
            ->assertOk()
            ->assertSee('TAX INVOICE / RECEIPT')
            ->assertSee($order->order_number)
            ->assertSee('Subtotal')
            ->assertDontSee('data-appearance');

        $this->actingAs($cashier)
            ->get(route('pos.shift.z-report', $shift))
            ->assertOk()
            ->assertSee('SHIFT Z-REPORT')
            ->assertSee('Expected cash')
            ->assertSee('Card')
            ->assertDontSee('data-appearance');
    }
}
