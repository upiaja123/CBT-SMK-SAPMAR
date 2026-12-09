<x-app-layout>
    <x-slot name="title">Laporan Hasil Ujian</x-slot>
    @php
        $defaultTab = request('tab') === 'past' || ($activeExams->isEmpty() && $pastExams->isNotEmpty()) ? 'past' : 'active';
    @endphp

    <div class="py-6" x-data="{ tab: '{{ $defaultTab }}' }">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-5">

            <form method="GET" action="{{ route('reports.index') }}" class="bg-white rounded-xl border border-gray-200 p-4 space-y-3">
                <input type="hidden" name="tab" :value="tab">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
                    <input type="text" name="search" value="{{ request('search') }}" class="lg:col-span-2 w-full text-sm border-gray-300 rounded-lg" placeholder="Cari judul atau kode ujian...">
                    <select name="exam_type" class="w-full text-sm border-gray-300 rounded-lg">
                        <option value="">Semua Tipe</option>
                        <option value="ASAS" @selected(request('exam_type') === 'ASAS')>ASAS</option>
                        <option value="ASTS" @selected(request('exam_type') === 'ASTS')>ASTS</option>
                        <option value="UMUM" @selected(request('exam_type') === 'UMUM')>Lainnya</option>
                    </select>
                    <select name="subject_id" class="w-full text-sm border-gray-300 rounded-lg">
                        <option value="">Semua Mapel</option>
                        @foreach($subjects as $s)
                            <option value="{{ $s->id }}" @selected((string) request('subject_id') === (string) $s->id)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                    <select name="year" class="w-full text-sm border-gray-300 rounded-lg">
                        <option value="">Semua Tahun</option>
                        @foreach($availableYears as $y)
                            <option value="{{ $y }}" @selected((string) request('year') === (string) $y)>{{ $y }}</option>
                        @endforeach
                    </select>
                    <div class="flex gap-2">
                        <select name="publish" class="flex-1 text-sm border-gray-300 rounded-lg">
                            <option value="">Semua Status</option>
                            <option value="published" @selected(request('publish') === 'published')>Dipublikasi</option>
                            <option value="pending" @selected(request('publish') === 'pending')>Belum</option>
                        </select>
                        @if($hasActiveFilter)
                            <a href="{{ route('reports.index') }}" class="px-3 py-2 rounded-lg border border-gray-300 text-xs font-semibold text-gray-600 flex items-center">Reset</a>
                        @endif
                        <button class="px-4 py-2 rounded-lg bg-sapta-900 text-white text-xs font-semibold">Filter</button>
                    </div>
                </div>
            </form>

            <div class="flex flex-wrap gap-2 border-b border-gray-200 pb-3">
                <button type="button" @click="tab = 'active'" :class="tab === 'active' ? 'bg-sapta-900 text-white' : 'bg-white border border-gray-200 text-gray-700'" class="px-4 py-2 rounded-lg text-xs sm:text-sm font-bold">
                    Ujian Terbaru ({{ $activeExams->count() }})
                </button>
                <button type="button" @click="tab = 'past'" :class="tab === 'past' ? 'bg-gray-800 text-white' : 'bg-white border border-gray-200 text-gray-700'" class="px-4 py-2 rounded-lg text-xs sm:text-sm font-bold">
                    Riwayat Selesai ({{ $pastExams->count() }})
                </button>
            </div>

            @foreach(['active' => $activeExams, 'past' => $pastExams] as $tabKey => $list)
                <div x-show="tab === '{{ $tabKey }}'" @if($tabKey === 'past') style="display:none" @endif class="space-y-4">
                    @forelse($list->groupBy(fn($e) => $e->subject?->name ?? 'Lainnya') as $subjectName => $subjectExams)
                        <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                            <div class="px-4 py-2.5 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
                                <h3 class="text-sm font-bold text-gray-900">{{ $subjectName }}</h3>
                                <span class="text-xs text-gray-500">{{ $subjectExams->count() }} Ujian</span>
                            </div>
                            <div class="p-4 space-y-2.5 bg-gray-50/30">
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
