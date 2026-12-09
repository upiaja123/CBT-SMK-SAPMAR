<x-app-layout>
    <x-slot name="title">Audit Log System</x-slot>

    <div class="mb-6">
        <h2 class="text-xl font-bold text-gray-800">Audit Log Sistem</h2>
        <p class="text-sm text-gray-500">Catatan tertelusur seluruh tindakan pengguna, perangkat, endpoint, dan ID permintaan (data rahasia otomatis disensor).</p>
    </div>

    {{-- Filter --}}
    <div class="bg-white p-4 rounded-2xl border border-gray-100 mb-6 shadow-sm">
        <form method="GET" action="{{ route('audit-logs.index') }}" class="flex flex-wrap items-center gap-3 w-full">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / username..." class="px-3 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-sapta-500 outline-none flex-1 min-w-[180px]">
            <input type="text" name="action" value="{{ request('action') }}" placeholder="Filter aksi (e.g. exam.update)..." class="px-3 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-sapta-500 outline-none">
            <input type="text" name="device_uid" value="{{ request('device_uid') }}" placeholder="Device UID (DEV-...)" class="px-3 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-sapta-500 outline-none">
            <select name="outcome" class="px-3 py-2 border border-gray-200 rounded-xl text-sm">
                <option value="">Semua Hasil</option>
                <option value="success" @selected(request('outcome') === 'success')>SUCCESS</option>
                <option value="warning" @selected(request('outcome') === 'warning')>WARNING</option>
                <option value="challenged" @selected(request('outcome') === 'challenged')>CHALLENGED</option>
                <option value="denied" @selected(request('outcome') === 'denied')>DENIED</option>
            </select>
            <button type="submit" class="px-4 py-2 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-900 transition">Filter</button>
        </form>
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-gray-50/50 border-b border-gray-100 text-xs font-semibold text-gray-500 uppercase tracking-wider">
                        <th class="px-4 py-4">Waktu</th>
                        <th class="px-4 py-4">Aktor & Role</th>
                        <th class="px-4 py-4">Perangkat & IP</th>
                        <th class="px-4 py-4">Tindakan & Endpoint</th>
                        <th class="px-4 py-4">Target & Request ID</th>
                        <th class="px-4 py-4">Hasil</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 text-sm text-gray-700">
                    @forelse ($auditLogs as $log)
                        <tr class="hover:bg-gray-50/50 transition">
                            <td class="px-4 py-4 text-xs text-gray-500 whitespace-nowrap">{{ $log->created_at->format('Y-m-d H:i:s') }}</td>
                            <td class="px-4 py-4">
                                <div class="font-medium text-gray-900">{{ $log->user?->name ?? 'System' }}</div>
                                <div class="text-xs text-gray-500">{{ $log->role ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-4 text-xs">
                                <div class="font-mono text-sapta-700">{{ $log->device_uid ?? '-' }}</div>
                                <div class="font-mono text-gray-500">{{ $log->ip_address ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-4">
                                <div class="font-mono text-xs font-bold text-sapta-600">{{ $log->action }}</div>
                                @if($log->endpoint)
                                    <div class="font-mono text-[11px] text-gray-400">{{ $log->http_method }} {{ $log->endpoint }}</div>
                                @endif
                                @if($log->reason)
                                    <div class="text-xs text-gray-500 mt-0.5">{{ $log->reason }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-4 text-xs text-gray-600">
                                <div>{{ $log->auditable_type ? class_basename($log->auditable_type) . ' #' . $log->auditable_id : '-' }}</div>
                                @if($log->request_id)
                                    <div class="font-mono text-[10px] text-gray-400 mt-0.5" title="Request ID">Req: {{ $log->request_id }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-4">
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $log->outcome === 'success' ? 'bg-green-100 text-green-700' : ($log->outcome === 'warning' || $log->outcome === 'challenged' ? 'bg-amber-100 text-amber-700' : 'bg-red-100 text-red-700') }}">
                                    {{ strtoupper($log->outcome) }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-8 text-center text-gray-400">Belum ada data audit log.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-6 py-4 border-t border-gray-100">
            {{ $auditLogs->links() }}
        </div>
    </div>
</x-app-layout>
