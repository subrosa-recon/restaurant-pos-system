<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    public function exportCsv(Request $request): StreamedResponse
    {
        $data = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);
        $start = Carbon::parse($data['start_date'])->startOfDay();
        $end = Carbon::parse($data['end_date'])->endOfDay();

        return response()->streamDownload(function () use ($start, $end): void {
            $stream = fopen('php://output', 'w');
            // UTF-8 BOM for spreadsheet applications.
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['Date', 'Order Number', 'Order Type', 'Payment Method', 'Tender Total', 'Subtotal', 'Discount', 'Service Charge', 'SST', 'Cash Rounding', 'Grand Total', 'Payment Status']);
            Order::query()
                ->where('payment_status', PaymentStatus::PAID->value)
                ->where('status', '!=', 'cancelled')
                ->whereBetween('created_at', [$start, $end])
                ->with(['payments' => fn ($query) => $query->where('status', 'captured')])
                ->orderBy('created_at')->chunk(200, function ($orders) use ($stream): void {
                    foreach ($orders as $order) {
                        $payments = $order->payments->groupBy(fn ($payment) => $payment->payment_method->label());
                        if ($payments->isEmpty()) {
                            fputcsv($stream, [$order->created_at?->toDateString(), $order->order_number, $order->order_type->label(), '', 0, $order->subtotal, $order->discount_amount, $order->service_charge_amount, $order->sst_amount, $order->rounding_adjustment, $order->grand_total, $order->payment_status->label()]);

                            continue;
                        }
                        foreach ($payments as $method => $rows) {
                            fputcsv($stream, [$order->created_at?->toDateString(), $order->order_number, $order->order_type->label(), $method, round((float) $rows->sum('amount_due'), 2), $order->subtotal, $order->discount_amount, $order->service_charge_amount, $order->sst_amount, $order->rounding_adjustment, $order->grand_total, $order->payment_status->label()]);
                        }
                    }
                });
            fclose($stream);
        }, 'restaurant-sales-'.$start->toDateString().'-'.$end->toDateString().'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
