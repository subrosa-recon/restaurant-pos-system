<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Livewire\Kitchen\KitchenDisplay;
use App\Livewire\Orders\LiveOrdersBoard;
use App\Livewire\Orders\TableFloorBoard;
use App\Models\AuditLog;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\OrderSubmissionService;
use App\Services\OrderWorkflowService;
use App\Services\PosCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class OrdersAndKdsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function user(string $username): User
    {
        return User::query()->where('username', $username)->firstOrFail();
    }

    private function order(
        OrderStatus $status = OrderStatus::PENDING_CONFIRMATION,
        ?DiningTable $table = null,
        ?User $creator = null,
        array $lines = [],
    ): Order {
        $lines = $lines ?: [[
            'menu_item_id' => MenuItem::query()->where('sku', 'NASI-AYAM')->value('id'),
            'quantity' => 1,
            'modifier_ids' => [],
        ]];

        return app(OrderSubmissionService::class)->createOrder(
            orderType: $table ? OrderType::DINE_IN : OrderType::ONLINE_PICKUP,
            cartLines: $lines,
            diningTable: $table,
            createdBy: $creator,
            initialStatus: $status,
        );
    }

    public function test_live_orders_floor_and_kds_routes_enforce_role_isolation(): void
    {
        $this->get('/orders')->assertRedirect(route('staff.login'));

        $this->actingAs($this->user('kitchen1'))->get('/orders')->assertForbidden();
        $this->actingAs($this->user('kitchen1'))->get('/orders/tables')->assertForbidden();
        $this->actingAs($this->user('waiter1'))->get('/kitchen/kds')->assertForbidden();

        $this->actingAs($this->user('waiter1'))->get('/orders')->assertOk()
            ->assertSee('Live Orders Control')
            ->assertSee('wire:poll.8s.keep-alive', false)
            ->assertSee('Refresh now');
        $this->actingAs($this->user('cashier1'))->get('/orders/tables')->assertOk()->assertSee('Table Floor & Service');
        $this->actingAs($this->user('kitchen1'))->get('/kitchen/kds')->assertOk()->assertSee('Kitchen Display System');

        Livewire::actingAs($this->user('waiter1'))->test(KitchenDisplay::class)->assertForbidden();
        Livewire::actingAs($this->user('kitchen1'))->test(LiveOrdersBoard::class)->assertForbidden();
    }

    public function test_transition_matrix_sets_lifecycle_timestamps_and_audits_every_status(): void
    {
        $actor = $this->user('waiter1');
        $order = $this->order(creator: $actor);
        $workflow = app(OrderWorkflowService::class);

        $order = $workflow->transitionOrderStatus($order, OrderStatus::CONFIRMED, $actor);
        $this->assertNotNull($order->confirmed_at);
        $order = $workflow->transitionOrderStatus($order, OrderStatus::PREPARING, $actor);
        $this->assertSame('preparing', $order->items->first()->kitchen_status);
        $order = $workflow->transitionOrderStatus($order, OrderStatus::READY, $actor);
        $this->assertNotNull($order->prepared_at);
        $order = $workflow->transitionOrderStatus($order, OrderStatus::SERVED, $actor);
        $this->assertNotNull($order->served_at);

        try {
            $workflow->transitionOrderStatus($order, OrderStatus::COMPLETED, $actor);
            $this->fail('An unpaid order was completed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->assertSame(4, AuditLog::query()->where('auditable_type', Order::class)->where('auditable_id', $order->id)->where('action', 'order.status_changed')->count());
    }

    public function test_kitchen_item_progression_auto_advances_order_and_records_audit(): void
    {
        $kitchen = $this->user('kitchen1');
        $order = $this->order(
            status: OrderStatus::CONFIRMED,
            creator: $kitchen,
            lines: [
                ['menu_item_id' => MenuItem::query()->where('sku', 'NASI-AYAM')->value('id'), 'quantity' => 1, 'modifier_ids' => []],
                ['menu_item_id' => MenuItem::query()->where('sku', 'TEH-TARIK')->value('id'), 'quantity' => 1, 'modifier_ids' => []],
            ],
        );
        $workflow = app(OrderWorkflowService::class);
        $items = $order->items()->orderBy('id')->get();

        $workflow->toggleItemKitchenStatus($items[0], $kitchen);
        $this->assertSame(OrderStatus::PREPARING, $order->fresh()->status);
        $workflow->toggleItemKitchenStatus($items[0]->fresh(), $kitchen);
        $this->assertSame(OrderStatus::PREPARING, $order->fresh()->status);
        $workflow->toggleItemKitchenStatus($items[1], $kitchen);
        $readyItem = $workflow->toggleItemKitchenStatus($items[1]->fresh(), $kitchen);

        $this->assertSame('ready', $readyItem->kitchen_status);
        $this->assertSame(OrderStatus::READY, $order->fresh()->status);
        $this->assertNotNull($order->fresh()->prepared_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'kds.item_status_updated',
            'auditable_type' => OrderItem::class,
            'auditable_id' => $items[1]->id,
        ]);
    }

    public function test_kds_ticket_start_bump_and_recall_are_available_to_kitchen_staff(): void
    {
        $order = $this->order(OrderStatus::CONFIRMED, creator: $this->user('waiter1'));

        Livewire::actingAs($this->user('kitchen1'))
            ->test(KitchenDisplay::class)
            ->call('startTicket', $order->id)
            ->assertHasNoErrors();
        $this->assertSame(OrderStatus::PREPARING, $order->fresh()->status);

        Livewire::actingAs($this->user('kitchen1'))
            ->test(KitchenDisplay::class)
            ->call('bumpTicket', $order->id)
            ->assertHasNoErrors();
        $this->assertSame(OrderStatus::READY, $order->fresh()->status);

        Livewire::actingAs($this->user('kitchen1'))
            ->test(KitchenDisplay::class)
            ->call('recallTicket', $order->id)
            ->assertHasNoErrors();
        $this->assertSame(OrderStatus::PREPARING, $order->fresh()->status);
        $this->assertSame('preparing', $order->items()->firstOrFail()->kitchen_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'kds.ticket_recalled', 'auditable_id' => $order->id]);
    }

    public function test_waiter_order_entry_transfers_and_clears_table_safely(): void
    {
        $waiter = $this->user('waiter1');
        $tables = DiningTable::query()->where('is_active', true)->orderBy('id')->take(2)->get();
        $this->assertCount(2, $tables);
        $table = $tables[0];
        $target = $tables[1];
        $menuItemId = MenuItem::query()->where('sku', 'NASI-AYAM')->value('id');

        Livewire::actingAs($waiter)
            ->test(TableFloorBoard::class)
            ->call('openWaiterOrderModal', $table->id)
            ->call('customizeItem', $menuItemId)
            ->call('addItemToWaiterCart')
            ->call('submitWaiterOrder')
            ->assertHasNoErrors();

        $order = Order::query()->where('dining_table_id', $table->id)->latest('id')->firstOrFail();
        $this->assertSame(OrderStatus::CONFIRMED, $order->status);
        $this->assertEquals($waiter->id, $order->created_by);
        $this->assertSame('occupied', $table->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.created_waiter', 'auditable_id' => $order->id]);

        app(OrderWorkflowService::class)->transferOrderTable($order, $target, $waiter);
        $this->assertEquals($target->id, $order->fresh()->dining_table_id);
        $this->assertSame('occupied', $target->fresh()->status);
        $this->assertSame('available', $table->fresh()->status);

        try {
            app(OrderWorkflowService::class)->clearTable($target, $waiter);
            $this->fail('A table with an active order was cleared.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('table', $exception->errors());
        }

        app(OrderWorkflowService::class)->transitionOrderStatus($order->fresh(), OrderStatus::CANCELLED, $waiter, 'Guest changed plans');
        app(OrderWorkflowService::class)->clearTable($target, $waiter);
        $this->assertSame('available', $target->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'dining_table.cleared', 'auditable_id' => $target->id]);
    }

    public function test_late_cancellation_requires_manager_pin_and_paid_order_cannot_be_cancelled(): void
    {
        $cashier = $this->user('cashier1');
        $order = $this->order(OrderStatus::PREPARING, creator: $cashier);
        $workflow = app(OrderWorkflowService::class);

        try {
            $workflow->transitionOrderStatus($order, OrderStatus::CANCELLED, $cashier, 'Kitchen mistake');
            $this->fail('In-progress cancellation did not require manager PIN.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('managerPin', $exception->errors());
        }

        $cancelled = $workflow->transitionOrderStatus($order, OrderStatus::CANCELLED, $cashier, 'Kitchen mistake', '123456');
        $this->assertSame(OrderStatus::CANCELLED, $cancelled->status);
        $this->assertSame(PaymentStatus::VOIDED, $cancelled->payment_status);

        $paidOrder = $this->order(OrderStatus::READY, creator: $cashier);
        app(PosCheckoutService::class)->settleOrder($paidOrder, [[
            'method' => 'card',
            'amount' => (float) $paidOrder->grand_total,
            'tendered' => (float) $paidOrder->grand_total,
        ]], $cashier);
        try {
            $workflow->transitionOrderStatus($paidOrder, OrderStatus::CANCELLED, $cashier, 'Refund required');
            $this->fail('Paid order was cancelled outside POS refund workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }
    }

    public function test_live_orders_board_actions_and_filters_render_workflow_state(): void
    {
        $waiter = $this->user('waiter1');
        $order = $this->order(creator: $waiter);
        Livewire::actingAs($waiter)
            ->test(LiveOrdersBoard::class)
            ->assertSee($order->order_number)
            ->call('confirmOrder', $order->id)
            ->assertHasNoErrors()
            ->call('inspectOrder', $order->id)
            ->assertSet('inspectedOrderId', $order->id)
            ->call('closeInspection')
            ->assertSet('inspectedOrderId', null);

        $this->assertSame(OrderStatus::CONFIRMED, $order->fresh()->status);
    }

    public function test_partially_paid_orders_are_routed_to_pos_for_refunds(): void
    {
        $cashier = $this->user('cashier1');
        $order = app(PosCheckoutService::class)->settleOrder($this->order(OrderStatus::CONFIRMED), [
            ['method' => 'card', 'amount' => 1],
        ], $cashier);

        Livewire::actingAs($cashier)->test(LiveOrdersBoard::class)
            ->call('openCancelModal', $order->id)
            ->set('cancellationReason', 'Customer changed plans')
            ->call('submitCancellation')
            ->assertHasErrors('status')
            ->assertSee('Orders with a payment must be refunded through the POS workflow.');

        $this->assertSame(PaymentStatus::PARTIALLY_PAID, $order->fresh()->payment_status);
        $this->assertSame('captured', $order->payments()->sole()->status);
    }

    public function test_live_orders_refresh_picks_up_new_orders_and_external_kitchen_changes(): void
    {
        $board = Livewire::actingAs($this->user('manager'))->test(LiveOrdersBoard::class)
            ->set('typeFilter', OrderType::ONLINE_PICKUP->value)
            ->assertSee('No orders in this view')
            ->assertSee('Last updated');

        $order = $this->order(OrderStatus::CONFIRMED);
        $this->travel(8)->seconds();
        $board->call('$refresh')
            ->assertSee($order->order_number)
            ->assertSet('typeFilter', OrderType::ONLINE_PICKUP->value)
            ->assertViewHas('counts', fn (array $counts): bool => $counts['in_kitchen'] === 1 && $counts['ready'] === 0)
            ->assertSeeHtml('datetime="'.now()->toIso8601String().'"')
            ->call('inspectOrder', $order->id);

        $kitchen = $this->user('kitchen1');
        $workflow = app(OrderWorkflowService::class);
        $preparingOrder = $workflow->transitionOrderStatus($order, OrderStatus::PREPARING, $kitchen);
        $workflow->transitionOrderStatus($preparingOrder, OrderStatus::READY, $kitchen);

        $board->call('$refresh')
            ->assertSet('inspectedOrderId', $order->id)
            ->assertSee('Ready · '.$order->order_type->label())
            ->assertViewHas('counts', fn (array $counts): bool => $counts['in_kitchen'] === 0 && $counts['ready'] === 1);
    }

    public function test_live_orders_filter_completed_today_counts_and_kds_station_filter(): void
    {
        $actor = $this->user('manager');
        $table = DiningTable::query()->where('is_active', true)->firstOrFail();
        $order = $this->order(OrderStatus::READY, table: $table, creator: $actor);
        app(PosCheckoutService::class)->settleOrder($order, [[
            'method' => 'card',
            'amount' => (float) $order->grand_total,
            'tendered' => (float) $order->grand_total,
        ]], $actor);
        $service = app(OrderWorkflowService::class);
        $service->transitionOrderStatus($order->fresh(), OrderStatus::SERVED, $actor);
        $service->transitionOrderStatus($order->fresh(), OrderStatus::COMPLETED, $actor);

        Livewire::actingAs($actor)
            ->test(LiveOrdersBoard::class)
            ->set('statusFilter', 'completed_today')
            ->assertSee($order->order_number)
            ->assertSee('Completed today');

        $kitchenOrder = $this->order(OrderStatus::CONFIRMED, creator: $actor);
        Livewire::actingAs($this->user('kitchen1'))
            ->test(KitchenDisplay::class)
            ->set('stationFilter', 'kitchen')
            ->assertSee($kitchenOrder->order_number)
            ->set('stationFilter', 'bar')
            ->assertDontSee($kitchenOrder->order_number);
    }
}
