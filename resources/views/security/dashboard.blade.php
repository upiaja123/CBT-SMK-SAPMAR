<x-app-layout>
    <x-slot name="title">Keamanan & Manajemen Perangkat</x-slot>

    <div x-data="{ activeTab: '{{ request('tab', 'devices') }}', blockDeviceUrl: '', blockDeviceLabel: '' }">
        <div class="mb-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
                <h2 class="text-xl font-bold text-gray-800">Pusat Keamanan, Perangkat & Anti-Otomatisasi</h2>
                <p class="text-sm text-gray-500">Pemantauan perangkat terdaftar, sesi aktif, deteksi anomali otomatisasi, serta jejak audit perubahan data.</p>
            </div>

            <form method="POST" action="{{ route('security.policy.update') }}" class="flex flex-wrap items-center gap-2 bg-white p-3 rounded-2xl border border-gray-200 shadow-sm">
                @csrf
                <span class="text-xs font-semibold text-gray-600">Kebijakan Perangkat:</span>
                <select name="device_policy" class="text-xs rounded-xl border-gray-300 focus:ring-sapta-500 focus:border-sapta-500">
                    <option value="audit" @selected($currentPolicy === 'audit')>Audit & Blokir Daftar Hitam (Default)</option>
                    <option value="registered_only" @selected($currentPolicy === 'registered_only')>Ketat: Hanya Perangkat Disetujui</option>
                    <option value="managed_compliant_only" @selected($currentPolicy === 'managed_compliant_only')>Sangat Ketat: Perangkat Sekolah Terkelola (MDM/Entra)</option>
                </select>
                <button type="submit" class="px-3 py-1.5 bg-sapta-700 hover:bg-sapta-800 text-white text-xs font-semibold rounded-xl transition">
                    Simpan Kebijakan
                </button>
                <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $gatewayEnabled ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600' }}">
                    Identity Gateway: {{ $gatewayEnabled ? 'AKTIF' : 'NONAKTIF' }}
                </span>
            </form>
        </div>

        {{-- KPI Cards --}}
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4 mb-6">
            <div class="bg-white p-4 rounded-2xl border border-gray-100 shadow-sm">
                <p class="text-xs text-gray-500">Total Perangkat</p>
                <p class="text-2xl font-bold text-gray-800 mt-1">{{ $metrics['total_devices'] }}</p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-green-100 shadow-sm">
                <p class="text-xs text-green-600">Disetujui</p>
                <p class="text-2xl font-bold text-green-700 mt-1">{{ $metrics['approved_devices'] }}</p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-amber-100 shadow-sm">
                <p class="text-xs text-amber-600">Permintaan Verifikasi</p>
                <p class="text-2xl font-bold text-amber-700 mt-1">{{ $metrics['verification_requests'] }}</p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-red-100 shadow-sm">
                <p class="text-xs text-red-600">Perangkat Diblokir</p>
                <p class="text-2xl font-bold text-red-700 mt-1">{{ $metrics['blocked_devices'] }}</p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-blue-100 shadow-sm">
                <p class="text-xs text-blue-600">Sesi Aktif</p>
                <p class="text-2xl font-bold text-blue-700 mt-1">{{ $metrics['active_sessions'] }}</p>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-purple-100 shadow-sm">
                <p class="text-xs text-purple-600">Peringatan Terbuka</p>
                <p class="text-2xl font-bold text-purple-700 mt-1">{{ $metrics['open_alerts'] }}</p>
            </div>
        </div>

        {{-- Navigation Tabs --}}
        <div class="flex flex-wrap gap-2 mb-6 border-b border-gray-200 pb-3">
            <button type="button" @click="activeTab = 'devices'"
                :class="activeTab === 'devices' ? 'bg-sapta-800 text-white' : 'bg-white text-gray-600 hover:bg-gray-100'"
                class="px-4 py-2 rounded-xl text-xs font-semibold border border-gray-200 transition">
                Perangkat Terdaftar ({{ $metrics['total_devices'] }})
            </button>
            <button type="button" @click="activeTab = 'verifications'"
                :class="activeTab === 'verifications' ? 'bg-sapta-800 text-white' : 'bg-white text-gray-600 hover:bg-gray-100'"
                class="px-4 py-2 rounded-xl text-xs font-semibold border border-gray-200 transition">
                Permintaan Verifikasi ({{ $metrics['verification_requests'] }})
            </button>
            <button type="button" @click="activeTab = 'sessions'"
                :class="activeTab === 'sessions' ? 'bg-sapta-800 text-white' : 'bg-white text-gray-600 hover:bg-gray-100'"
                class="px-4 py-2 rounded-xl text-xs font-semibold border border-gray-200 transition">
                Sesi Aktif & Riwayat Perangkat ({{ $metrics['active_sessions'] }})
            </button>
            <button type="button" @click="activeTab = 'alerts'"
                :class="activeTab === 'alerts' ? 'bg-sapta-800 text-white' : 'bg-white text-gray-600 hover:bg-gray-100'"
                class="px-4 py-2 rounded-xl text-xs font-semibold border border-gray-200 transition">
                Aktivitas Abnormal ({{ $metrics['open_alerts'] }})
            </button>
            <button type="button" @click="activeTab = 'logins'"
                :class="activeTab === 'logins' ? 'bg-sapta-800 text-white' : 'bg-white text-gray-600 hover:bg-gray-100'"
                class="px-4 py-2 rounded-xl text-xs font-semibold border border-gray-200 transition">
                Riwayat Login
            </button>
            <button type="button" @click="activeTab = 'changes'"
                :class="activeTab === 'changes' ? 'bg-sapta-800 text-white' : 'bg-white text-gray-600 hover:bg-gray-100'"
                class="px-4 py-2 rounded-xl text-xs font-semibold border border-gray-200 transition">
                Perubahan Data
            </button>
        </div>

        {{-- TAB 1: REGISTERED DEVICES --}}
        <div x-show="activeTab === 'devices'" class="space-y-4">
            <form method="GET" action="{{ route('security.dashboard') }}" class="bg-white p-4 rounded-2xl border border-gray-100 shadow-sm flex flex-wrap items-center gap-3">
                <input type="hidden" name="tab" value="devices">
                <input type="text" name="device_search" value="{{ request('device_search') }}" placeholder="Cari nama pengguna, UID perangkat, atau ID eksternal..." class="px-3 py-2 border border-gray-200 rounded-xl text-sm flex-1 min-w-[220px]">
                <select name="device_status" class="px-3 py-2 border border-gray-200 rounded-xl text-sm">
                    <option value="">Semua Status</option>
                    <option value="APPROVED" @selected(request('device_status') === 'APPROVED')>APPROVED</option>
                    <option value="PENDING" @selected(request('device_status') === 'PENDING')>PENDING</option>
                    <option value="BLOCKED" @selected(request('device_status') === 'BLOCKED')>BLOCKED</option>
                </select>
                <button type="submit" class="px-4 py-2 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-900">Filter</button>
            </form>

            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-50 border-b border-gray-100 text-xs font-semibold text-gray-500 uppercase">
                                <th class="px-4 py-3">Device UID & Label</th>
                                <th class="px-4 py-3">Pengguna & Role</th>
                                <th class="px-4 py-3">Sumber Kepercayaan</th>
                                <th class="px-4 py-3">Status & Kepatuhan</th>
                                <th class="px-4 py-3">IP & Aktivitas Terakhir</th>
                                <th class="px-4 py-3 text-right">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm">
                            @forelse($devices as $dev)
                                <tr class="hover:bg-gray-50/50">
                                    <td class="px-4 py-3">
                                        <div class="font-mono text-xs font-bold text-sapta-700">{{ $dev->device_uid }}</div>
                                        <div class="text-xs text-gray-700">{{ $dev->device_name }}</div>
                                        @if($dev->external_device_id)
                                            <div class="text-[11px] text-indigo-600 font-mono">Ext: {{ $dev->external_device_id }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-gray-900">{{ $dev->user?->name ?? '-' }}</div>
                                        <div class="text-xs text-gray-500">{{ $dev->user?->primary_role_label ?? '-' }} ({{ $dev->user?->username }})</div>
                                    </td>
                                    <td class="px-4 py-3 text-xs text-gray-600">
                                        <span class="px-2 py-0.5 rounded bg-gray-100 font-mono">{{ $dev->trust_source }}</span>
                                    </td>
                                    <td class="px-4 py-3 space-y-1">
                                        <span class="inline-block px-2.5 py-0.5 rounded-full text-xs font-semibold
                                            {{ $dev->approval_status === 'APPROVED' ? 'bg-green-100 text-green-700' : '' }}
                                            {{ $dev->approval_status === 'PENDING' ? 'bg-amber-100 text-amber-700' : '' }}
                                            {{ $dev->approval_status === 'BLOCKED' ? 'bg-red-100 text-red-700' : '' }}">
                                            {{ $dev->approval_status }}
                                        </span>
                                        <div class="text-[11px] text-gray-500">Compliance: <strong>{{ $dev->compliance_status }}</strong></div>
                                    </td>
                                    <td class="px-4 py-3 text-xs text-gray-500">
                                        <div class="font-mono">{{ $dev->last_ip ?? '-' }}</div>
                                        <div>{{ $dev->last_seen_at?->format('d M Y H:i:s') ?? '-' }}</div>
                                    </td>
                                    <td class="px-4 py-3 text-right space-x-1 whitespace-nowrap">
                                        @if($dev->approval_status !== 'APPROVED')
                                            <form method="POST" action="{{ route('security.devices.approve', $dev) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="px-2.5 py-1 bg-green-600 hover:bg-green-700 text-white text-xs font-semibold rounded-lg">
                                                    Setujui
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('security.devices.approve', $dev) }}" class="inline">
                                                @csrf
                                                <input type="hidden" name="mark_managed" value="1">
                                                <button type="submit" class="px-2.5 py-1 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg" title="Tandai sebagai perangkat lab sekolah terkelola">
                                                    Setujui (Lab Terkelola)
                                                </button>
                                            </form>
                                        @endif
                                        @if($dev->approval_status !== 'BLOCKED')
                                            <button type="button"
                                                @click="blockDeviceUrl = '{{ route('security.devices.block', $dev) }}'; blockDeviceLabel = '{{ $dev->device_uid }}'"
                                                class="px-2.5 py-1 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-lg">
                                                Blokir
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-8 text-center text-gray-400">Belum ada perangkat terdaftar.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-4 py-3 border-t border-gray-100">
                    {{ $devices->links() }}
                </div>
            </div>
        </div>

        {{-- TAB 2: VERIFICATION REQUESTS --}}
        <div x-show="activeTab === 'verifications'" style="display: none;" class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="p-4 border-b border-gray-100">
                <h3 class="font-bold text-gray-800 text-sm">Permintaan Verifikasi Perangkat Pengguna</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-100 text-xs font-semibold text-gray-500 uppercase">
                            <th class="px-4 py-3">Waktu Pengajuan</th>
                            <th class="px-4 py-3">Pengguna</th>
                            <th class="px-4 py-3">Device UID</th>
                            <th class="px-4 py-3">Catatan Alasan Pengguna</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-sm">
                        @forelse($verificationRequests as $reqDev)
                            <tr>
                                <td class="px-4 py-3 text-xs text-gray-500">{{ $reqDev->verification_requested_at?->format('d M Y H:i') }}</td>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $reqDev->user?->name }} ({{ $reqDev->user?->primary_role_label }})</td>
                                <td class="px-4 py-3 font-mono text-xs font-bold text-sapta-700">{{ $reqDev->device_uid }}</td>
                                <td class="px-4 py-3 text-xs text-gray-700">{{ $reqDev->verification_note }}</td>
                                <td class="px-4 py-3 text-right space-x-1">
                                    <form method="POST" action="{{ route('security.devices.approve', $reqDev) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="px-3 py-1 bg-green-600 text-white text-xs font-semibold rounded-lg">Setujui</button>
                                    </form>
                                    <button type="button"
                                        @click="blockDeviceUrl = '{{ route('security.devices.block', $reqDev) }}'; blockDeviceLabel = '{{ $reqDev->device_uid }}'"
                                        class="px-3 py-1 bg-red-600 text-white text-xs font-semibold rounded-lg">Tolak & Blokir</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-8 text-center text-gray-400">Tidak ada permintaan verifikasi perangkat yang menunggu.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- TAB 3: ACTIVE SESSIONS & DEVICE HISTORY --}}
        <div x-show="activeTab === 'sessions'" style="display: none;" class="space-y-6">
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="p-4 border-b border-gray-100">
                    <h3 class="font-bold text-gray-800 text-sm">Sesi Aktif Saat Ini</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-50 border-b border-gray-100 text-xs font-semibold text-gray-500 uppercase">
                                <th class="px-4 py-3">Pengguna</th>
                                <th class="px-4 py-3">Perangkat</th>
                                <th class="px-4 py-3">IP Address</th>
                                <th class="px-4 py-3">Mulai Sesi</th>
                                <th class="px-4 py-3">Aktivitas Terakhir</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm">
                            @forelse($activeSessions as $sess)
                                <tr>
                                    <td class="px-4 py-3 font-medium text-gray-900">{{ $sess->user?->name }} ({{ $sess->user?->primary_role_label }})</td>
                                    <td class="px-4 py-3 font-mono text-xs text-sapta-700">{{ $sess->device?->device_uid ?? '-' }}</td>
                                    <td class="px-4 py-3 font-mono text-xs text-gray-500">{{ $sess->ip_address }}</td>
                                    <td class="px-4 py-3 text-xs text-gray-500">{{ $sess->started_at?->format('d M Y H:i:s') }}</td>
                                    <td class="px-4 py-3 text-xs text-gray-500">{{ $sess->last_active_at?->format('d M Y H:i:s') }}</td>
                                    <td class="px-4 py-3 text-right">
                                        <form method="POST" action="{{ route('security.sessions.revoke', $sess) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="px-3 py-1 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-lg">
                                                Cabut Sesi
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-8 text-center text-gray-400">Tidak ada sesi aktif tercatat.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="p-4 border-b border-gray-100">
                    <h3 class="font-bold text-gray-800 text-sm">Riwayat Sesi & Pencabutan Perangkat</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-50 border-b border-gray-100 text-xs font-semibold text-gray-500 uppercase">
                                <th class="px-4 py-3">Pengguna</th>
                                <th class="px-4 py-3">Perangkat</th>
                                <th class="px-4 py-3">IP Address</th>
                                <th class="px-4 py-3">Status Sesi</th>
                                <th class="px-4 py-3">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm">
                            @foreach($deviceHistory as $hist)
                                <tr>
                                    <td class="px-4 py-3 text-xs font-medium text-gray-900">{{ $hist->user?->name }}</td>
                                    <td class="px-4 py-3 font-mono text-xs text-gray-600">{{ $hist->device?->device_uid ?? '-' }}</td>
                                    <td class="px-4 py-3 font-mono text-xs text-gray-500">{{ $hist->ip_address }}</td>
                                    <td class="px-4 py-3">
                                        @if($hist->revoked_at)
                                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">DICABUT ({{ $hist->revoked_at->format('d M H:i') }})</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700">AKTIF</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-xs text-gray-500">{{ $hist->revoke_reason ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- TAB 4: ABNORMAL ACTIVITY / AUTOMATION ALERTS --}}
        <div x-show="activeTab === 'alerts'" style="display: none;" class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="p-4 border-b border-gray-100">
                <h3 class="font-bold text-gray-800 text-sm">Deteksi Aktivitas Abnormal & Otomatisasi</h3>
                <p class="text-xs text-gray-500">Peringatan multi-indikator berbasis frekuensi transaksi, volume perubahan soal, dan pembatasan laju permintaan.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-100 text-xs font-semibold text-gray-500 uppercase">
                            <th class="px-4 py-3">Waktu</th>
                            <th class="px-4 py-3">Pengguna & Perangkat</th>
                            <th class="px-4 py-3">Tipe & Tingkat</th>
                            <th class="px-4 py-3">Deskripsi & Bukti Teknis</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Tindak Lanjut</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-sm">
                        @forelse($alerts as $alert)
                            <tr>
                                <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap">{{ $alert->created_at->format('d M Y H:i:s') }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-gray-900 text-xs">{{ $alert->user?->name ?? 'Guest' }} ({{ $alert->role ?? '-' }})</div>
                                    <div class="font-mono text-[11px] text-sapta-700">{{ $alert->device?->device_uid ?? '-' }} | {{ $alert->ip_address }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-mono text-xs font-bold text-gray-800">{{ $alert->alert_type }}</div>
                                    <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[11px] font-semibold
                                        {{ $alert->severity === 'critical' || $alert->severity === 'high' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700' }}">
                                        {{ strtoupper($alert->severity) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-xs text-gray-700 max-w-md">
                                    <div class="font-semibold">{{ $alert->title }}</div>
                                    <div class="text-gray-500 mt-0.5">{{ $alert->description }}</div>
                                    @if($alert->evidence)
                                        <pre class="mt-1 p-2 bg-gray-50 rounded text-[11px] text-gray-600 overflow-x-auto">{{ json_encode($alert->evidence, JSON_UNESCAPED_SLASHES) }}</pre>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-xs font-semibold">{{ $alert->status }}</td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    @if($alert->status !== 'RESOLVED')
                                        <form method="POST" action="{{ route('security.alerts.status', $alert) }}" class="inline">
                                            @csrf
                                            <input type="hidden" name="status" value="RESOLVED">
                                            <button type="submit" class="px-2.5 py-1 bg-gray-800 hover:bg-gray-900 text-white text-xs rounded-lg">
                                                Selesaikan
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-gray-400">Belum ada peringatan aktivitas abnormal.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-gray-100">
                {{ $alerts->links() }}
            </div>
        </div>

        {{-- TAB 5: LOGIN HISTORY --}}
        <div x-show="activeTab === 'logins'" style="display: none;" class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="p-4 border-b border-gray-100">
                <h3 class="font-bold text-gray-800 text-sm">Riwayat Login & Autentikasi</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-100 text-xs font-semibold text-gray-500 uppercase">
                            <th class="px-4 py-3">Waktu</th>
                            <th class="px-4 py-3">Pengguna & Role</th>
                            <th class="px-4 py-3">Peristiwa</th>
                            <th class="px-4 py-3">Device UID</th>
                            <th class="px-4 py-3">IP Address</th>
                            <th class="px-4 py-3">Request ID</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-sm">
                        @forelse($loginHistory as $loginLog)
                            <tr>
                                <td class="px-4 py-3 text-xs text-gray-500">{{ $loginLog->created_at->format('Y-m-d H:i:s') }}</td>
                                <td class="px-4 py-3 text-xs font-medium text-gray-900">{{ $loginLog->user?->name ?? '-' }} ({{ $loginLog->role ?? '-' }})</td>
                                <td class="px-4 py-3 font-mono text-xs font-bold text-sapta-700">{{ $loginLog->action }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-gray-600">{{ $loginLog->device_uid ?? '-' }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-gray-500">{{ $loginLog->ip_address ?? '-' }}</td>
                                <td class="px-4 py-3 font-mono text-[11px] text-gray-400">{{ $loginLog->request_id ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-gray-400">Belum ada riwayat login.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- TAB 6: DATA CHANGES --}}
        <div x-show="activeTab === 'changes'" style="display: none;" class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="p-4 border-b border-gray-100 flex justify-between items-center">
                <h3 class="font-bold text-gray-800 text-sm">Perubahan Data Terbaru</h3>
                <a href="{{ route('audit-logs.index') }}" class="text-xs font-semibold text-sapta-600 hover:underline">Lihat Semua Audit Log &rarr;</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-100 text-xs font-semibold text-gray-500 uppercase">
                            <th class="px-4 py-3">Waktu</th>
                            <th class="px-4 py-3">Aktor & Perangkat</th>
                            <th class="px-4 py-3">Aksi & Endpoint</th>
                            <th class="px-4 py-3">Target</th>
                            <th class="px-4 py-3">Request ID</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-sm">
                        @forelse($recentDataChanges as $chg)
                            <tr>
                                <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap">{{ $chg->created_at->format('Y-m-d H:i:s') }}</td>
                                <td class="px-4 py-3 text-xs">
                                    <div class="font-medium text-gray-900">{{ $chg->user?->name ?? 'System' }} ({{ $chg->role ?? '-' }})</div>
                                    <div class="font-mono text-[11px] text-gray-500">{{ $chg->device_uid ?? '-' }}</div>
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    <div class="font-mono font-bold text-sapta-700">{{ $chg->action }}</div>
                                    <div class="font-mono text-[11px] text-gray-400">{{ $chg->http_method }} {{ $chg->endpoint }}</div>
                                </td>
                                <td class="px-4 py-3 text-xs text-gray-600">{{ class_basename($chg->auditable_type) }} #{{ $chg->auditable_id }}</td>
                                <td class="px-4 py-3 font-mono text-[11px] text-gray-400">{{ $chg->request_id ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-8 text-center text-gray-400">Belum ada perubahan data tercatat.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Block Device Modal --}}
        <div x-show="blockDeviceUrl !== ''" style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4">
            <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-6" @click.away="blockDeviceUrl = ''">
                <h3 class="text-base font-bold text-gray-900">Blokir Perangkat <span class="font-mono text-red-600" x-text="blockDeviceLabel"></span>?</h3>
                <p class="text-xs text-gray-500 mt-1">Seluruh sesi aktif pada perangkat ini akan langsung dihentikan dan perangkat tidak dapat digunakan kembali.</p>
                <form method="POST" :action="blockDeviceUrl" class="mt-4 space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Alasan Pemblokiran</label>
                        <input type="text" name="reason" required maxlength="500" placeholder="Contoh: Perangkat tidak sah / aktivitas otomatisasi terlarang" class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm">
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="blockDeviceUrl = ''" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-xl">Batal</button>
                        <button type="submit" class="px-4 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-xl">Blokir Permanen</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
