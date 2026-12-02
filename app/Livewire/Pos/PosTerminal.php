<?php

declare(strict_types=1);

namespace App\Livewire\Pos;

use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\StaffRole;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\PosShift;
use App\Models\PromoCode;
use App\Models\RestaurantSetting;
use App\Models\User;
use App\Services\OrderPricingService;
use App\Services\PosCheckoutService;
use App\Services\PosShiftService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.pos')]
#[Title('POS Terminal')]
class PosTerminal extends Component
{
    public string $workspaceTab = 'menu';

    public string $search = '';

    public ?int $categoryId = null;

    public string $orderType = 'takeaway';

    public ?int $tableId = null;

    public string $customerName = '';

    public string $customerPhone = '';

    public string $specialInstructions = '';

    public string $promoCode = '';

    #[Locked]
    public array $cart = [];

    public ?int $customizingItemId = null;

    public int $customQuantity = 1;

    public array $selectedModifiers = [];

    public string $itemNotes = '';

    #[Locked]
    public ?int $activeOrderId = null;

    #[Locked]
    public ?int $settledOrderId = null;

    public bool $showShiftModal = false;

    public bool $showCloseShiftModal = false;

    public bool $showPaymentModal = false;

    public bool $showVoidModal = false;

    public $openingCash = '0.00';

    public $actualCash = '0.00';

    public string $closingNotes = '';

    public string $paymentMethod = 'cash';

    public $paymentAmount = '';

    public $cashTendered = '';

    public string $externalTxnRef = '';

    #[Locked]
    public array $tenders = [];

    public string $voidReason = '';

    public string $managerPin = '';

    public array $flashErrors = [];

    public function boot(): void
    {
        $actor = auth()->user();
        abort_unless(
            $actor instanceof User
                && $actor->is_active
                && $actor->deleted_at === null
                && $actor->hasRole([StaffRole::SUPER_ADMIN, StaffRole::MANAGER, StaffRole::CASHIER]),
            403,
        );
    }

    public function mount(PosShiftService $shiftService): void
    {
        if ($shiftService->getActiveShift() === null) {
            $this->showShiftModal = true;
        }
    }

    public function getActiveShiftProperty(): ?PosShift
    {
        return app(PosShiftService::class)->getActiveShift()?->loadMissing('opener');
    }

    public function openShift(): void
    {
        $validated = $this->validate(['openingCash' => ['required', 'numeric', 'min:0', 'max:999999.99']]);
        app(PosShiftService::class)->openShift(auth()->user(), (float) $validated['openingCash']);
        $this->showShiftModal = false;
        session()->flash('status', 'Cash drawer shift opened.');
    }

    public function showCloseShift(): void
    {
        $shift = app(PosShiftService::class)->getActiveShift();
        if ($shift === null) {
            $this->addError('shift', 'There is no open shift to close.');

            return;
        }
        $this->actualCash = (string) app(PosShiftService::class)->summarizeShift($shift)['expected_cash'];
        $this->showCloseShiftModal = true;
    }

    public function closeShift(): void
    {
        $validated = $this->validate([
            'actualCash' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'closingNotes' => ['nullable', 'string', 'max:500'],
        ]);
        $shift = app(PosShiftService::class)->getActiveShift();
        if ($shift === null) {
            throw ValidationException::withMessages(['shift' => 'There is no open shift to close.']);
        }
        app(PosShiftService::class)->closeShift($shift, auth()->user(), (float) $validated['actualCash'], $validated['closingNotes']);
        $this->showCloseShiftModal = false;
        $this->dispatch('open-z-report', url: route('pos.shift.z-report', $shift));
        session()->flash('status', 'Shift closed. Z-Report opened for printing.');
    }

    public function customize(int $itemId): void
    {
        $item = MenuItem::query()->with('modifiers')->findOrFail($itemId);
        $this->customizingItemId = $item->id;
        $this->customQuantity = 1;
        $this->selectedModifiers = [];
        $this->itemNotes = '';
        $this->resetValidation();
    }

    public function toggleModifier(int $modifierId): void
    {
        $item = MenuItem::query()->with('modifiers')->findOrFail($this->customizingItemId);
        $modifier = $item->modifiers->firstWhere('id', $modifierId);
        abort_unless($modifier !== null && $modifier->is_active, 404);

        $ids = array_map('intval', $this->selectedModifiers);
        $this->selectedModifiers = in_array($modifierId, $ids, true)
            ? array_values(array_diff($ids, [$modifierId]))
            : [...$ids, $modifierId];
    }

