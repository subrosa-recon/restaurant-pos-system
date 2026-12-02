<?php

declare(strict_types=1);

namespace App\Livewire\Setup;

use App\Livewire\Setup\Concerns\GuardsSetupAccess;
use App\Models\AuditLog;
use App\Models\DiningTable;
use App\Services\TableQrService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Dining Tables & QR Codes')]
class TableQrManager extends Component
{
    use GuardsSetupAccess;

    public string $search = '';

    public string $zoneFilter = '';

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $table_number = '';

    public string $zone = 'Main Hall';

    public $capacity = 4;

    public string $status = 'available';

    public bool $is_active = true;

    #[Locked]
    public ?int $previewTableId = null;

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showModal = true;
        $this->resetValidation();
    }

    public function editTable(int $tableId): void
    {
        $table = DiningTable::query()->findOrFail($tableId);

        $this->editingId = $table->id;
        $this->table_number = $table->table_number;
        $this->zone = $table->zone;
        $this->capacity = $table->capacity;
        $this->status = $table->status;
        $this->is_active = $table->is_active;
        $this->showModal = true;
        $this->resetValidation();
    }

    public function saveTable(): void
    {
        $table = $this->editingId === null
            ? null
            : DiningTable::query()->findOrFail($this->editingId);

        $validated = $this->validate([
            'table_number' => [
                'required',
                'string',
                'max:30',
                Rule::unique('dining_tables', 'table_number')->ignore($table?->id),
            ],
            'zone' => ['required', 'string', 'max:50'],
            'capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'status' => ['required', 'in:available,occupied,reserved,maintenance'],
            'is_active' => ['boolean'],
        ]);

        $oldValues = $table === null ? null : $this->snapshot($table);

        $attributes = [
            'table_number' => $validated['table_number'],
            'zone' => $validated['zone'],
            'capacity' => (int) $validated['capacity'],
            'status' => $validated['status'],
            'is_active' => (bool) $validated['is_active'],
        ];

        if ($table === null) {
            $table = DiningTable::query()->create($attributes);
            $action = 'dining_table.created';
            $message = 'Dining table created with a fresh QR token.';
        } else {
            $table->fill($attributes)->save();
            $action = 'dining_table.updated';
            $message = 'Dining table updated.';
        }

        AuditLog::record($action, $table, $oldValues, $this->snapshot($table));

        $this->showModal = false;
        $this->resetForm();
        session()->flash('status', $message);
    }

    public function toggleActive(int $tableId): void
    {
        $table = DiningTable::query()->findOrFail($tableId);
        $oldValues = ['is_active' => $table->is_active];

        $table->forceFill(['is_active' => ! $table->is_active])->save();

        AuditLog::record(
            'dining_table.status_toggled',
            $table,
            $oldValues,
            ['is_active' => $table->is_active],
        );

        session()->flash('status', $table->is_active ? 'Dining table activated.' : 'Dining table deactivated.');
    }

    public function deleteTable(int $tableId): void
    {
        $table = DiningTable::query()->findOrFail($tableId);
        $oldValues = $this->snapshot($table);

        $table->delete();

        AuditLog::record('dining_table.deleted', $table, $oldValues, null);

        if ($this->previewTableId === $tableId) {
            $this->closePreview();
        }

        session()->flash('status', 'Dining table deleted.');
    }

    public function previewQr(int $tableId): void
    {
        $table = DiningTable::query()->findOrFail($tableId);

        $this->previewTableId = $table->id;
    }

    public function regenerateQr(int $tableId): void
    {
        $table = DiningTable::query()->findOrFail($tableId);
        $table = app(TableQrService::class)->regenerateToken($table, auth()->id());

        $this->previewTableId = $table->id;

        session()->flash('status', 'QR token regenerated. Previously printed QR codes no longer work.');
    }

    public function closePreview(): void
    {
        $this->previewTableId = null;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
    }

    public function render()
    {
        $tables = DiningTable::query()
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $term = '%'.str_replace(['%', '_'], ['[%]', '[_]'], trim($this->search)).'%';
                $query->where(function (Builder $query) use ($term): void {
                    $query->where('table_number', 'like', $term)
                        ->orWhere('zone', 'like', $term);
                });
            })
            ->when($this->zoneFilter !== '', fn (Builder $query): Builder => $query->where('zone', $this->zoneFilter))
            ->orderBy('zone')
            ->orderBy('table_number')
            ->get();

        $previewTable = $this->previewTableId === null ? null : DiningTable::query()->find($this->previewTableId);
        $qr = app(TableQrService::class);

        return view('livewire.setup.table-qr-manager', [
            'tables' => $tables,
            'zones' => DiningTable::query()->distinct()->orderBy('zone')->pluck('zone'),
            'previewTable' => $previewTable,
            'previewSvg' => $previewTable === null ? null : $qr->generateSvg($previewTable),
            'previewUrl' => $previewTable === null ? null : $qr->targetUrl($previewTable),
            'statusOptions' => [
                'available' => 'Available',
                'occupied' => 'Occupied',
                'reserved' => 'Reserved',
                'maintenance' => 'Maintenance',
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(DiningTable $table): array
    {
        return [
            'table_number' => $table->table_number,
            'zone' => $table->zone,
            'capacity' => $table->capacity,
            'status' => $table->status,
            'is_active' => $table->is_active,
        ];
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'table_number', 'zone', 'capacity', 'status']);
        $this->zone = 'Main Hall';
        $this->capacity = 4;
        $this->status = 'available';
        $this->is_active = true;
        $this->resetValidation();
    }
}
