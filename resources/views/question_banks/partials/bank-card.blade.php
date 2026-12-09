@php
    /** @var \App\Models\QuestionBank $bank */
    $typeLabel = $bank->exam_type_label;
    $pillClasses = match ($badgeColor ?? 'gray') {
        'indigo' => 'bg-indigo-100 text-indigo-800',
        'amber' => 'bg-amber-100 text-amber-800',
        default => 'bg-gray-100 text-gray-700',
    };
@endphp

<div class="rounded-xl border border-gray-200 hover:border-sapta-400 bg-white p-4 shadow-2xs hover:shadow-xs transition flex flex-col justify-between gap-3">
    <div>
        <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ $pillClasses }}">
                    {{ $typeLabel }}
                </span>
                @if($bank->grade)
                    <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-gray-100 text-gray-700">
                        Kelas {{ $bank->grade }}
                    </span>
                @else
                    <span class="px-2 py-0.5 rounded text-[11px] text-gray-500 bg-gray-50 border border-gray-200">
                        Semua Tingkat
                    </span>
                @endif
            </div>
            <span class="text-[11px] text-gray-400">
                {{ $bank->created_at?->format('d M Y') }}
            </span>
        </div>

        <h4 class="font-bold text-gray-900 text-sm sm:text-base leading-snug">
            <a href="{{ route('question_banks.show', $bank) }}" class="hover:text-sapta-700 transition">
                {{ $bank->name }}
            </a>
        </h4>

        @if($bank->description)
            <p class="text-xs text-gray-500 mt-1 line-clamp-2">{{ $bank->description }}</p>
        @endif
    </div>

    <div class="pt-2.5 border-t border-gray-100 flex flex-wrap items-center justify-between gap-2 text-xs">
        <div class="flex flex-wrap items-center gap-3 text-gray-600">
            <span class="inline-flex items-center gap-1" title="Guru Pengampu">
                <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                {{ $bank->teacher?->user?->name ?? '-' }}
            </span>
            <span class="inline-flex items-center gap-1 font-semibold text-emerald-700">
                {{ $bank->published_questions_count ?? 0 }} Siap
                <span class="text-gray-400 font-normal">/ {{ $bank->questions_count ?? 0 }} Soal</span>
            </span>
        </div>

        <div class="flex items-center gap-1.5">
            <a href="{{ route('question_banks.show', $bank) }}"
               class="px-2.5 py-1 rounded-lg bg-sapta-600 hover:bg-sapta-700 text-white font-semibold transition">
                Buka
            </a>
            @can('update', $bank)
                @unless(auth()->user()->hasRole('kurikulum'))
                    <a href="{{ route('question_banks.show', [$bank, 'import' => 1]) }}"
                       class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 font-semibold transition"
                       title="Import Soal dari File Word">
                        Import Word
                    </a>
                    <a href="{{ route('question_banks.edit', $bank) }}"
                       class="px-2 py-1 rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-50 font-medium transition">
                        Edit
                    </a>
                @endunless
            @endcan
            @can('forceDelete', $bank)
                <form action="{{ route('question_banks.force_destroy', $bank) }}" method="POST" class="m-0" onsubmit="return confirm('HAPUS PERMANEN?\n\nBank soal ini dan semua soal di dalamnya akan dihapus selamanya.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="px-2 py-1 rounded-lg bg-red-600 hover:bg-red-700 text-white font-medium transition">
                        Hapus
                    </button>
                </form>
            @endcan
        </div>
    </div>
</div>