    public function addCustomizedItem(): void
    {
        $item = MenuItem::query()->with('modifiers')->findOrFail($this->customizingItemId);
        $this->validate([
            'customQuantity' => ['required', 'integer', 'min:1', 'max:99'],
            'itemNotes' => ['nullable', 'string', 'max:255'],
        ]);

        $selected = collect($this->selectedModifiers)->map(fn ($id) => $item->modifiers->firstWhere('id', (int) $id))->filter();
        foreach ($item->modifiers->groupBy('group_name') as $group => $modifiers) {
            $groupSelected = $selected->where('group_name', $group)->count();
            if ($modifiers->contains(fn ($modifier) => (bool) $modifier->pivot->is_required) && $groupSelected === 0) {
                $this->addError('selectedModifiers', "Choose an option for {$group}.");

                return;
            }
            $max = (int) $modifiers->max(fn ($modifier) => (int) ($modifier->pivot->max_selections ?? 1));
            if ($max > 0 && $groupSelected > $max) {
                $this->addError('selectedModifiers', "Choose no more than {$max} option(s) for {$group}.");

                return;
            }
        }

        $line = [
            'menu_item_id' => $item->id,
            'name' => $item->name,
            'unit_price' => (float) $item->price,
            'modifier_ids' => $selected->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all(),
            'modifiers' => $selected->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'price' => (float) $m->price_delta])->values()->all(),
            'modifiers_total' => round($selected->sum(fn ($m) => (float) $m->price_delta), 2),
            'notes' => trim($this->itemNotes),
            'quantity' => (int) $this->customQuantity,
        ];
        $key = md5($item->id.'|'.implode(',', $line['modifier_ids']).'|'.$line['notes']);
        if (isset($this->cart[$key])) {
            $line['quantity'] += (int) $this->cart[$key]['quantity'];
        }
        $this->cart[$key] = $line;
        $this->customizingItemId = null;
    }

    public function addItem(int $itemId): void
    {
        $item = MenuItem::query()->with('modifiers')->findOrFail($itemId);
        if ($item->modifiers->isNotEmpty()) {
            $this->customize($itemId);

            return;
        }
        $this->customizingItemId = $itemId;
        $this->customQuantity = 1;
        $this->selectedModifiers = [];
        $this->itemNotes = '';
        $this->addCustomizedItem();
    }

    public function updateCartQuantity(string $key, int $quantity): void
    {
        if (! isset($this->cart[$key])) {
            return;
        }
        if ($quantity <= 0) {
            unset($this->cart[$key]);

            return;
        }
        $this->cart[$key]['quantity'] = min(99, $quantity);
    }

    public function removeCartLine(string $key): void
    {
        unset($this->cart[$key]);
    }

    public function applyPromo(): void
    {
        $code = strtoupper(trim($this->promoCode));
        $promo = PromoCode::query()->where('code', $code)->first();
        if ($promo === null || ! $promo->isValidForSubtotal($this->pricing()['subtotal'])) {
            $this->addError('promoCode', 'Promo code is invalid or does not meet the minimum spend.');

            return;
        }
        $this->promoCode = $code;
        $this->resetValidation('promoCode');
    }

    public function clearTicket(): void
    {
        $this->activeOrderId = null;
        $this->settledOrderId = null;
        $this->cart = [];
        $this->promoCode = '';
        $this->customerName = '';
        $this->customerPhone = '';
        $this->specialInstructions = '';
    }

    public function loadOrder(int $orderId): void
    {
        $order = Order::query()->with('items.modifiers')->findOrFail($orderId);
        abort_unless($order->payment_status->hasOutstandingBalance() && $order->status->value !== 'cancelled', 404);
        $this->activeOrderId = $order->id;
        $this->settledOrderId = null;
        $this->cart = [];
        $this->promoCode = $order->promoCode?->code ?? '';
    }

    public function sendToKitchen(): void
    {
        $order = $this->createWalkIn(false);
        $this->clearTicket();
        session()->flash('status', "Order {$order->order_number} sent to kitchen unpaid.");
    }

    public function beginWalkInPayment(): void
    {
        if ($this->cart === []) {
            $this->addError('cart', 'Add at least one item to the ticket.');

            return;
        }
        $this->startPayment();
    }

    public function beginExistingPayment(): void
    {
        if ($this->activeOrderId === null) {
            return;
        }
        $this->startPayment();
    }

    public function cancelPayment(): void
    {
        $this->reset('showPaymentModal', 'paymentMethod', 'paymentAmount', 'cashTendered', 'externalTxnRef', 'tenders');
        $this->resetValidation();
    }

    public function updatedPaymentMethod(): void
    {
        if ($this->showPaymentModal) {
            $this->externalTxnRef = '';
            $this->fillRemainingTender();
            $this->resetValidation();
        }
    }

    public function setTenderAmount(float $amount): void
    {
        $available = $this->remainingTenderBalance(PaymentMethod::CASH);
        $this->cashTendered = number_format($amount, 2, '.', '');
        $this->paymentAmount = number_format(min($amount, $available), 2, '.', '');
    }

    public function addTender(): void
    {
        if ($this->showPaymentModal && $this->stageTender()) {
            $this->fillRemainingTender();
        }
    }

    private function stageTender(bool $finish = false): bool
    {
        $this->resetValidation();
        $method = PaymentMethod::tryFrom($this->paymentMethod);
        if ($method === null) {
            $this->addError('paymentMethod', 'Choose a payment method.');

            return false;
        }

        $amountRules = ['required', 'numeric', 'min:0', 'max:9999999999.99'];
        $validated = $this->validate([
            'paymentAmount' => $amountRules,
            ...($method === PaymentMethod::CASH
                ? ['cashTendered' => $amountRules]
                : ['externalTxnRef' => ['nullable', 'string', 'max:100']]),
        ]);
        $remaining = $this->remainingTenderBalance($method);
        $amount = round((float) $validated['paymentAmount'], 2);
        $tendered = $method === PaymentMethod::CASH ? round((float) $validated['cashTendered'], 2) : $amount;

        if ($amount <= 0 || $amount > $remaining + 0.001) {
            $this->addError('paymentAmount', 'Tender amount must be positive and no greater than the remaining balance.');

            return false;
        }
        if ($method === PaymentMethod::CASH && $tendered < $amount) {
            $this->addError('cashTendered', 'Cash tendered cannot be below the amount applied.');

            return false;
        }
        if ($method !== PaymentMethod::CASH && $remaining - $amount > 0.001) {
            $this->addError('paymentAmount', 'Non-cash tender must settle the remaining balance; add it as the final split tender.');

            return false;
        }
        if ($finish && $amount < $remaining) {
            $this->addError('paymentAmount', 'Apply the remaining balance or use Add split tender first.');

            return false;
        }

        $this->tenders[] = [
            'method' => $method->value,
            'amount' => $amount,
            'tendered' => $tendered,
            'external_txn_ref' => $method === PaymentMethod::CASH ? null : trim($this->externalTxnRef),
        ];

        return true;
    }

    private function startPayment(): void
    {
        $this->cancelPayment();
        $this->showPaymentModal = true;
        $this->fillRemainingTender();
    }

    private function fillRemainingTender(): void
    {
        $amount = $this->remainingTenderBalance(PaymentMethod::tryFrom($this->paymentMethod));
        $this->paymentAmount = $this->cashTendered = number_format($amount, 2, '.', '');
    }

    public function removeTender(int $index): void
    {
        unset($this->tenders[$index]);
        $this->tenders = array_values($this->tenders);
        $this->fillRemainingTender();
        $this->resetValidation();
    }

    public function completePayment(): ?string
    {
        if (! $this->showPaymentModal) {
            return null;
        }

        $stagedTenders = $this->tenders;
        if (($stagedTenders === [] || $this->remainingTenderBalance() > 0) && ! $this->stageTender(finish: true)) {
            return null;
        }

        $cashier = auth()->user();
        if (! $cashier instanceof User) {
            abort(403);
        }

        try {
            $order = $this->activeOrderId !== null
                ? app(PosCheckoutService::class)->settleOrder(
                    Order::query()->findOrFail($this->activeOrderId),
                    $this->tenders,
                    $cashier,
                    filled($this->promoCode) ? $this->promoCode : null,
                    requireFullPayment: true,
                )
                : DB::transaction(fn () => $this->createWalkIn(true, $this->tenders));
        } catch (ValidationException $exception) {
            $this->tenders = $stagedTenders;
            throw $exception;
        }

        $this->clearTicket();
        $this->cancelPayment();
        $this->settledOrderId = $order->id;
        session()->flash('status', "Payment recorded for {$order->order_number}.");

        return route('pos.receipt.print', $order, absolute: false);
    }

    public function requestVoid(): void
    {
        $this->showVoidModal = true;
    }

    public function voidOrder(): void
    {
        try {
            $validated = $this->validate([
                'voidReason' => ['required', 'string', 'max:255'],
                'managerPin' => ['nullable', 'string', 'max:6'],
            ]);
        } finally {
            $this->managerPin = '';
        }
        $order = $this->activeOrderId !== null
            ? Order::query()->findOrFail($this->activeOrderId)
            : ($this->settledOrderId !== null ? Order::query()->findOrFail($this->settledOrderId) : null);
        if ($order === null) {
            throw ValidationException::withMessages(['order' => 'Select an order to void or refund.']);
        }
        app(PosCheckoutService::class)->voidOrRefundOrder($order, auth()->user(), $validated['voidReason'], $validated['managerPin'] ?: null);
        $this->showVoidModal = false;
        $this->clearTicket();
        session()->flash('status', 'Order voided or refunded.');
    }

    public function pricing(bool $cashRounding = false): array
    {
        $lines = $this->activeOrderId !== null
            ? $this->loadedOrderLines()
            : collect($this->cart)->map(static fn (array $line): array => [
                'unit_price' => $line['unit_price'],
                'modifiers_total' => $line['modifiers_total'],
                'quantity' => $line['quantity'],
            ])->all();
        $promo = filled($this->promoCode) ? PromoCode::query()->where('code', strtoupper(trim($this->promoCode)))->first() : null;
        if ($promo !== null && $this->activeOrderId !== null) {
            $existingPromoId = Order::query()->whereKey($this->activeOrderId)->value('promo_code_id');
            $promo = $this->promoForPricing($promo, (int) $existingPromoId === $promo->id);
        }

        return app(OrderPricingService::class)->calculate(
            $lines, $this->currentOrderType(), $promo,
            $cashRounding && (bool) RestaurantSetting::getValue('cash_rounding_enabled', true),
        );
    }

    private function remainingTenderBalance(?PaymentMethod $nextMethod = null): float
    {
        return max(0, round($this->balanceDue($nextMethod) - array_sum(array_column($this->tenders, 'amount')), 2));
    }

    public function balanceDue(?PaymentMethod $nextMethod = null): float
    {
        $hasCash = $nextMethod === PaymentMethod::CASH
            || in_array(PaymentMethod::CASH->value, array_column($this->tenders, 'method'), true);

        if ($this->activeOrderId === null) {
            return (float) $this->pricing($hasCash)['grand_total'];
        }
        $order = Order::query()->with('items')->find($this->activeOrderId);
        if ($order === null) {
            return 0.0;
        }
        $capturedPayments = $order->payments()->where('status', 'captured');
        $hasCash = $hasCash || (clone $capturedPayments)->where('payment_method', PaymentMethod::CASH->value)->exists();
        $lines = $this->loadedOrderLines();
        $promo = filled($this->promoCode) ? PromoCode::query()->where('code', strtoupper(trim($this->promoCode)))->first() : $order->promoCode;
        if ($promo !== null) {
            $promo = $this->promoForPricing($promo, $promo->id === $order->promo_code_id);
        }
        $pricing = app(OrderPricingService::class)->calculate(
            $lines, $order->order_type, $promo,
            $hasCash && (bool) RestaurantSetting::getValue('cash_rounding_enabled', true),
        );
        $paid = (float) $capturedPayments->sum('amount_due');

        return max(0, round($pricing['grand_total'] - $paid, 2));
    }

    public function render()
    {
        $items = MenuItem::query()->available()
            ->with('category')
            ->when($this->categoryId !== null, fn (Builder $q) => $q->where('category_id', $this->categoryId))
            ->when(trim($this->search) !== '', function (Builder $q): void {
                $term = '%'.str_replace(['%', '_'], ['[%]', '[_]'], trim($this->search)).'%';
                $q->where(function (Builder $q) use ($term): void {
                    $q->where('name', 'like', $term)->orWhere('sku', 'like', $term);
                });
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $openOrders = Order::query()->with('diningTable')
            ->whereIn('payment_status', [PaymentStatus::UNPAID->value, PaymentStatus::PARTIALLY_PAID->value])
            ->where('status', '!=', 'cancelled')
            ->orderBy('created_at')
            ->get();

        $activeOrder = $this->activeOrderId ? Order::query()->with(['items.modifiers', 'payments', 'diningTable', 'promoCode'])->find($this->activeOrderId) : null;
        $settledOrder = $this->settledOrderId ? Order::query()->with(['items.modifiers', 'payments'])->find($this->settledOrderId) : null;

        return view('livewire.pos.pos-terminal', [
            'categories' => Category::query()->active()->ordered()->get(),
            'items' => $items,
            'tables' => DiningTable::query()->where('is_active', true)->where('status', '!=', 'maintenance')->orderBy('table_number')->get(),
            'openOrders' => $openOrders,
            'activeOrder' => $activeOrder,
            'settledOrder' => $settledOrder,
            'shift' => $this->activeShift,
            'shiftSummary' => $this->activeShift ? app(PosShiftService::class)->summarizeShift($this->activeShift) : null,
            'cartTotal' => $this->pricing()['grand_total'],
            'pricing' => $this->pricing(),
            'cashPricing' => $this->pricing(true),
            'methods' => PaymentMethod::options(),
            'tenderBalance' => $this->showPaymentModal ? $this->remainingTenderBalance(PaymentMethod::tryFrom($this->paymentMethod)) : 0,
            'changeDue' => $this->paymentMethod === PaymentMethod::CASH->value ? max(0, round((float) $this->cashTendered - (float) $this->paymentAmount, 2)) : 0,
            'printReceiptUrl' => $settledOrder ? route('pos.receipt.print', $settledOrder, absolute: false) : null,
        ]);
    }

    private function createWalkIn(bool $settleNow, array $tenders = []): Order
    {
        $validated = $this->validate([
            'orderType' => ['required', 'in:dine_in,takeaway'],
            'tableId' => [$this->orderType === 'dine_in' ? 'required' : 'nullable', 'integer'],
            'customerName' => ['nullable', 'string', 'max:120'],
            'customerPhone' => ['nullable', 'string', 'max:30'],
            'specialInstructions' => ['nullable', 'string', 'max:500'],
        ]);
        $cartLines = collect($this->cart)->map(static fn (array $line): array => [
            'menu_item_id' => $line['menu_item_id'],
            'quantity' => $line['quantity'],
            'modifier_ids' => $line['modifier_ids'],
            'notes' => $line['notes'],
        ])->values()->all();

        return app(PosCheckoutService::class)->createWalkInOrder(
            cartLines: $cartLines,
            cashier: auth()->user(),
            orderType: OrderType::from($validated['orderType']),
            diningTable: $validated['tableId'] ? DiningTable::query()->findOrFail($validated['tableId']) : null,
            customerName: $validated['customerName'],
            customerPhone: $validated['customerPhone'],
            promoCodeString: filled($this->promoCode) ? $this->promoCode : null,
            specialInstructions: $validated['specialInstructions'],
            settleNow: $settleNow,
            tenders: $tenders,
        );
    }

    private function currentOrderType(): OrderType
    {
        if ($this->activeOrderId !== null) {
            return Order::query()->find($this->activeOrderId)?->order_type ?? OrderType::TAKEAWAY;
        }

        return OrderType::from($this->orderType);
    }

    private function loadedOrderLines(): array
    {
        $order = $this->activeOrderId ? Order::query()->with('items')->find($this->activeOrderId) : null;
        if ($order === null) {
            return [];
        }

        return $order->items->map(static fn ($item): array => [
            'unit_price' => (float) $item->unit_price_snapshot,
            'modifiers_total' => (float) $item->modifiers_total,
            'quantity' => (int) $item->quantity,
        ])->all();
    }

    private function promoForPricing(PromoCode $promo, bool $alreadyApplied): PromoCode
    {
        if (! $alreadyApplied || $promo->usage_limit === null) {
            return $promo;
        }

        $promo = clone $promo;
        $promo->times_used = min($promo->times_used, max(0, $promo->usage_limit - 1));

        return $promo;
    }
}
