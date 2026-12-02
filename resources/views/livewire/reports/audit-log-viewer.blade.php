<div class="mx-auto max-w-7xl space-y-5">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div><h1 class="workspace-title">System Audit Logs</h1><p class="workspace-description">See what changed, who changed it, and the values before and after.</p></div>
        <x-workspace.report-tabs current="reports.audit-logs" />
    </header>
    <section class="workspace-surface grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Filter audit entries">
        <label class="min-w-0 text-sm font-semibold">Action starts with<input wire:model.live.debounce.250ms="actionPrefix" placeholder="e.g. order." class="workspace-field mt-1 w-full"></label>
        <label class="min-w-0 text-sm font-semibold">Staff user<select wire:model.live="userFilter" class="workspace-field mt-1 w-full"><option value="">All staff</option>@foreach($staff as $user)<option value="{{ $user->id }}">{{ $user->name }} ({{ $user->username }})</option>@endforeach</select></label>
        <label class="min-w-0 text-sm font-semibold">From<input type="date" wire:model.live="startDate" class="workspace-field mt-1 w-full"></label>
        <label class="min-w-0 text-sm font-semibold">To<input type="date" wire:model.live="endDate" class="workspace-field mt-1 w-full"></label>
    </section>
    <section class="workspace-table"><div class="w-full overflow-x-auto" tabindex="0" role="region" aria-label="Audit log entries"><table class="w-full min-w-[680px] text-left text-sm">
        <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500"><tr><th class="p-3">Date & time</th><th class="p-3">Action</th><th class="p-3">Staff</th><th class="p-3">Record</th><th class="p-3">Changes</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse($logs as $log)<tr wire:key="audit-{{ $log->id }}"><td class="p-3 whitespace-nowrap">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td><td class="p-3"><span class="rounded bg-slate-100 px-2 py-1 font-mono font-bold">{{ $log->action }}</span></td><td class="p-3">{{ $log->user?->name ?? 'System' }}</td><td class="p-3">{{ $log->auditable_type ? class_basename($log->auditable_type).' #'.$log->auditable_id : '—' }}</td><td class="p-3"><button wire:click="inspect({{ $log->id }})" class="rounded-lg border px-3 py-2 font-bold hover:bg-slate-50">View diff</button></td></tr>
            @empty<tr><td colspan="5" class="p-10 text-center text-slate-500">No audit entries match these filters.</td></tr>@endforelse
        </tbody>
    </table></div><div class="border-t p-4">{{ $logs->links() }}</div></section>
    @if($selectedLog)
        <div x-data x-trap.noscroll="true" class="touch-sheet fixed inset-0 z-50 grid place-items-center bg-slate-950/45 p-4" role="dialog" aria-modal="true" aria-labelledby="audit-diff-title" wire:keydown.escape="closeInspection"><section class="workspace-dialog w-full max-w-3xl p-5">
            <header class="flex justify-between gap-3"><div><h2 id="audit-diff-title" class="text-lg font-bold wrap-anywhere">{{ $selectedLog->action }}</h2><p class="mt-1 text-xs text-workspace-muted">{{ $selectedLog->created_at?->format('Y-m-d H:i:s') }}</p></div><button type="button" wire:click="closeInspection" class="workspace-button workspace-button--quiet min-w-10 px-2" aria-label="Close diff"><x-workspace.control-icon name="close" /></button></header>
            <p class="mt-2 text-xs text-slate-500">Actor: {{ $selectedLog->user?->name ?? 'System' }} · {{ $selectedLog->user?->username ?? 'system' }} · {{ $selectedLog->auditable_type ? class_basename($selectedLog->auditable_type).' #'.$selectedLog->auditable_id : 'No linked record' }}</p>
            <div class="mt-4 grid gap-3 md:grid-cols-2"><article class="rounded-xl border border-rose-200 bg-rose-50 p-4"><h3 class="text-xs font-black uppercase text-rose-800">Old values</h3><pre class="mt-2 whitespace-pre-wrap break-words text-xs">{{ json_encode($selectedLog->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '—' }}</pre></article><article class="rounded-xl border border-emerald-200 bg-emerald-50 p-4"><h3 class="text-xs font-black uppercase text-emerald-800">New values</h3><pre class="mt-2 whitespace-pre-wrap break-words text-xs">{{ json_encode($selectedLog->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '—' }}</pre></article></div>
        </section></div>
    @endif
</div>
