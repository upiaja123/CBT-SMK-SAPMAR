<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap justify-between items-center gap-2">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Monitoring Ujian: ') }} {{ $exam->title }}
            </h2>
        </div>
    </x-slot>

    {{-- SINGLE unified Alpine root so table buttons, connection indicator, refresh button, and all modals share state --}}
    <div class="py-6" x-data="monitoringDashboard()">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">

            {{-- Top Status & Action Bar --}}
            <div class="bg-white p-4 rounded-2xl border border-gray-100 shadow-sm flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-3">
                    <div class="inline-flex items-center gap-2 bg-amber-50 border border-amber-200 text-amber-800 px-4 py-2 rounded-xl text-sm font-medium">
                        <span>Token Ujian:</span>
                        <span class="font-mono font-bold tracking-widest text-base text-amber-900">{{ $exam->token }}</span>
                    </div>

                    {{-- Live Connection / Auto-Sync Status Indicator --}}
                    <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-semibold border"
                         :class="{
                             'bg-green-50 text-green-800 border-green-200': syncMode === 'websocket' || syncMode === 'polling',
                             'bg-red-50 text-red-700 border-red-200': syncMode === 'offline',
                             'bg-gray-100 text-gray-600 border-gray-200': syncMode === 'connecting'
                         }">
                        <span class="w-2.5 h-2.5 rounded-full"
                              :class="{
                                  'bg-green-500 animate-pulse': syncMode === 'websocket' || syncMode === 'polling',
                                  'bg-red-500': syncMode === 'offline',
                                  'bg-gray-400': syncMode === 'connecting'
                              }"></span>
                        <span x-text="connectionStatusLabel">Menghubungkan...</span>
                        <span x-show="lastUpdatedText" class="text-[11px] font-normal opacity-80" x-text="'(' + lastUpdatedText + ')'"></span>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2.5">
                    @if(!auth()->user()->hasRole('proktor'))
                        <a href="{{ route('prints.attendance', $exam) }}" target="_blank" class="bg-indigo-50 hover:bg-indigo-100 text-indigo-700 px-4 py-2 rounded-xl shadow-sm text-sm font-medium flex items-center gap-2 border border-indigo-200 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                            Cetak Daftar Hadir
                        </a>
                        <a href="{{ route('prints.berita-acara', $exam) }}" target="_blank" class="bg-sapta-50 hover:bg-sapta-100 text-sapta-700 px-4 py-2 rounded-xl shadow-sm text-sm font-medium flex items-center gap-2 border border-sapta-200 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            Cetak Berita Acara
                        </a>
                    @endif
                    <button type="button" @click="fetchData(true)" :disabled="refreshing"
                        class="bg-gray-800 hover:bg-gray-900 disabled:opacity-60 text-white px-4 py-2 rounded-xl shadow-sm text-sm font-medium flex items-center gap-2 transition">
                        <svg class="w-4 h-4" :class="{'animate-spin': refreshing}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                        <span x-text="refreshing ? 'Memperbarui...' : 'Refresh'">Refresh</span>
                    </button>
                </div>
            </div>

            {{-- Action Feedback Toast --}}
            <div x-show="feedbackMessage !== ''" x-transition style="display: none;"
                 class="p-3.5 rounded-xl border text-sm font-medium flex items-center justify-between"
                 :class="feedbackType === 'error' ? 'bg-red-50 border-red-200 text-red-700' : 'bg-green-50 border-green-200 text-green-800'">
                <span x-text="feedbackMessage"></span>
                <button type="button" @click="feedbackMessage = ''" class="text-xs underline ml-4">Tutup</button>
            </div>

            {{-- Summary Counters --}}
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div class="bg-white p-4 rounded-2xl border border-gray-100 shadow-sm">
                    <div class="text-xs text-gray-500">Total Peserta Masuk</div>
                    <div class="text-2xl font-bold text-gray-900 mt-0.5" x-text="attempts.length">0</div>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-blue-100 shadow-sm">
                    <div class="text-xs text-blue-600">Sedang Mengerjakan</div>
                    <div class="text-2xl font-bold text-blue-700 mt-0.5" x-text="attempts.filter(a => a.status === 'IN_PROGRESS' && !a.is_locked).length">0</div>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-amber-100 shadow-sm">
                    <div class="text-xs text-amber-600">Terkunci</div>
                    <div class="text-2xl font-bold text-amber-700 mt-0.5" x-text="attempts.filter(a => a.status === 'IN_PROGRESS' && a.is_locked).length">0</div>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-green-100 shadow-sm">
                    <div class="text-xs text-green-600">Telah Mengumpulkan</div>
                    <div class="text-2xl font-bold text-green-700 mt-0.5" x-text="attempts.filter(a => a.status === 'SUBMITTED' || a.status === 'AUTO_SUBMITTED').length">0</div>
                </div>
            </div>

            {{-- Participant Filter Bar --}}
            <div class="bg-white p-4 rounded-2xl border border-gray-100 shadow-sm flex flex-col sm:flex-row gap-3">
                <input type="text" x-model="filterText" placeholder="Cari nama siswa atau NIS..." class="flex-1 text-sm border-gray-300 rounded-xl">
                <select x-model="filterStatus" class="text-sm border-gray-300 rounded-xl">
                    <option value="">Semua Status</option>
                    <option value="working">Sedang Mengerjakan</option>
                    <option value="locked">Terkunci</option>
                    <option value="alert">Ada Peringatan</option>
                    <option value="done">Telah Mengumpulkan</option>
                </select>
                <div class="text-xs text-gray-500 self-center">Menampilkan <strong x-text="filteredAttempts.length"></strong> dari <span x-text="attempts.length"></span> peserta</div>
            </div>

            {{-- Participant Table & Mobile Cards --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-2xl border border-gray-100">
                <div class="p-6 text-gray-900 overflow-x-auto">

                    <template x-if="loading">
                        <div class="text-center py-8 text-gray-500">Memuat data peserta ujian...</div>
                    </template>

                    <template x-if="!loading && attempts.length === 0">
                        <div class="text-center py-8 text-gray-500">Belum ada peserta yang memulai sesi ujian ini.</div>
                    </template>

                    <!-- Desktop Table -->
                    <table class="min-w-full divide-y divide-gray-200 hidden md:table" x-show="!loading && attempts.length > 0">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Peserta</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Status Sesi</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Koneksi</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Batas Waktu & Aktivitas</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Integritas</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Aksi Kontrol</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <template x-for="attempt in filteredAttempts" :key="attempt.id">
                                <tr class="hover:bg-gray-50/50">
                                    <td class="px-5 py-4 whitespace-nowrap">
                                        <div class="text-sm font-semibold text-gray-900" x-text="attempt.student_name"></div>
                                        <div class="text-xs text-gray-500" x-text="attempt.student_class || '-'"></div>
                                    </td>
                                    <td class="px-5 py-4 whitespace-nowrap">
                                        <span class="px-2.5 py-1 inline-flex text-xs leading-5 font-semibold rounded-full"
                                              :class="getStatusBadgeClass(attempt)"
                                              x-text="formatStatus(attempt)">
                                        </span>
                                        <div x-show="attempt.is_locked && attempt.lock_reason" class="text-[11px] text-red-600 mt-1 max-w-[180px] truncate" :title="attempt.lock_reason" x-text="attempt.lock_reason"></div>
                                    </td>
                                    <td class="px-5 py-4 whitespace-nowrap">
                                        <span class="px-2.5 py-0.5 inline-flex text-xs leading-5 font-semibold rounded-full"
                                              :class="getConnectionColor(attempt.computed_connection, attempt.status)"
                                              x-text="attempt.status === 'SUBMITTED' || attempt.status === 'AUTO_SUBMITTED' ? 'SELESAI' : attempt.computed_connection">
                                        </span>
                                    </td>
                                    <td class="px-5 py-4 whitespace-nowrap text-xs text-gray-600">
                                        <div>Batas: <strong x-text="formatDate(attempt.deadline_at)"></strong></div>
                                        <div class="text-gray-400 mt-0.5">Aktif: <span x-text="formatDate(attempt.last_seen_at)"></span></div>
                                    </td>
                                    <td class="px-5 py-4 whitespace-nowrap text-sm text-gray-500">
                                        <div class="font-bold text-red-600" x-show="attempt.integrity_event_count > 0">
                                            <span x-text="attempt.integrity_event_count"></span> peringatan
                                        </div>
                                        <div class="text-xs text-gray-400" x-show="attempt.integrity_event_count === 0">Bersih</div>
                                        <div class="text-xs mt-0.5 text-gray-600" x-show="attempt.last_integrity_event" x-text="translateEvent(attempt.last_integrity_event?.event_type)"></div>
                                    </td>
                                    <td class="px-5 py-4 whitespace-nowrap text-sm font-medium">
                                        @can('control', $exam)
                                            <template x-if="attempt.status === 'IN_PROGRESS'">
                                                <div class="flex flex-wrap gap-1.5">
                                                    <button type="button" @click="openExtraTimeModal(attempt)"
                                                        class="inline-flex items-center justify-center px-2.5 py-1 text-xs font-semibold rounded-lg text-white bg-blue-600 hover:bg-blue-700 shadow-sm transition">
                                                        + Waktu
                                                    </button>
                                                    <template x-if="!attempt.is_locked">
                                                        <button type="button" @click="openLockModal(attempt)"
                                                            class="inline-flex items-center justify-center px-2.5 py-1 text-xs font-semibold rounded-lg text-white bg-amber-500 hover:bg-amber-600 shadow-sm transition">
                                                            Kunci
                                                        </button>
                                                    </template>
                                                    <template x-if="attempt.is_locked">
                                                        <button type="button" @click="unlockAttempt(attempt)"
                                                            class="inline-flex items-center justify-center px-2.5 py-1 text-xs font-semibold rounded-lg text-white bg-green-600 hover:bg-green-700 shadow-sm transition">
                                                            Buka Kunci
                                                        </button>
                                                    </template>
                                                    <button type="button" @click="openForceSubmitModal(attempt)"
                                                        class="inline-flex items-center justify-center px-2.5 py-1 text-xs font-semibold rounded-lg text-white bg-red-600 hover:bg-red-700 shadow-sm transition">
                                                        Submit
                                                    </button>
                                                </div>
                                            </template>
                                        @endcan
                                        <div class="mt-1.5" x-show="attempt.integrity_event_count > 0 || attempt.is_locked || attempt.status === 'SUBMITTED' || attempt.status === 'AUTO_SUBMITTED'">
                                            <a :href="`/exams/${examId}/attempts/${attempt.id}/review`" class="text-indigo-700 hover:bg-indigo-100 text-xs bg-indigo-50 border border-indigo-200 px-2.5 py-1 rounded-lg inline-block font-medium transition">
                                                Review Integritas
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>

                    <!-- Mobile Cards -->
                    <div class="md:hidden space-y-4" x-show="!loading && attempts.length > 0">
                        <template x-for="attempt in filteredAttempts" :key="attempt.id">
                            <div class="bg-white border border-gray-200 rounded-xl p-4 shadow-sm space-y-2">
                                <div class="flex justify-between items-start">
                                    <div>
                                        <div class="font-bold text-gray-900" x-text="attempt.student_name"></div>
                                        <div class="text-xs text-gray-500" x-text="attempt.student_class || '-'"></div>
                                        <span class="mt-1 px-2 py-0.5 inline-flex text-xs font-semibold rounded-full"
                                              :class="getStatusBadgeClass(attempt)"
                                              x-text="formatStatus(attempt)"></span>
                                    </div>
                                    <span class="px-2 py-0.5 inline-flex text-xs font-semibold rounded-full"
                                          :class="getConnectionColor(attempt.computed_connection, attempt.status)"
                                          x-text="attempt.status === 'SUBMITTED' || attempt.status === 'AUTO_SUBMITTED' ? 'SELESAI' : attempt.computed_connection">
                                    </span>
                                </div>
                                <div class="text-xs text-gray-600">Batas Waktu: <strong x-text="formatDate(attempt.deadline_at)"></strong> | Terakhir Aktif: <span x-text="formatDate(attempt.last_seen_at)"></span></div>

                                <div class="bg-red-50 p-2 rounded-lg text-xs" x-show="attempt.integrity_event_count > 0">
                                    <div class="font-bold text-red-600"><span x-text="attempt.integrity_event_count"></span> peringatan integritas</div>
                                    <div class="text-red-500 mt-0.5" x-text="translateEvent(attempt.last_integrity_event?.event_type)"></div>
                                </div>

                                @can('control', $exam)
                                    <template x-if="attempt.status === 'IN_PROGRESS'">
                                        <div class="pt-2 flex flex-wrap gap-2">
                                            <button type="button" @click="openExtraTimeModal(attempt)" class="text-white bg-blue-600 hover:bg-blue-700 px-3 py-1.5 rounded-lg text-xs font-semibold">+ Waktu</button>
                                            <template x-if="!attempt.is_locked">
                                                <button type="button" @click="openLockModal(attempt)" class="text-white bg-amber-500 hover:bg-amber-600 px-3 py-1.5 rounded-lg text-xs font-semibold">Kunci</button>
                                            </template>
                                            <template x-if="attempt.is_locked">
                                                <button type="button" @click="unlockAttempt(attempt)" class="text-white bg-green-600 hover:bg-green-700 px-3 py-1.5 rounded-lg text-xs font-semibold">Buka Kunci</button>
                                            </template>
                                            <button type="button" @click="openForceSubmitModal(attempt)" class="text-white bg-red-600 hover:bg-red-700 px-3 py-1.5 rounded-lg text-xs font-semibold">Submit</button>
                                        </div>
                                    </template>
                                @endcan

                                <div class="pt-1" x-show="attempt.integrity_event_count > 0 || attempt.is_locked || attempt.status === 'SUBMITTED' || attempt.status === 'AUTO_SUBMITTED'">
                                    <a :href="`/exams/${examId}/attempts/${attempt.id}/review`" class="text-indigo-700 bg-indigo-50 border border-indigo-200 px-3 py-1.5 rounded-lg text-xs font-medium inline-block">
                                        Review Integritas
                                    </a>
                                </div>
                            </div>
                        </template>
                    </div>

                </div>
            </div>
        </div>

        <!-- Extra Time Modal (Inside SAME x-data scope!) -->
        <div x-show="modals.extraTime.show" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 p-4" style="display: none;">
            <div class="bg-white rounded-2xl shadow-xl max-w-md w-full overflow-hidden" @click.away="!submitting && (modals.extraTime.show = false)">
                <div class="p-6">
                    <h3 class="text-lg font-bold text-gray-900 mb-1">Tambah Waktu Ujian</h3>
                    <p class="text-sm text-gray-500 mb-4">Tambahkan perpanjangan waktu untuk peserta <strong class="text-gray-800" x-text="modals.extraTime.attempt?.student_name"></strong>.</p>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1">Durasi Tambahan (1 - 120 Menit)</label>
                        <input type="number" min="1" max="120" x-model="modals.extraTime.minutes"
                               class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:ring-blue-500 focus:border-blue-500">
                    </div>
                </div>
                <div class="bg-gray-50 px-6 py-3.5 flex justify-end gap-2">
                    <button type="button" @click="modals.extraTime.show = false" :disabled="submitting"
                            class="px-4 py-2 rounded-xl border border-gray-300 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="button" @click="submitExtraTime()" :disabled="submitting"
                            class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-sm font-semibold text-white disabled:opacity-50">
                        <span x-text="submitting ? 'Menyimpan...' : 'Simpan Tambahan Waktu'"></span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Lock Modal (Inside SAME x-data scope!) -->
        <div x-show="modals.lock.show" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 p-4" style="display: none;">
            <div class="bg-white rounded-2xl shadow-xl max-w-md w-full overflow-hidden" @click.away="!submitting && (modals.lock.show = false)">
                <div class="p-6">
                    <h3 class="text-lg font-bold text-gray-900 mb-1">Kunci Sesi Ujian</h3>
                    <p class="text-sm text-gray-500 mb-4">Peserta <strong class="text-gray-800" x-text="modals.lock.attempt?.student_name"></strong> tidak akan bisa menjawab soal selama sesi dikunci.</p>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1">Alasan Penguncian (Opsional)</label>
                        <input type="text" x-model="modals.lock.reason" maxlength="500" placeholder="Contoh: Terindikasi membuka tab lain..."
                               class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500">
                    </div>
                </div>
                <div class="bg-gray-50 px-6 py-3.5 flex justify-end gap-2">
                    <button type="button" @click="modals.lock.show = false" :disabled="submitting"
                            class="px-4 py-2 rounded-xl border border-gray-300 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="button" @click="submitLock()" :disabled="submitting"
                            class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-sm font-semibold text-white disabled:opacity-50">
                        <span x-text="submitting ? 'Mengunci...' : 'Kunci Sekarang'"></span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Force Submit Modal (Inside SAME x-data scope!) -->
        <div x-show="modals.forceSubmit.show" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 p-4" style="display: none;">
            <div class="bg-white rounded-2xl shadow-xl max-w-md w-full overflow-hidden" @click.away="!submitting && (modals.forceSubmit.show = false)">
                <div class="p-6">
                    <div class="flex items-start gap-3">
                        <div class="flex-shrink-0 w-10 h-10 rounded-full bg-red-100 flex items-center justify-center text-red-600">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-gray-900">Paksa Kumpulkan Ujian</h3>
                            <p class="text-sm text-gray-500 mt-1">
                                Yakin ingin menghentikan dan mengumpulkan paksa ujian <strong class="text-gray-800" x-text="modals.forceSubmit.attempt?.student_name"></strong>? Seluruh jawaban yang sudah tersimpan akan langsung dinilai.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="bg-gray-50 px-6 py-3.5 flex justify-end gap-2">
                    <button type="button" @click="modals.forceSubmit.show = false" :disabled="submitting"
                            class="px-4 py-2 rounded-xl border border-gray-300 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="button" @click="submitForceSubmit()" :disabled="submitting"
                            class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-sm font-semibold text-white disabled:opacity-50">
                        <span x-text="submitting ? 'Memproses...' : 'Ya, Paksa Kumpulkan'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        function monitoringDashboard() {
            return {
                attempts: [],
                filterText: '',
                filterStatus: '',
                get filteredAttempts() {
                    const q = this.filterText.trim().toLowerCase();
                    return this.attempts.filter(a => {
                        if (q && !((a.student_name || '').toLowerCase().includes(q) || String(a.student_nis || '').includes(q))) return false;
                        const done = a.status === 'SUBMITTED' || a.status === 'AUTO_SUBMITTED';
                        switch (this.filterStatus) {
                            case 'working': return a.status === 'IN_PROGRESS' && !a.is_locked;
                            case 'locked': return a.status === 'IN_PROGRESS' && a.is_locked;
                            case 'alert': return a.integrity_event_count > 0;
                            case 'done': return done;
                            default: return true;
                        }
                    });
                },
                loading: true,
                refreshing: false,
                submitting: false,
                examId: {{ $exam->id }},
                syncMode: 'connecting', // 'websocket' | 'polling' | 'offline' | 'connecting'
                connectionStatusLabel: 'Menghubungkan...',
                lastUpdatedText: '',
                feedbackMessage: '',
                feedbackType: 'success',
                serverOffsetMs: 0,
                modals: {
                    extraTime: { show: false, attempt: null, minutes: 15 },
                    lock: { show: false, attempt: null, reason: '' },
                    forceSubmit: { show: false, attempt: null }
                },

                init() {
                    this.fetchData(false);
                    this.setupRealtime();

                    // Re-evaluate connection badges every 5 seconds
                    setInterval(() => {
                        this.recomputeConnections();
                    }, 5000);

                    // Reliable auto-sync polling every 5 seconds whenever WebSocket is not connected
                    setInterval(() => {
                        if (this.syncMode !== 'websocket' && !this.refreshing && !this.submitting) {
                            this.fetchData(false);
                        }
                    }, 5000);
                },

                showFeedback(message, type = 'success') {
                    this.feedbackMessage = message;
                    this.feedbackType = type;
                    setTimeout(() => {
                        if (this.feedbackMessage === message) {
                            this.feedbackMessage = '';
                        }
                    }, 4500);
                },

                async fetchData(isManual = false) {
                    if (isManual) {
                        this.refreshing = true;
                    }
                    try {
                        const response = await fetch(`/exams/${this.examId}/monitoring?_t=${Date.now()}`, {
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            cache: 'no-store'
                        });

                        if (!response.ok) {
                            throw new Error(`HTTP ${response.status}`);
                        }

                        const data = await response.json();
                        if (data.server_now) {
                            this.serverOffsetMs = new Date(data.server_now).getTime() - Date.now();
                        }

                        this.attempts = (data.attempts || []).map(att => this.processAttempt(att));
                        this.recomputeConnections();
                        this.loading = false;

                        const nowStr = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
                        this.lastUpdatedText = `Update: ${nowStr}`;

                        if (this.syncMode !== 'websocket') {
                            this.syncMode = 'polling';
                            this.connectionStatusLabel = 'Sinkronisasi Otomatis Aktif';
                        }

                        if (isManual) {
                            this.showFeedback('Data monitoring berhasil diperbarui.', 'success');
                        }
                    } catch (e) {
                        console.error('Failed to fetch monitoring data', e);
                        this.loading = false;
                        if (this.syncMode !== 'websocket') {
                            this.syncMode = 'offline';
                            this.connectionStatusLabel = 'Gagal Terhubung ke Server';
                        }
                        if (isManual) {
                            this.showFeedback('Gagal memuat ulang data monitoring. Periksa koneksi jaringan Anda.', 'error');
                        }
                    } finally {
                        if (isManual) {
                            this.refreshing = false;
                        }
                    }
                },

                processAttempt(attempt) {
                    attempt.computed_connection = attempt.connection_status || 'UNKNOWN';
                    return attempt;
                },

                recomputeConnections() {
                    const approxServerNow = Date.now() + this.serverOffsetMs;
                    this.attempts.forEach(attempt => {
                        if (attempt.status === 'SUBMITTED' || attempt.status === 'AUTO_SUBMITTED') {
                            attempt.computed_connection = 'SELESAI';
                            return;
                        }
                        if (attempt.last_seen_at) {
                            const lastSeen = new Date(attempt.last_seen_at).getTime();
                            const diffSeconds = (approxServerNow - lastSeen) / 1000;
                            attempt.computed_connection = diffSeconds > 35 ? 'OFFLINE' : 'ONLINE';
                        } else {
                            attempt.computed_connection = 'UNKNOWN';
                        }
                    });
                },

                setupRealtime() {
                    if (typeof window.Echo === 'undefined' || !window.Echo?.connector?.pusher) {
                        // WebSocket client (Echo/Reverb) is not enabled; rely cleanly on 5s HTTP Auto-Sync
                        if (this.syncMode === 'connecting') {
                            this.syncMode = 'polling';
                            this.connectionStatusLabel = 'Sinkronisasi Otomatis Aktif';
                        }
                        return;
                    }

                    window.Echo.connector.pusher.connection.bind('state_change', (states) => {
                        if (states.current === 'connected') {
                            this.syncMode = 'websocket';
                            this.connectionStatusLabel = 'Realtime WebSocket Terhubung';
                        } else {
                            this.syncMode = 'polling';
                            this.connectionStatusLabel = 'Sinkronisasi Otomatis Aktif';
                        }
                    });

                    window.Echo.private(`exam.${this.examId}.monitoring`)
                        .listen('ExamAttemptPresenceUpdated', (e) => {
                            const index = this.attempts.findIndex(a => a.id === e.attempt_id);
                            if (index !== -1) {
                                this.attempts[index].last_seen_at = e.last_seen_at;
                                this.attempts[index].status = e.status;
                                this.attempts[index].computed_connection = e.connection_status;
                                this.recomputeConnections();
                            } else {
                                this.fetchData(false);
                            }
                        })
                        .listen('IntegrityEventRecorded', (e) => {
                            const index = this.attempts.findIndex(a => a.id === e.attempt_id);
                            if (index !== -1) {
                                this.attempts[index].integrity_event_count++;
                                this.attempts[index].last_integrity_event = {
                                    event_type: e.event_type,
                                    occurred_at: e.occurred_at
                                };
                            }
                        })
                        .listen('attempt.control.updated', (e) => {
                            const index = this.attempts.findIndex(a => a.id === e.attempt_id);
                            if (index !== -1) {
                                this.attempts[index].status = e.status;
                                this.attempts[index].is_locked = e.is_locked;
                                this.attempts[index].deadline_at = e.deadline_at;
                            }
                        });
                },

                getConnectionColor(status, attemptStatus) {
                    if (attemptStatus === 'SUBMITTED' || attemptStatus === 'AUTO_SUBMITTED') {
                        return 'bg-gray-100 text-gray-700';
                    }
                    if (status === 'ONLINE') return 'bg-green-100 text-green-800';
                    if (status === 'OFFLINE') return 'bg-red-100 text-red-800';
                    return 'bg-gray-100 text-gray-600';
                },

                getStatusBadgeClass(attempt) {
                    if (attempt.status === 'SUBMITTED') return 'bg-green-100 text-green-800';
                    if (attempt.status === 'AUTO_SUBMITTED') return 'bg-emerald-100 text-emerald-800';
                    if (attempt.is_locked) return 'bg-red-100 text-red-800';
                    if (attempt.status === 'IN_PROGRESS') return 'bg-blue-100 text-blue-800';
                    return 'bg-gray-100 text-gray-700';
                },

                formatStatus(attempt) {
                    if (attempt.status === 'IN_PROGRESS' && attempt.is_locked) {
                        return 'Terkunci';
                    }
                    const map = {
                        'NOT_STARTED': 'Belum Mulai',
                        'IN_PROGRESS': 'Mengerjakan',
                        'SUBMITTED': 'Selesai (Manual)',
                        'AUTO_SUBMITTED': 'Selesai (Otomatis)'
                    };
                    return map[attempt.status] || attempt.status;
                },

                formatDate(isoString) {
                    if (!isoString) return '-';
                    const d = new Date(isoString);
                    return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
                },

                translateEvent(type) {
                    if (!type) return '-';
                    const map = {
                        'TAB_HIDDEN': 'Tab disembunyikan',
                        'TAB_VISIBLE': 'Tab dibuka kembali',
                        'WINDOW_BLUR': 'Perubahan fokus window',
                        'WINDOW_FOCUS': 'Fokus window kembali',
                        'FULLSCREEN_EXIT': 'Keluar dari fullscreen',
                        'FULLSCREEN_ENTER': 'Masuk ke fullscreen',
                        'NETWORK_OFFLINE': 'Koneksi internet terputus',
                        'NETWORK_ONLINE': 'Koneksi internet tersambung'
                    };
                    return map[type] || type;
                },

                openExtraTimeModal(attempt) {
                    this.modals.extraTime.attempt = attempt;
                    this.modals.extraTime.minutes = 15;
                    this.modals.extraTime.show = true;
                },

                openLockModal(attempt) {
                    this.modals.lock.attempt = attempt;
                    this.modals.lock.reason = '';
                    this.modals.lock.show = true;
                },

                openForceSubmitModal(attempt) {
                    this.modals.forceSubmit.attempt = attempt;
                    this.modals.forceSubmit.show = true;
                },

                async submitExtraTime() {
                    const target = this.modals.extraTime.attempt;
                    if (!target) return;
                    const mins = parseInt(this.modals.extraTime.minutes, 10);
                    if (!mins || mins < 1 || mins > 120) {
                        this.showFeedback('Durasi tambahan waktu harus antara 1 hingga 120 menit.', 'error');
                        return;
                    }

                    this.submitting = true;
                    try {
                        const res = await this.postAction(target.id, 'extra-time', { minutes: mins });
                        if (res.ok) {
                            this.modals.extraTime.show = false;
                            await this.fetchData(false);
                            this.showFeedback(res.data?.message || `Waktu peserta berhasil ditambah +${mins} menit.`, 'success');
                        }
                    } finally {
                        this.submitting = false;
                    }
                },

                async submitLock() {
                    const target = this.modals.lock.attempt;
                    if (!target) return;

                    this.submitting = true;
                    try {
                        const res = await this.postAction(target.id, 'lock', { reason: this.modals.lock.reason });
                        if (res.ok) {
                            this.modals.lock.show = false;
                            await this.fetchData(false);
                            this.showFeedback(res.data?.message || 'Sesi peserta berhasil dikunci.', 'success');
                        }
                    } finally {
                        this.submitting = false;
                    }
                },

                async unlockAttempt(attempt) {
                    if (!confirm(`Buka kunci sesi ujian untuk ${attempt.student_name}?`)) return;
                    this.submitting = true;
                    try {
                        const res = await this.postAction(attempt.id, 'unlock');
                        if (res.ok) {
                            await this.fetchData(false);
                            this.showFeedback(res.data?.message || 'Kunci sesi peserta berhasil dibuka.', 'success');
                        }
                    } finally {
                        this.submitting = false;
                    }
                },

                async submitForceSubmit() {
                    const target = this.modals.forceSubmit.attempt;
                    if (!target) return;

                    this.submitting = true;
                    try {
                        const res = await this.postAction(target.id, 'force-submit');
                        if (res.ok) {
                            this.modals.forceSubmit.show = false;
                            await this.fetchData(false);
                            this.showFeedback(res.data?.message || 'Ujian peserta berhasil dikumpulkan paksa.', 'success');
                        }
                    } finally {
                        this.submitting = false;
                    }
                },

                async postAction(attemptId, action, data = {}) {
                    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
                    try {
                        const res = await fetch(`/exams/${this.examId}/attempts/${attemptId}/${action}`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': token
                            },
                            body: JSON.stringify(data)
                        });

                        const result = await res.json().catch(() => ({}));
                        if (!res.ok) {
                            this.showFeedback(result.message || `Gagal menjalankan aksi (${res.status}).`, 'error');
                            return { ok: false, data: result };
                        }

                        return { ok: true, data: result };
                    } catch (e) {
                        console.error(e);
                        this.showFeedback('Terjadi kesalahan jaringan saat menghubungi server.', 'error');
                        return { ok: false, data: null };
                    }
                }
            };
        }
    </script>
    @endpush
</x-app-layout>
