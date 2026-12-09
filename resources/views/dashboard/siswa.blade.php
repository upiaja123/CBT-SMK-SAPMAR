<x-app-layout>
    <x-slot name="title">
        Dashboard Ujian Siswa
    </x-slot>

    @php
        $ongoingExams = $stats['ongoing_exams'] ?? collect();
        $historyExams = $stats['history_exams'] ?? collect();
        $defaultTab = (request('tab') === 'riwayat' || ($ongoingExams->isEmpty() && $historyExams->isNotEmpty())) ? 'riwayat' : 'berlangsung';
    @endphp

    @if(session('error'))
        <div class="mb-6 p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl text-sm flex items-center gap-3 shadow-sm">
            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            {{ session('error') }}
        </div>
    @endif

    <div class="bg-gradient-to-r from-sapta-700 to-sapta-600 rounded-2xl p-6 md:p-8 text-white shadow-lg mb-8 relative overflow-hidden">
        <div class="relative z-10">
            <h2 class="text-2xl font-bold mb-2">Selamat Datang, {{ auth()->user()->name }}!</h2>
            <p class="text-sapta-100 mb-6">NISN: {{ auth()->user()->student?->nisn ?? '-' }} | Kelas: {{ auth()->user()->student?->schoolClass?->name ?? 'Belum ada kelas' }}</p>
            
            <div class="flex flex-wrap gap-4">
                <div class="bg-white/20 backdrop-blur-sm px-4 py-2 rounded-xl flex items-center gap-3">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <div>
                        <p class="text-xs text-sapta-100">Ujian Tersedia</p>
                        <p class="font-bold">{{ $ongoingExams->count() }}</p>
                    </div>
                </div>
                <div class="bg-white/20 backdrop-blur-sm px-4 py-2 rounded-xl flex items-center gap-3">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <div>
                        <p class="text-xs text-sapta-100">Ujian Selesai</p>
                        <p class="font-bold">{{ $stats['completed_exams'] }}</p>
                    </div>
                </div>
            </div>
        </div>
        <svg class="absolute right-0 bottom-0 text-white/10 w-64 h-64 transform translate-x-16 translate-y-16" fill="currentColor" viewBox="0 0 24 24"><path d="M12 14l9-5-9-5-9 5 9 5z"/><path d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5zm0 0v6"/></svg>
    </div>

    <!-- Pemisah Tab: Daftar Ujian Berlangsung vs Riwayat Ujian -->
    <div x-data="{ tab: '{{ $defaultTab }}', search: '', typeFilter: '' }" class="space-y-4">

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-gray-200 pb-3">
            <div class="flex flex-wrap items-center gap-2">
                <button type="button"
                        @click="tab = 'berlangsung'"
                        :class="tab === 'berlangsung' ? 'bg-sapta-900 text-white shadow-xs' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50'"
                        class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold flex items-center gap-2 transition">
                    <span>Daftar Ujian Berlangsung</span>
                    <span class="px-2 py-0.5 rounded-full text-xs"
                          :class="tab === 'berlangsung' ? 'bg-white/20 text-white' : 'bg-sapta-100 text-sapta-800'">
                        {{ $ongoingExams->count() }}
                    </span>
                </button>

                <button type="button"
                        @click="tab = 'riwayat'"
                        :class="tab === 'riwayat' ? 'bg-gray-800 text-white shadow-xs' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50'"
                        class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold flex items-center gap-2 transition">
                    <span>Riwayat Ujian Selesai</span>
                    <span class="px-2 py-0.5 rounded-full text-xs"
                          :class="tab === 'riwayat' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-700'">
                        {{ $historyExams->count() }}
                    </span>
                </button>
            </div>

            <div class="flex items-center gap-2">
                <input type="text" x-model="search" placeholder="Cari ujian / mapel..."
                       class="text-xs sm:text-sm border-gray-300 rounded-xl focus:ring-sapta-500 focus:border-sapta-500 w-full sm:w-48">
                <select x-model="typeFilter" class="text-xs sm:text-sm border-gray-300 rounded-xl focus:ring-sapta-500 focus:border-sapta-500">
                    <option value="">Semua</option>
                    <option value="ASAS">ASAS</option>
                    <option value="ASTS">ASTS</option>
                </select>
            </div>
        </div>

        <!-- TAB 1: DAFTAR UJIAN BERLANGSUNG / TERSEDIA -->
        <div x-show="tab === 'berlangsung'" class="space-y-3">
            @forelse($ongoingExams as $exam)
                @php
                    $attempt = $exam->attempts->first();
                    $isInProgress = $attempt && $attempt->status === 'IN_PROGRESS';
                    $isUpcoming = $exam->start_at && \Carbon\Carbon::now()->lt($exam->start_at);
                    $isClosed = $exam->end_at && \Carbon\Carbon::now()->gt($exam->end_at);
                    $typeLabel = $exam->exam_type_label;
                    $searchKey = strtolower($exam->title . ' ' . ($exam->subject?->name ?? ''));
                @endphp

                <div x-show="(typeFilter === '' || typeFilter === '{{ $typeLabel }}') && (search === '' || {{ json_encode($searchKey) }}.includes(search.toLowerCase()))"
                     class="bg-white rounded-xl shadow-2xs border border-gray-200 p-5 flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div>
                        <div class="flex flex-wrap items-center gap-2 mb-1.5">
                            <span class="px-2 py-0.5 rounded text-[10px] font-extrabold {{ $typeLabel === 'ASAS' ? 'bg-indigo-700 text-white' : ($typeLabel === 'ASTS' ? 'bg-amber-600 text-white' : 'bg-gray-700 text-white') }}">
                                {{ $typeLabel }}
                            </span>
                            <h4 class="font-bold text-gray-900 text-base sm:text-lg">{{ $exam->title }}</h4>
                            @if($isInProgress)
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-700 uppercase">SEDANG MENGERJAKAN</span>
                            @elseif($isUpcoming)
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-yellow-100 text-yellow-700 uppercase">BELUM MULAI</span>
                            @elseif($isClosed)
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-red-100 text-red-700 uppercase">WAKTU HABIS</span>
                            @else
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700 uppercase">TERSEDIA</span>
                            @endif
                        </div>

                        <div class="flex flex-wrap gap-x-5 gap-y-1.5 text-xs sm:text-sm text-gray-600">
                            <span>{{ $exam->subject?->name ?? '-' }}</span>
                            <span>&bull;</span>
                            <span>{{ $exam->duration }} Menit</span>
                            <span>&bull;</span>
                            <span>{{ \Carbon\Carbon::parse($exam->start_at)->format('d M Y, H:i') }} – {{ \Carbon\Carbon::parse($exam->end_at)->format('H:i') }}</span>
                        </div>
                    </div>

                    <div class="shrink-0">
                        @if($isInProgress)
                            <a href="{{ route('exams.attempts.session', ['exam' => $exam->id, 'attempt' => $attempt->id]) }}"
                               class="block w-full md:w-auto text-center bg-blue-600 text-white hover:bg-blue-700 font-semibold px-5 py-2.5 rounded-xl transition shadow-xs text-sm">
                                Lanjutkan Ujian
                            </a>
                        @elseif($isUpcoming)
                            <button disabled class="w-full md:w-auto bg-gray-100 text-gray-400 cursor-not-allowed font-medium px-5 py-2.5 rounded-xl border border-gray-200 text-sm">
                                Belum Waktunya
                            </button>
                        @elseif($isClosed)
                            <button disabled class="w-full md:w-auto bg-red-50 text-red-400 cursor-not-allowed font-medium px-5 py-2.5 rounded-xl border border-red-100 text-sm">
                                Waktu Habis
                            </button>
                        @else
                            <form action="{{ route('exams.attempts.store', $exam) }}" method="POST">
                                @csrf
                                @if($exam->token)
                                    <div class="flex flex-col sm:flex-row gap-2">
                                        <input type="text" name="token" required placeholder="Token Ujian"
                                               class="w-full sm:w-40 px-3 py-2 border border-gray-300 rounded-xl text-sm focus:ring-2 focus:ring-sapta-500 outline-none uppercase font-mono tracking-widest text-center">
                                        <button type="submit" class="w-full sm:w-auto bg-sapta-600 text-white hover:bg-sapta-700 font-bold px-5 py-2 rounded-xl transition shadow-xs text-sm">
                                            Mulai Ujian
                                        </button>
                                    </div>
                                @else
                                    <button type="submit" class="w-full md:w-auto bg-sapta-600 text-white hover:bg-sapta-700 font-bold px-5 py-2.5 rounded-xl transition shadow-xs text-sm">
                                        Mulai Ujian
                                    </button>
                                @endif
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="bg-white border border-gray-200 rounded-xl p-10 text-center">
                    <p class="font-semibold text-gray-800 text-sm">Tidak ada ujian yang sedang berlangsung.</p>
                    @if($historyExams->isNotEmpty())
                        <p class="text-xs text-gray-500 mt-1">
                            Cek <button type="button" @click="tab = 'riwayat'" class="text-sapta-700 font-semibold underline">Riwayat Ujian Selesai ({{ $historyExams->count() }})</button> untuk melihat ujian yang telah dikerjakan.
                        </p>
                    @endif
                </div>
            @endforelse
        </div>

        <!-- TAB 2: RIWAYAT UJIAN YANG SUDAH DIKERJAKAN -->
        <div x-show="tab === 'riwayat'" style="display: none;" class="space-y-3">
            @forelse($historyExams as $exam)
                @php
                    $attempt = $exam->attempts->first();
                    $typeLabel = $exam->exam_type_label;
                    $searchKey = strtolower($exam->title . ' ' . ($exam->subject?->name ?? ''));
                @endphp

                <div x-show="(typeFilter === '' || typeFilter === '{{ $typeLabel }}') && (search === '' || {{ json_encode($searchKey) }}.includes(search.toLowerCase()))"
                     class="bg-white rounded-xl shadow-2xs border border-gray-200 p-5 flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div>
                        <div class="flex flex-wrap items-center gap-2 mb-1.5">
                            <span class="px-2 py-0.5 rounded text-[10px] font-extrabold {{ $typeLabel === 'ASAS' ? 'bg-indigo-700 text-white' : ($typeLabel === 'ASTS' ? 'bg-amber-600 text-white' : 'bg-gray-700 text-white') }}">
                                {{ $typeLabel }}
                            </span>
                            <h4 class="font-bold text-gray-900 text-base sm:text-lg">{{ $exam->title }}</h4>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-green-100 text-green-700 uppercase">SELESAI</span>
                        </div>

                        <div class="flex flex-wrap gap-x-5 gap-y-1.5 text-xs sm:text-sm text-gray-600">
                            <span>{{ $exam->subject?->name ?? '-' }}</span>
                            <span>&bull;</span>
                            <span>Dikumpulkan: {{ $attempt->submitted_at ? $attempt->submitted_at->format('d M Y, H:i') : $attempt->updated_at->format('d M Y, H:i') }}</span>
                        </div>
                    </div>

                    <div class="shrink-0">
                        @if(!is_null($exam->results_published_at))
                            <a href="{{ route('exams.attempts.result', ['exam' => $exam->id, 'attempt' => $attempt->id]) }}"
                               class="block w-full md:w-auto text-center bg-green-600 text-white hover:bg-green-700 font-semibold px-5 py-2.5 rounded-xl transition shadow-xs text-sm">
                                Lihat Nilai & Hasil
                            </a>
                        @else
                            <div class="flex flex-col items-end gap-1">
                                <a href="{{ route('reports.index') }}"
                                   class="block w-full md:w-auto text-center bg-gray-800 text-white hover:bg-gray-900 font-medium px-5 py-2 rounded-xl transition shadow-xs text-xs sm:text-sm">
                                    Sudah Dikumpulkan &rarr;
                                </a>
                                <span class="text-[11px] text-gray-500">Menunggu publikasi nilai guru</span>
                            </div>
                        @endif
                    </div>
                </div>
            @empty
                <div class="bg-white border border-gray-200 rounded-xl p-10 text-center text-sm text-gray-500">
                    Belum ada riwayat ujian yang selesai dikerjakan.
                </div>
            @endforelse
        </div>

    </div>
</x-app-layout>
