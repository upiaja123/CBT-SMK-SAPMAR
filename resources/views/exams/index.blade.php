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
                       class="inline-flex items-center gap-1.5 px-4 py-2 bg-sapta-600 hover:bg-sapta-700 rounded-lg font-semibold text-xs text-white uppercase tracking-wider shadow-xs transition">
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
                <form method="GET" action="{{ route('exams.index') }}" class="space-y-3">
                    <input type="hidden" name="tab" :value="activeTab">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                        <input type="text" name="search" value="{{ request('search') }}"
                               placeholder="Cari judul, kode, atau token..."
                               class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">

                        <select name="exam_type" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                            <option value="">Semua Tipe (ASAS &amp; ASTS)</option>
                            <option value="ASAS" {{ request('exam_type') === 'ASAS' ? 'selected' : '' }}>ASAS</option>
                            <option value="ASTS" {{ request('exam_type') === 'ASTS' ? 'selected' : '' }}>ASTS</option>
                            <option value="UMUM" {{ request('exam_type') === 'UMUM' ? 'selected' : '' }}>Lainnya</option>
                        </select>

                        <select name="subject_id" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                            <option value="">Semua Mapel</option>
                            @foreach($subjects as $subject)
                                <option value="{{ $subject->id }}" {{ (string) request('subject_id') === (string) $subject->id ? 'selected' : '' }}>
                                    {{ $subject->name }}
                                </option>
                            @endforeach
                        </select>

                        <select name="status" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                            <option value="">Semua Status</option>
                            <option value="ONGOING" {{ request('status') === 'ONGOING' ? 'selected' : '' }}>Berlangsung</option>
                            <option value="SCHEDULED" {{ request('status') === 'SCHEDULED' ? 'selected' : '' }}>Akan Berlangsung</option>
                            <option value="DRAFT" {{ request('status') === 'DRAFT' ? 'selected' : '' }}>Draft</option>
                            <option value="PAUSED" {{ request('status') === 'PAUSED' ? 'selected' : '' }}>Dijeda</option>
                            <option value="ENDED" {{ request('status') === 'ENDED' ? 'selected' : '' }}>Sudah Selesai</option>
                        </select>

                        <select name="grade" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                            <option value="">Semua Tingkat</option>
                            <option value="X" {{ request('grade') === 'X' ? 'selected' : '' }}>Kelas X</option>
                            <option value="XI" {{ request('grade') === 'XI' ? 'selected' : '' }}>Kelas XI</option>
                            <option value="XII" {{ request('grade') === 'XII' ? 'selected' : '' }}>Kelas XII</option>
                        </select>

                        <select name="school_class_id" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                            <option value="">Semua Rombel</option>
                            @foreach($classes as $cls)
                                <option value="{{ $cls->id }}" {{ (string) request('school_class_id') === (string) $cls->id ? 'selected' : '' }}>
                                    {{ $cls->name }}
                                </option>
                            @endforeach
                        </select>

                        <select name="year" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                            <option value="">Semua Tahun</option>
                            @foreach($availableYears as $yr)
                                <option value="{{ $yr }}" {{ (string) request('year') === (string) $yr ? 'selected' : '' }}>{{ $yr }}</option>
                            @endforeach
                        </select>

                        <div class="flex gap-2">
                            <input type="date" name="date" value="{{ request('date') }}"
                                   class="flex-1 text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                            @if($hasActiveFilter)
                                <a href="{{ route('exams.index') }}" class="px-3 py-2 rounded-lg border border-gray-300 text-xs font-semibold text-gray-600 hover:bg-gray-50 flex items-center">Reset</a>
                            @endif
                            <button type="submit" class="px-4 py-2 rounded-lg bg-sapta-900 hover:bg-sapta-800 text-xs font-semibold text-white">Filter</button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Tabs -->
            <div class="flex flex-wrap items-center gap-2 border-b border-gray-200 pb-3">
                <button type="button"
                        @click="activeTab = 'active'"
                        :class="activeTab === 'active' ? 'bg-sapta-900 text-white' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50'"
                        class="px-4 py-2 rounded-lg text-xs sm:text-sm font-bold flex items-center gap-2 transition">
                    <span>Ujian Aktif &amp; Mendatang</span>
                    <span class="px-2 py-0.5 rounded-full text-xs"
                          :class="activeTab === 'active' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-700'">
                        {{ $activeExams->count() }}
                    </span>
                </button>

                <button type="button"
                        @click="activeTab = 'past'"
                        :class="activeTab === 'past' ? 'bg-gray-800 text-white' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50'"
                        class="px-4 py-2 rounded-lg text-xs sm:text-sm font-bold flex items-center gap-2 transition">
                    <span>Riwayat Ujian Lama</span>
                    <span class="px-2 py-0.5 rounded-full text-xs"
                          :class="activeTab === 'past' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-700'">
                        {{ $pastCount }}
                    </span>
                </button>
            </div>

            <!-- TAB 1: ACTIVE / UPCOMING -->
            <div x-show="activeTab === 'active'" class="space-y-4">
                @forelse($activeBySubject as $subjectName => $subjectExams)
                    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                        <div class="px-4 py-3 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
                            <h3 class="text-sm font-bold text-gray-900">{{ $subjectName }}</h3>
                            <span class="text-xs text-gray-500">{{ $subjectExams->count() }} Ujian</span>
                        </div>
                        <div class="p-4 grid grid-cols-1 lg:grid-cols-2 gap-3 bg-gray-50/30">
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
                    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                        <div class="px-4 py-2.5 bg-gray-800 text-white flex items-center justify-between text-sm font-bold">
                            <span>Tahun {{ $yearLabel }}</span>
                            <span class="text-xs font-normal text-gray-300">{{ $yearExams->count() }} Ujian</span>
                        </div>
                        <div class="p-4 space-y-4 bg-gray-50/40">
                            @foreach($yearExams->groupBy(fn($e) => $e->subject?->name ?? 'Lainnya') as $subjName => $subjExams)
                                <div>
                                    <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">{{ $subjName }}</h4>
                                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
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
