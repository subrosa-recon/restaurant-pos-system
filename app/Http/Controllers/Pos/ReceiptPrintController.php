<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PosShift;
use App\Models\RestaurantSetting;
use App\Services\PosShiftService;
use Illuminate\Contracts\View\View;

class ReceiptPrintController extends Controller
{
    public function receipt(Order $order): View
    {
        $order->load(['items.modifiers', 'payments.receiver', 'diningTable', 'promoCode', 'creator']);

        return view('pos.receipt-80mm', [
            'order' => $order,
            'restaurantName' => (string) RestaurantSetting::getValue('restaurant_name', config('restaurant.name')),
            'restaurantAddress' => (string) RestaurantSetting::getValue('restaurant_address', ''),
            'restaurantPhone' => (string) RestaurantSetting::getValue('restaurant_phone', ''),
            'receiptFooter' => (string) RestaurantSetting::getValue('receipt_footer', config('restaurant.receipt.footer')),
        ]);
    }

    public function zReport(PosShift $shift, PosShiftService $shiftService): View
    {
        $shift->load(['opener', 'closer']);

        return view('pos.z-report-80mm', [
            'shift' => $shift,
            'summary' => $shiftService->summarizeShift($shift),
            'restaurantName' => (string) RestaurantSetting::getValue('restaurant_name', config('restaurant.name')),
            'generatedAt' => now(),
        ]);
    }
}
