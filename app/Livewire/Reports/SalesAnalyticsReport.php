<?php

declare(strict_types=1);

namespace App\Livewire\Reports;

use App\Livewire\Setup\Concerns\GuardsSetupAccess;
use App\Services\SalesReportService;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Sales & Tax Analytics')]
class SalesAnalyticsReport extends Component
{
    use GuardsSetupAccess;

    public string $preset = 'last7';

    public string $startDate = '';

    public string $endDate = '';

    public function mount(): void
    {
        $this->applyPreset($this->preset);
    }

    public function updatedPreset(string $value): void
    {
        if ($value !== 'custom') {
            $this->applyPreset($value);
        }
    }

    private function applyPreset(string $preset): void
    {
        [$start, $end] = match ($preset) {
            'today' => [today(), today()],
            'month' => [now()->startOfMonth(), now()],
            default => [today()->subDays(6), today()],
        };
        $this->startDate = $start->toDateString();
        $this->endDate = $end->toDateString();
    }

    public function render()
    {
        $this->validate([
            'startDate' => ['required', 'date'],
            'endDate' => ['required', 'date', 'after_or_equal:startDate'],
        ]);
        $summary = app(SalesReportService::class)->generateSummary(
            Carbon::parse($this->startDate),
            Carbon::parse($this->endDate),
        );

        return view('livewire.reports.sales-analytics-report', compact('summary'));
    }
}
