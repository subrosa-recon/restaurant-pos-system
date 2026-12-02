<?php

declare(strict_types=1);

namespace App\Livewire\Reports;

use App\Livewire\Setup\Concerns\GuardsSetupAccess;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('System Audit Logs')]
class AuditLogViewer extends Component
{
    use GuardsSetupAccess;
    use WithPagination;

    public string $actionPrefix = '';

    public string $userFilter = '';

    public string $startDate = '';

    public string $endDate = '';

    public ?int $selectedLogId = null;

    public function updated($property): void
    {
        if (in_array($property, ['actionPrefix', 'userFilter', 'startDate', 'endDate'], true)) {
            $this->resetPage();
        }
    }

    public function inspect(int $id): void
    {
        $this->selectedLogId = $id;
    }

    public function closeInspection(): void
    {
        $this->selectedLogId = null;
    }

    public function render()
    {
        $logs = AuditLog::query()->with('user')
            ->when(trim($this->actionPrefix) !== '', fn (Builder $query): Builder => $query->where('action', 'like', trim($this->actionPrefix).'%'))
            ->when($this->userFilter !== '', fn (Builder $query): Builder => $query->where('user_id', $this->userFilter))
            ->when($this->startDate !== '', fn (Builder $query): Builder => $query->whereDate('created_at', '>=', $this->startDate))
            ->when($this->endDate !== '', fn (Builder $query): Builder => $query->whereDate('created_at', '<=', $this->endDate))
            ->orderByDesc('created_at')->paginate(25);
        $selectedLog = $this->selectedLogId ? AuditLog::query()->with('user')->find($this->selectedLogId) : null;

        return view('livewire.reports.audit-log-viewer', [
            'logs' => $logs,
            'staff' => User::query()->orderBy('name')->get(['id', 'name', 'username']),
            'selectedLog' => $selectedLog,
        ]);
    }
}
