<?php

declare(strict_types=1);

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Models\DiningTable;
use App\Services\TableQrService;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

class TableQrDownloadController extends Controller
{
    public function __construct(private readonly TableQrService $qrService) {}

    public function downloadSvg(DiningTable $table): Response
    {
        $filename = Str::slug($table->table_number).'-qr.svg';
        $svg = $this->qrService->generateSvg($table);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function printSheet(): View
    {
        $tables = DiningTable::query()
            ->where('is_active', true)
            ->orderBy('zone')
            ->orderBy('table_number')
            ->get();

        $cards = $tables->map(fn (DiningTable $table): array => [
            'table' => $table,
            'svg' => $this->qrService->generateSvg($table),
            'url' => $this->qrService->targetUrl($table),
        ]);

        return view('setup.tables-print-sheet', [
            'title' => 'Table QR Print Sheet',
            'cards' => $cards,
        ]);
    }
}
