@php
    $type = $exam->exam_type_label;
    $pct = $exam->total_participants > 0 ? round($exam->finished_participants / $exam->total_participants * 100) : 0;
@endphp
<div class="bg-white rounded-xl border border-gray-200 hover:border-sapta-400 p-4 flex flex-col md:flex-row md:items-center justify-between gap-3 transition">
    <div class="min-w-0 space-y-1">
        <div class="flex flex-wrap items-center gap-1.5">
            <span class="px-2 py-0.5 rounded-md text-[11px] font-extrabold {{ $type === 'ASAS' ? 'bg-indigo-700 text-white' : ($type === 'ASTS' ? 'bg-amber-600 text-white' : 'bg-gray-700 text-white') }}">{{ $type }}</span>
            @if($exam->grade)<span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-sapta-50 text-sapta-800 border border-sapta-200">Kelas {{ $exam->grade }}</span>@endif
            @if($exam->results_published_at)
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">NILAI DIPUBLIKASI</span>
            @else
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">BELUM DIPUBLIKASI</span>
            @endif
        </div>
        <h4 class="font-bold text-gray-900 truncate">{{ $exam->title }}</h4>
        <div class="text-xs text-gray-500 flex flex-wrap gap-x-3">
            <span>{{ $exam->start_at?->format('d M Y, H:i') ?? '-' }} – {{ $exam->end_at?->format('H:i') ?? '-' }}</span>
            @if(auth()->user()->hasAnyRole(['super_admin', 'kurikulum']))<span>Guru: {{ $exam->creator?->name ?? '-' }}</span>@endif
            <span>Kode: {{ $exam->code }}</span>
        </div>
    </div>
    <div class="flex items-center gap-4 shrink-0">
        <div class="w-36">
            <div class="flex justify-between text-[11px] text-gray-600 mb-1"><span>Selesai</span><span class="font-semibold">{{ $exam->finished_participants }}/{{ $exam->total_participants }}</span></div>
            <div class="w-full bg-gray-200 rounded-full h-2"><div class="bg-emerald-600 h-2 rounded-full" style="width: {{ $pct }}%"></div></div>
        </div>
        @can('viewResults', $exam)
            <a href="{{ route('exams.results.index', $exam) }}" class="px-3 py-1.5 rounded-lg bg-sapta-600 hover:bg-sapta-700 text-white text-xs font-semibold">Lihat Rekap</a>
        @else
            <span class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200">Menunggu Publikasi Guru</span>
        @endcan
    </div>
</div>
