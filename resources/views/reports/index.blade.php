<x-app-layout>
    <x-slot name="title">Laporan Hasil Ujian</x-slot>
    @php
        $defaultTab = request('tab') === 'past' || ($activeExams->isEmpty() && $pastExams->isNotEmpty()) ? 'past' : 'active';
    @endphp

    <div class="py-6" x-data="{ tab: '{{ $defaultTab }}' }">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-5">

            <form method="GET" action="{{ route('reports.index') }}" class="bg-white rounded-xl border border-gray-200 shadow-xs p-4 space-y-4">
                <input type="hidden" name="tab" :value="tab">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                    <div class="sm:col-span-2 lg:col-span-1 min-w-0">
                        <label for="rep_search" class="block text-xs font-semibold text-gray-700 mb-1">Cari Ujian</label>
                        <input id="rep_search" type="text" name="search" value="{{ request('search') }}"
                               class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500"
                               placeholder="Judul atau kode...">
                    </div>
                    <div class="min-w-0">
                        <label for="rep_exam_type" class="block text-xs font-semibold text-gray-700 mb-1">Tipe Ujian</label>
                        <select id="rep_exam_type" name="exam_type" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                            <option value="">Semua</option>
                            <option value="ASAS" @selected(request('exam_type') === 'ASAS')>ASAS</option>
                            <option value="ASTS" @selected(request('exam_type') === 'ASTS')>ASTS</option>
                            <option value="UMUM" @selected(request('exam_type') === 'UMUM')>Lainnya</option>
                        </select>
                    </div>
                    <div class="min-w-0">
                        <label for="rep_subject_id" class="block text-xs font-semibold text-gray-700 mb-1">Mata Pelajaran</label>
                        <select id="rep_subject_id" name="subject_id" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                            <option value="">Semua</option>
                            @foreach($subjects as $s)
                                <option value="{{ $s->id }}" @selected((string) request('subject_id') === (string) $s->id)>{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="min-w-0">
                        <label for="rep_year" class="block text-xs font-semibold text-gray-700 mb-1">Tahun</label>
                        <select id="rep_year" name="year" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                            <option value="">Semua</option>
                            @foreach($availableYears as $y)
                                <option value="{{ $y }}" @selected((string) request('year') === (string) $y)>{{ $y }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="min-w-0">
                        <label for="rep_publish" class="block text-xs font-semibold text-gray-700 mb-1">Status Publikasi</label>
                        <select id="rep_publish" name="publish" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                            <option value="">Semua</option>
                            <option value="published" @selected(request('publish') === 'published')>Dipublikasi</option>
                            <option value="pending" @selected(request('publish') === 'pending')>Belum Dipublikasi</option>
                        </select>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-gray-100">
                    @if($hasActiveFilter)
                        <a href="{{ route('reports.index') }}" class="px-3.5 py-2 rounded-lg border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50 shrink-0">Reset</a>
                    @endif
                    <button type="submit" class="px-5 py-2 rounded-lg bg-sapta-900 hover:bg-sapta-800 text-white text-xs font-semibold shrink-0">Terapkan Filter</button>
                </div>
            </form>

            <div class="flex flex-wrap gap-2 border-b border-gray-300 pb-3">
                <button type="button" @click="tab = 'active'" :class="tab === 'active' ? 'bg-sapta-900 text-white shadow-xs' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50'" class="px-4 py-2 rounded-lg text-xs sm:text-sm font-bold">
                    Ujian Terbaru ({{ $activeExams->count() }})
                </button>
                <button type="button" @click="tab = 'past'" :class="tab === 'past' ? 'bg-gray-800 text-white shadow-xs' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50'" class="px-4 py-2 rounded-lg text-xs sm:text-sm font-bold">
                    Riwayat Hasil Ujian ({{ $pastExams->count() }})
                </button>
            </div>

            @foreach(['active' => $activeExams, 'past' => $pastExams] as $tabKey => $list)
                <div x-show="tab === '{{ $tabKey }}'" @if($tabKey === 'past') style="display:none" @endif class="space-y-3">
                    @forelse($list->groupBy(fn($e) => $e->subject?->name ?? 'Lainnya') as $subjectName => $subjectExams)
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
                            <div x-show="open" x-transition.opacity style="display: none;" class="p-4 space-y-2.5 bg-gray-50/60 border-t border-gray-200">
                                @foreach($subjectExams as $exam)
                                    @include('reports.partials.report-row', ['exam' => $exam])
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <div class="bg-white rounded-xl border border-gray-200 p-10 text-center text-sm text-gray-500">
                            Belum ada data hasil ujian.
                        </div>
                    @endforelse
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
