<x-app-layout>
    @php
        $defaultOpenMap = [];
        foreach ($subjectGroups as $idx => $group) {
            $sid = $group['subject']->id;
            $defaultOpenMap[$sid] = $hasActiveFilter || $subjectGroups->count() === 1 || ($idx === 0 && $group['total_banks'] > 0);
        }
    @endphp

    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <h2 class="font-semibold text-xl text-sapta-900 leading-tight">
                {{ __('Bank Soal') }}
            </h2>
            @can('create', App\Models\QuestionBank::class)
                @unless(auth()->user()->hasRole('kurikulum'))
                    <a href="{{ route('question_banks.create') }}"
                       class="inline-flex items-center gap-1.5 px-4 py-2 bg-sapta-600 hover:bg-sapta-700 rounded-lg font-semibold text-xs text-white uppercase tracking-wider shadow-xs transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        Tambah Bank Soal
                    </a>
                @endunless
            @endcan
        </div>
    </x-slot>

    <div class="py-6"
         x-data="{
            openSubjects: {{ json_encode($defaultOpenMap) }},
            toggleSubject(id) {
                this.openSubjects[id] = !this.openSubjects[id];
            },
            expandAll(state) {
                Object.keys(this.openSubjects).forEach(k => { this.openSubjects[k] = state; });
            }
         }">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-5">

            @if(session('success'))
                <div class="px-4 py-3 bg-emerald-50 border border-emerald-300 text-emerald-800 rounded-xl text-sm font-medium">
                    {{ session('success') }}
                </div>
            @endif

            <!-- Compact Filter Bar -->
            <div class="bg-white rounded-xl shadow-xs border border-gray-200 p-4">
                <form method="GET" action="{{ route('question_banks.index') }}" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                        <div class="sm:col-span-2 lg:col-span-1 min-w-0">
                            <label for="search" class="block text-xs font-semibold text-gray-700 mb-1">Cari Bank Soal</label>
                            <input id="search" type="text" name="search" value="{{ request('search') }}"
                                   placeholder="Nama bank soal..."
                                   class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                        </div>

                        <div class="min-w-0">
                            <label for="subject_id" class="block text-xs font-semibold text-gray-700 mb-1">Mata Pelajaran</label>
                            <select id="subject_id" name="subject_id" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                                <option value="">Semua</option>
                                @foreach($subjects as $subject)
                                    <option value="{{ $subject->id }}" {{ (string) request('subject_id') === (string) $subject->id ? 'selected' : '' }}>
                                        {{ $subject->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="min-w-0">
                            <label for="exam_type" class="block text-xs font-semibold text-gray-700 mb-1">Tipe Ujian</label>
                            <select id="exam_type" name="exam_type" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                                <option value="">Semua</option>
                                <option value="ASAS" {{ request('exam_type') === 'ASAS' ? 'selected' : '' }}>ASAS</option>
                                <option value="ASTS" {{ request('exam_type') === 'ASTS' ? 'selected' : '' }}>ASTS</option>
                                <option value="UMUM" {{ request('exam_type') === 'UMUM' ? 'selected' : '' }}>Lainnya</option>
                            </select>
                        </div>

                        <div class="min-w-0">
                            <label for="grade" class="block text-xs font-semibold text-gray-700 mb-1">Tingkat</label>
                            <select id="grade" name="grade" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                                <option value="">Semua</option>
                                <option value="X" {{ request('grade') === 'X' ? 'selected' : '' }}>Kelas X</option>
                                <option value="XI" {{ request('grade') === 'XI' ? 'selected' : '' }}>Kelas XI</option>
                                <option value="XII" {{ request('grade') === 'XII' ? 'selected' : '' }}>Kelas XII</option>
                            </select>
                        </div>

                        <div class="min-w-0">
                            <label for="year" class="block text-xs font-semibold text-gray-700 mb-1">Tahun</label>
                            <select id="year" name="year" class="w-full text-sm border-gray-300 rounded-lg focus:border-sapta-500 focus:ring-sapta-500">
                                <option value="">Semua</option>
                                @foreach($availableYears as $yr)
                                    <option value="{{ $yr }}" {{ (string) request('year') === (string) $yr ? 'selected' : '' }}>{{ $yr }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-end justify-between gap-3 pt-2 border-t border-gray-100">
                        <div class="flex flex-wrap items-end gap-3">
                            @if($teachers->isNotEmpty())
                                <div class="min-w-[180px]">
                                    <label for="teacher_id" class="block text-xs font-semibold text-gray-700 mb-1">Guru Pembuat</label>
                                    <select id="teacher_id" name="teacher_id" class="w-full text-xs border-gray-300 rounded-lg py-1.5">
                                        <option value="">Semua</option>
                                        @foreach($teachers as $t)
                                            <option value="{{ $t->id }}" {{ (string) request('teacher_id') === (string) $t->id ? 'selected' : '' }}>
                                                {{ $t->user?->name ?? '-' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif

                            <div class="flex items-center gap-1 pb-1">
                                <button type="button" @click="expandAll(true)" class="text-xs text-sapta-700 hover:underline px-2 py-1">Buka Semua</button>
                                <span class="text-gray-300">|</span>
                                <button type="button" @click="expandAll(false)" class="text-xs text-gray-500 hover:underline px-2 py-1">Tutup Semua</button>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            @if($hasActiveFilter)
                                <a href="{{ route('question_banks.index') }}" class="px-3.5 py-2 rounded-lg border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50 shrink-0">
                                    Reset
                                </a>
                            @endif
                            <button type="submit" class="px-5 py-2 rounded-lg bg-sapta-900 hover:bg-sapta-800 text-xs font-semibold text-white shrink-0">
                                Terapkan Filter
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Subject Boxes -->
            <div class="space-y-3">
                @forelse($subjectGroups as $group)
                    @php
                        $subject = $group['subject'];
                        $sid = $subject->id;
                    @endphp
                    <div class="bg-white rounded-xl border border-gray-200 shadow-2xs overflow-hidden transition"
                         :class="openSubjects[{{ $sid }}] ? 'ring-1 ring-sapta-300 border-sapta-300' : 'hover:border-gray-300'">

                        <button type="button"
                                @click="toggleSubject({{ $sid }})"
                                class="w-full px-5 py-3.5 text-left flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-gray-50/70 transition">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="px-2.5 py-1 rounded-lg bg-sapta-900 text-white text-xs font-bold shrink-0">
                                    {{ $subject->code }}
                                </span>
                                <div class="min-w-0">
                                    <h3 class="text-base font-bold text-gray-900 truncate">{{ $subject->name }}</h3>
                                    <div class="text-xs text-gray-500">
                                        {{ $group['total_banks'] }} Bank &bull; {{ $group['total_questions'] }} Soal
                                    </div>
                                </div>
                            </div>

                            <div class="flex items-center gap-2 shrink-0">
                                <span class="px-2.5 py-0.5 rounded-md text-xs font-semibold bg-indigo-50 text-indigo-700">
                                    ASAS: {{ $group['asas']->count() }}
                                </span>
                                <span class="px-2.5 py-0.5 rounded-md text-xs font-semibold bg-amber-50 text-amber-700">
                                    ASTS: {{ $group['asts']->count() }}
                                </span>
                                @if($group['other']->isNotEmpty())
                                    <span class="px-2.5 py-0.5 rounded-md text-xs font-semibold bg-gray-100 text-gray-600">
                                        Lainnya: {{ $group['other']->count() }}
                                    </span>
                                @endif
                                <svg class="w-4 h-4 text-gray-400 transition-transform duration-150 ml-1"
                                     :class="openSubjects[{{ $sid }}] ? 'rotate-180 text-sapta-700' : ''"
                                     fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </div>
                        </button>

                        <div x-show="openSubjects[{{ $sid }}]"
                             class="border-t border-gray-200 bg-gray-50/60 p-4 space-y-4"
                             style="display: none;">
                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                                <!-- ASAS -->
                                <div class="bg-white rounded-xl border border-gray-200 overflow-hidden flex flex-col">
                                    <div class="px-4 py-2.5 bg-indigo-50/70 border-b border-indigo-100 flex items-center justify-between">
                                        <span class="text-xs font-bold text-indigo-900">ASAS ({{ $group['asas']->count() }})</span>
                                        @can('create', App\Models\QuestionBank::class)
                                            @unless(auth()->user()->hasRole('kurikulum'))
                                                <a href="{{ route('question_banks.create', ['subject_id' => $subject->id, 'exam_type' => 'ASAS']) }}"
                                                   class="text-xs font-semibold text-indigo-700 hover:underline">
                                                    + Tambah ASAS
                                                </a>
                                            @endunless
                                        @endcan
                                    </div>
                                    <div class="p-3 space-y-2.5 flex-1">
                                        @forelse($group['asas'] as $bank)
                                            @include('question_banks.partials.bank-card', ['bank' => $bank, 'badgeColor' => 'indigo'])
                                        @empty
                                            <div class="text-center py-6 text-xs text-gray-400">Belum ada bank soal ASAS.</div>
                                        @endforelse
                                    </div>
                                </div>

                                <!-- ASTS -->
                                <div class="bg-white rounded-xl border border-gray-200 overflow-hidden flex flex-col">
                                    <div class="px-4 py-2.5 bg-amber-50/70 border-b border-amber-100 flex items-center justify-between">
                                        <span class="text-xs font-bold text-amber-900">ASTS ({{ $group['asts']->count() }})</span>
                                        @can('create', App\Models\QuestionBank::class)
                                            @unless(auth()->user()->hasRole('kurikulum'))
                                                <a href="{{ route('question_banks.create', ['subject_id' => $subject->id, 'exam_type' => 'ASTS']) }}"
                                                   class="text-xs font-semibold text-amber-800 hover:underline">
                                                    + Tambah ASTS
                                                </a>
                                            @endunless
                                        @endcan
                                    </div>
                                    <div class="p-3 space-y-2.5 flex-1">
                                        @forelse($group['asts'] as $bank)
                                            @include('question_banks.partials.bank-card', ['bank' => $bank, 'badgeColor' => 'amber'])
                                        @empty
                                            <div class="text-center py-6 text-xs text-gray-400">Belum ada bank soal ASTS.</div>
                                        @endforelse
                                    </div>
                                </div>
                            </div>

                            @if($group['other']->isNotEmpty())
                                <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                                    <div class="px-4 py-2 bg-gray-100 border-b border-gray-200 text-xs font-bold text-gray-700">
                                        Lainnya ({{ $group['other']->count() }})
                                    </div>
                                    <div class="p-3 grid grid-cols-1 lg:grid-cols-2 gap-2.5">
                                        @foreach($group['other'] as $bank)
                                            @include('question_banks.partials.bank-card', ['bank' => $bank, 'badgeColor' => 'gray'])
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="bg-white rounded-xl border border-gray-200 p-10 text-center text-gray-500 text-sm">
                        Tidak ada bank soal yang ditemukan.
                    </div>
                @endforelse
            </div>

        </div>
    </div>
</x-app-layout>
