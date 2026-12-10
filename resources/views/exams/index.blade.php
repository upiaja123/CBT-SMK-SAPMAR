<x-app-layout>
    @php
        $pastCount = $pastExams->count();
        $defaultTab = (request('tab') === 'past' || (in_array(request('status'), ['ENDED', 'ARCHIVED']) || ($hasActiveFilter && $activeExams->isEmpty() && $pastExams->isNotEmpty())))
            ? 'past'
            : 'active';

        $activeBySubject = $activeExams->groupBy(fn($e) => $e->subject?->name ?? 'Lainnya');
        $pastByYear = $pastExams->groupBy(fn($e) => ($e->start_at ?? $e->created_at)?->format('Y') ?? 'Lainnya');
    @endphp

    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <h2 class="font-semibold text-xl text-sapta-900 leading-tight">
                {{ __('Daftar Ujian') }}
            </h2>
            @can('create', App\Models\Exam::class)
                @unless(auth()->user()->hasRole('kurikulum'))
                    <a href="{{ route('exams.create') }}"
                       class="inline-flex items-center gap-1.5 px-4 py-2 bg-sapta-600 hover:bg-sapta-700 rounded-lg font-semibold text-xs text-white uppercase tracking-wider shadow-xs transition shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        Buat Ujian Baru
                    </a>
                @endunless
            @endcan
        </div>
    </x-slot>

    <div class="py-6" x-data="{ activeTab: '{{ $defaultTab }}' }">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-5">

            @if(session('success'))
                <div class="px-4 py-3 bg-emerald-50 border border-emerald-300 text-emerald-800 rounded-xl text-sm font-medium">
                    {{ session('success') }}
                </div>
            @endif

            <!-- Compact Filter Bar -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-xs p-4">
                <form method="GET" action="{{ route('exams.index') }}" class="space-y-4">
                    <input type="hidden" name="tab" :value="activeTab">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
                        <div class="min-w-0">
                            <label for="ex_search" class="block text-xs font-semibold text-gray-700 mb-1">Cari Ujian</label>
                            <input id="ex_search" type="text" name="search" value="{{ request('search') }}"
                                   placeholder="Judul, kode, atau token..."
                                   class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                        </div>

                        <div class="min-w-0">
                            <label for="ex_type" class="block text-xs font-semibold text-gray-700 mb-1">Tipe Ujian</label>
                            <select id="ex_type" name="exam_type" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                                <option value="">Semua</option>
                                <option value="ASAS" {{ request('exam_type') === 'ASAS' ? 'selected' : '' }}>ASAS</option>
                                <option value="ASTS" {{ request('exam_type') === 'ASTS' ? 'selected' : '' }}>ASTS</option>
                                <option value="UMUM" {{ request('exam_type') === 'UMUM' ? 'selected' : '' }}>Lainnya</option>
                            </select>
                        </div>

                        <div class="min-w-0">
                            <label for="ex_subject" class="block text-xs font-semibold text-gray-700 mb-1">Mata Pelajaran</label>
                            <select id="ex_subject" name="subject_id" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                                <option value="">Semua</option>
                                @foreach($subjects as $subject)
                                    <option value="{{ $subject->id }}" {{ (string) request('subject_id') === (string) $subject->id ? 'selected' : '' }}>
                                        {{ $subject->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="min-w-0">
                            <label for="ex_status" class="block text-xs font-semibold text-gray-700 mb-1">Status Ujian</label>
                            <select id="ex_status" name="status" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                                <option value="">Semua</option>
                                <option value="ONGOING" {{ request('status') === 'ONGOING' ? 'selected' : '' }}>Berlangsung</option>
                                <option value="SCHEDULED" {{ request('status') === 'SCHEDULED' ? 'selected' : '' }}>Akan Berlangsung</option>
                                <option value="DRAFT" {{ request('status') === 'DRAFT' ? 'selected' : '' }}>Draft</option>
                                <option value="PAUSED" {{ request('status') === 'PAUSED' ? 'selected' : '' }}>Dijeda</option>
                                <option value="ENDED" {{ request('status') === 'ENDED' ? 'selected' : '' }}>Sudah Selesai</option>
                            </select>
                        </div>

                        <div class="min-w-0">
                            <label for="ex_grade" class="block text-xs font-semibold text-gray-700 mb-1">Tingkat</label>
                            <select id="ex_grade" name="grade" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                                <option value="">Semua</option>
                                <option value="X" {{ request('grade') === 'X' ? 'selected' : '' }}>Kelas X</option>
                                <option value="XI" {{ request('grade') === 'XI' ? 'selected' : '' }}>Kelas XI</option>
                                <option value="XII" {{ request('grade') === 'XII' ? 'selected' : '' }}>Kelas XII</option>
                            </select>
                        </div>

                        <div class="min-w-0">
                            <label for="ex_class" class="block text-xs font-semibold text-gray-700 mb-1">Rombel</label>
                            <select id="ex_class" name="school_class_id" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                                <option value="">Semua</option>
                                @foreach($classes as $cls)
                                    <option value="{{ $cls->id }}" {{ (string) request('school_class_id') === (string) $cls->id ? 'selected' : '' }}>
                                        {{ $cls->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="min-w-0">
                            <label for="ex_year" class="block text-xs font-semibold text-gray-700 mb-1">Tahun</label>
                            <select id="ex_year" name="year" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                                <option value="">Semua</option>
                                @foreach($availableYears as $yr)
                                    <option value="{{ $yr }}" {{ (string) request('year') === (string) $yr ? 'selected' : '' }}>{{ $yr }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="min-w-0">
                            <label for="ex_date" class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Pelaksanaan</label>
                            <input id="ex_date" type="date" name="date" value="{{ request('date') }}"
                                   class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-gray-100">
                        @if($hasActiveFilter)
                            <a href="{{ route('exams.index') }}" class="px-3.5 py-2 rounded-lg border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50 shrink-0">Reset</a>
                        @endif
                        <button type="submit" class="px-5 py-2 rounded-lg bg-sapta-900 hover:bg-sapta-800 text-xs font-semibold text-white shrink-0">Terapkan Filter</button>
                    </div>
                </form>
            </div>

            <!-- Tabs -->
            <div class="flex flex-wrap items-center gap-2 border-b border-gray-300 pb-3">
                <button type="button"
                        @click="activeTab = 'active'"
                        :class="activeTab === 'active' ? 'bg-sapta-900 text-white shadow-xs' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50'"
                        class="px-4 py-2 rounded-lg text-xs sm:text-sm font-bold flex items-center gap-2 transition">
                    <span>Ujian Aktif &amp; Mendatang</span>
                    <span class="px-2 py-0.5 rounded-full text-xs"
                          :class="activeTab === 'active' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-700'">
                        {{ $activeExams->count() }}
                    </span>
                </button>

                <button type="button"
                        @click="activeTab = 'past'"
                        :class="activeTab === 'past' ? 'bg-gray-800 text-white shadow-xs' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50'"
                        class="px-4 py-2 rounded-lg text-xs sm:text-sm font-bold flex items-center gap-2 transition">
                    <span>Riwayat Ujian Lama</span>
                    <span class="px-2 py-0.5 rounded-full text-xs"
                          :class="activeTab === 'past' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-700'">
                        {{ $pastCount }}
                    </span>
                </button>
            </div>

            <!-- TAB 1: ACTIVE / UPCOMING -->
            <div x-show="activeTab === 'active'" class="space-y-3">
                @forelse($activeBySubject as $subjectName => $subjectExams)
                    @php
                        $teacherNames = $subjectExams->map(fn($e) => $e->creator?->name)->filter()->unique()->values();
                        $teacherSummary = $teacherNames->isNotEmpty()
                            ? ($teacherNames->count() > 2
                                ? $teacherNames->take(2)->implode(', ') . ' +' . ($teacherNames->count() - 2) . ' lainnya'
                                : $teacherNames->implode(', '))
                            : '-';
                    @endphp
                    <div class="bg-white rounded-xl border border-gray-200 shadow-xs overflow-hidden" x-data="{ open: {{ $hasActiveFilter ? 'true' : 'false' }} }">
                        <button type="button" @click="open = !open"
                                class="w-full px-4 py-3.5 bg-white hover:bg-gray-50 flex items-center justify-between gap-3 text-left transition">
                            <div class="min-w-0">
                                <h3 class="text-sm sm:text-base font-bold text-sapta-900 truncate">{{ $subjectName }}</h3>
                                <p class="text-xs text-gray-500 mt-0.5 truncate">Guru Mapel: {{ $teacherSummary }}</p>
                            </div>
                            <div class="flex items-center gap-2.5 shrink-0">
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-sapta-50 text-sapta-800 border border-sapta-200">
                                    {{ $subjectExams->count() }} Ujian
                                </span>
                                <svg class="w-4 h-4 text-gray-500 transition-transform duration-200" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </div>
                        </button>
                        <div x-show="open" x-transition.opacity style="display: none;" class="p-4 grid grid-cols-1 lg:grid-cols-2 gap-3 bg-gray-50/60 border-t border-gray-200">
                            @foreach($subjectExams as $exam)
                                @include('exams.partials.exam-card', ['exam' => $exam])
                            @endforeach
                        </div>
                    </div>
                @empty
                    <div class="bg-white rounded-xl border border-gray-200 p-10 text-center text-sm text-gray-500">
                        Tidak ada ujian aktif atau terjadwal.
                        @if($pastCount > 0)
                            Lihat <button type="button" @click="activeTab = 'past'" class="text-sapta-700 font-semibold underline">Riwayat Ujian Lama ({{ $pastCount }})</button>.
                        @endif
                    </div>
                @endforelse
            </div>

            <!-- TAB 2: PAST EXAMS -->
            <div x-show="activeTab === 'past'" style="display: none;" class="space-y-4">
                @forelse($pastByYear as $yearLabel => $yearExams)
                    <div class="bg-white rounded-xl border border-gray-200 shadow-xs overflow-hidden">
                        <div class="px-4 py-2.5 bg-gray-800 text-white flex items-center justify-between text-sm font-bold">
                            <span>Tahun {{ $yearLabel }}</span>
                            <span class="text-xs font-normal text-gray-300">{{ $yearExams->count() }} Ujian</span>
                        </div>
                        <div class="p-4 space-y-3 bg-gray-50/40">
                            @foreach($yearExams->groupBy(fn($e) => $e->subject?->name ?? 'Lainnya') as $subjName => $subjExams)
                                @php
                                    $teacherNames = $subjExams->map(fn($e) => $e->creator?->name)->filter()->unique()->values();
                                    $teacherSummary = $teacherNames->isNotEmpty()
                                        ? ($teacherNames->count() > 2
                                            ? $teacherNames->take(2)->implode(', ') . ' +' . ($teacherNames->count() - 2) . ' lainnya'
                                            : $teacherNames->implode(', '))
                                        : '-';
                                @endphp
                                <div class="bg-white rounded-xl border border-gray-200 overflow-hidden" x-data="{ open: {{ $hasActiveFilter ? 'true' : 'false' }} }">
                                    <button type="button" @click="open = !open"
                                            class="w-full px-4 py-3 bg-white hover:bg-gray-50 flex items-center justify-between gap-3 text-left transition">
                                        <div class="min-w-0">
                                            <h4 class="text-sm font-bold text-gray-900 truncate">{{ $subjName }}</h4>
                                            <p class="text-xs text-gray-500 mt-0.5 truncate">Guru Mapel: {{ $teacherSummary }}</p>
                                        </div>
                                        <div class="flex items-center gap-2 shrink-0">
                                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-700">{{ $subjExams->count() }} Ujian</span>
                                            <svg class="w-4 h-4 text-gray-500 transition-transform duration-200" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                            </svg>
                                        </div>
                                    </button>
                                    <div x-show="open" x-transition.opacity style="display: none;" class="p-4 grid grid-cols-1 lg:grid-cols-2 gap-3 bg-gray-50/60 border-t border-gray-200">
                                        @foreach($subjExams as $exam)
                                            @include('exams.partials.exam-card', ['exam' => $exam])
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <div class="bg-white rounded-xl border border-gray-200 p-10 text-center text-sm text-gray-500">
                        Belum ada riwayat ujian selesai.
                    </div>
                @endforelse
            </div>

        </div>
    </div>
</x-app-layout>
