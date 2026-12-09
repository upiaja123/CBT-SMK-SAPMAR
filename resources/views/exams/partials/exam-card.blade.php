@php
    /** @var \App\Models\Exam $exam */
    $dynStatus = $exam->dynamic_status;
    $typeLabel = $exam->exam_type_label;
    $classNames = $exam->participants
        ->pluck('schoolClass.name')
        ->filter()
        ->unique()
        ->values();

    $statusBadge = match ($dynStatus) {
        'ONGOING', 'OPEN' => ['label' => 'SEDANG BERLANGSUNG', 'cls' => 'bg-emerald-100 text-emerald-800 border-emerald-200'],
        'SCHEDULED'       => ['label' => 'AKAN BERLANGSUNG', 'cls' => 'bg-blue-100 text-blue-800 border-blue-200'],
        'PAUSED'          => ['label' => 'DIJEDA (PAUSED)', 'cls' => 'bg-amber-100 text-amber-800 border-amber-200'],
        'DRAFT', 'REVIEW' => ['label' => 'DRAFT PERSIAPAN', 'cls' => 'bg-gray-100 text-gray-700 border-gray-200'],
        default           => ['label' => 'SELESAI / BERAKHIR', 'cls' => 'bg-rose-50 text-rose-700 border-rose-200'],
    };

    $typeBadgeCls = $typeLabel === 'ASAS'
        ? 'bg-indigo-700 text-white'
        : ($typeLabel === 'ASTS' ? 'bg-amber-600 text-white' : 'bg-gray-700 text-white');
@endphp

<div class="bg-white rounded-xl border border-gray-200 hover:border-sapta-400 p-4 shadow-2xs hover:shadow-sm transition flex flex-col justify-between gap-3">
    <div class="space-y-2">
        <!-- Top Badges: ASAS/ASTS, Code, Dynamic Status -->
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="px-2 py-0.5 rounded-md text-[11px] font-extrabold tracking-wide {{ $typeBadgeCls }}">
                    {{ $typeLabel }}
                </span>
                <span class="px-2 py-0.5 rounded-md text-[11px] font-mono font-semibold bg-gray-100 text-gray-800">
                    {{ $exam->code }}
                </span>
                @if($exam->grade)
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-sapta-50 text-sapta-800 border border-sapta-200">
                        Kelas {{ $exam->grade }}
                    </span>
                @endif
            </div>
            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $statusBadge['cls'] }}">
                {{ $statusBadge['label'] }}
            </span>
        </div>

        <!-- Title -->
        <h4 class="font-bold text-gray-900 text-base leading-snug">
            <a href="{{ route('exams.show', $exam) }}" class="hover:text-sapta-700 transition">
                {{ $exam->title }}
            </a>
        </h4>

        <!-- Metadata Grid: Mapel, Rombel, Jadwal Pelaksanaan, Tanggal Dibuat -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1.5 text-xs text-gray-600 pt-1">
            <div class="flex items-center gap-1.5">
                <span class="text-gray-400 font-medium">Mapel:</span>
                <strong class="text-gray-800 truncate">{{ $exam->subject?->name ?? '-' }}</strong>
            </div>

            <div class="flex items-center gap-1.5">
                <span class="text-gray-400 font-medium">Rombel:</span>
                <span class="text-gray-800 font-medium truncate">
                    @if($classNames->isNotEmpty())
                        {{ $classNames->take(3)->implode(', ') }}{{ $classNames->count() > 3 ? ' +' . ($classNames->count() - 3) : '' }}
                    @elseif($exam->grade)
                        Tingkat {{ $exam->grade }}
                    @else
                        Semua / Individu
                    @endif
                </span>
            </div>

            <div class="flex items-center gap-1.5">
                <span class="text-gray-400 font-medium">Pelaksanaan:</span>
                <span class="text-gray-800 font-semibold">
                    {{ $exam->start_at ? $exam->start_at->format('d M Y, H:i') : 'Belum dijadwalkan' }}
                </span>
            </div>

            <div class="flex items-center gap-1.5">
                <span class="text-gray-400 font-medium">Selesai:</span>
                <span class="text-gray-700">
                    {{ $exam->end_at ? $exam->end_at->format('d M Y, H:i') : '-' }}
                </span>
            </div>
        </div>
    </div>

    <!-- Bottom Info & Actions -->
    <div class="pt-3 border-t border-gray-100 flex flex-wrap items-center justify-between gap-2 text-xs">
        <div class="flex flex-wrap items-center gap-2.5 text-gray-500">
            <span><strong>{{ $exam->duration }}</strong> Menit</span>
            <span>&bull;</span>
            <span><strong>{{ $exam->exam_questions_count ?? 0 }}</strong> Soal</span>
            @if($exam->token)
                <span>&bull;</span>
                <span>Token: <code class="font-mono font-bold text-gray-800 bg-gray-100 px-1.5 py-0.5 rounded">{{ $exam->token }}</code></span>
            @endif
            <span>&bull;</span>
            <span class="text-[11px] text-gray-400">Dibuat {{ $exam->created_at?->format('d/m/Y') }} oleh {{ $exam->creator?->name ?? '-' }}</span>
        </div>

        <div class="flex flex-wrap items-center gap-1.5">
            <a href="{{ route('exams.show', $exam) }}"
               class="px-3 py-1.5 rounded-lg bg-sapta-600 hover:bg-sapta-700 text-white font-semibold transition">
                Detail
            </a>

            @if(in_array($exam->status, ['PUBLISHED', 'PAUSED']))
                @can('monitor', $exam)
                    <a href="{{ route('exams.monitoring.index', $exam) }}"
                       class="px-2.5 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100 font-semibold transition">
                        Monitor
                    </a>
                @endcan
            @endif

            @if(($exam->attempts_count ?? 0) > 0)
                @can('viewResults', $exam)
                    <a href="{{ route('exams.results.index', $exam) }}"
                       class="px-2.5 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 font-semibold transition">
                        Hasil ({{ $exam->attempts_count }})
                    </a>
                @endcan
            @endif

            @if(in_array($exam->status, ['DRAFT', 'PAUSED']))
                @can('update', $exam)
                    @unless(auth()->user()->hasRole('kurikulum'))
                        <a href="{{ route('exams.edit', $exam) }}"
                           class="px-2.5 py-1.5 rounded-lg bg-amber-50 text-amber-800 border border-amber-200 hover:bg-amber-100 font-semibold transition">
                            Edit
                        </a>
                    @endunless
                @endcan
            @endif

            @if($exam->status === 'DRAFT')
                @can('forceDelete', $exam)
                    <form action="{{ route('exams.force_destroy', $exam) }}" method="POST" class="m-0" onsubmit="return confirm('HAPUS PERMANEN?\n\nUjian ini akan dihapus selamanya.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-red-600 hover:bg-red-700 text-white font-semibold transition">
                            Hapus
                        </button>
                    </form>
                @endcan
            @endif
        </div>
    </div>
</div>
