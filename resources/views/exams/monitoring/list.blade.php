<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-sapta-900 leading-tight">Monitoring Ujian</h2>
    </x-slot>

    @php
        $phaseGroups = [
            'ongoing' => ['label' => 'Sedang Berlangsung', 'cls' => 'bg-emerald-600', 'items' => $exams->filter(fn($e) => $e->dynamic_status === 'ONGOING')],
            'scheduled' => ['label' => 'Akan Berlangsung (Terjadwal)', 'cls' => 'bg-blue-600', 'items' => $exams->filter(fn($e) => $e->dynamic_status === 'SCHEDULED')],
            'other' => ['label' => 'Dijeda / Sudah Berakhir', 'cls' => 'bg-gray-700', 'items' => $exams->reject(fn($e) => in_array($e->dynamic_status, ['ONGOING', 'SCHEDULED']))],
        ];
    @endphp

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if(session('success'))
                <div class="px-4 py-3 bg-green-50 border border-green-300 text-green-800 rounded-xl text-sm">{{ session('success') }}</div>
            @endif

            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="bg-white rounded-xl border border-gray-200 p-4"><div class="text-xs text-gray-500">Ujian Dipantau</div><div class="text-2xl font-bold">{{ $exams->count() }}</div></div>
                <div class="bg-white rounded-xl border border-blue-200 p-4"><div class="text-xs text-blue-700 font-semibold">Siswa Mengerjakan</div><div class="text-2xl font-bold text-blue-700">{{ $exams->sum('active_count') }}</div></div>
                <div class="bg-white rounded-xl border border-yellow-200 p-4"><div class="text-xs text-yellow-700 font-semibold">Total Peringatan</div><div class="text-2xl font-bold text-yellow-600">{{ $exams->sum('alert_count') }}</div></div>
                <div class="bg-white rounded-xl border border-red-200 p-4"><div class="text-xs text-red-700 font-semibold">Sesi Dikunci</div><div class="text-2xl font-bold text-red-600">{{ $exams->sum('locked_count') }}</div></div>
            </div>

            <form method="GET" class="bg-white rounded-2xl border border-gray-200 p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                <div class="lg:col-span-2 min-w-0">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Cari Ujian</label>
                    <input type="text" name="search" value="{{ request('search') }}" class="w-full text-sm border-gray-300 rounded-xl" placeholder="Judul atau kode ujian...">
                </div>
                <div class="min-w-0">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Tipe Ujian</label>
                    <select name="exam_type" class="w-full text-sm border-gray-300 rounded-xl">
                        <option value="">Semua</option>
                        <option value="ASAS" @selected(request('exam_type') === 'ASAS')>ASAS</option>
                        <option value="ASTS" @selected(request('exam_type') === 'ASTS')>ASTS</option>
                    </select>
                </div>
                <div class="min-w-0">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Fase</label>
                    <select name="phase" class="w-full text-sm border-gray-300 rounded-xl">
                        <option value="">Semua</option>
                        <option value="ongoing" @selected(request('phase') === 'ongoing')>Sedang Berlangsung</option>
                        <option value="scheduled" @selected(request('phase') === 'scheduled')>Terjadwal</option>
                        <option value="ended" @selected(request('phase') === 'ended')>Dijeda / Berakhir</option>
                    </select>
                </div>
                <div class="flex gap-2 shrink-0">
                    <button class="flex-1 px-4 py-2 rounded-xl bg-sapta-900 text-white text-xs font-semibold uppercase shrink-0">Filter</button>
                    @if(request()->hasAny(['search', 'exam_type', 'phase', 'subject_id']))
                        <a href="{{ route('exams.monitoring.list') }}" class="px-3 py-2 rounded-xl border border-gray-300 text-xs font-semibold shrink-0">Reset</a>
                    @endif
                </div>
            </form>

            @if($exams->sum('locked_count') > 0)
                <div class="px-4 py-3 bg-red-50 border border-red-300 text-red-800 rounded-xl text-sm font-medium">
                    Ada {{ $exams->sum('locked_count') }} sesi siswa yang sedang dikunci. Klik "Pantau" pada ujian terkait untuk meninjau.
                </div>
            @endif

            @if($exams->isEmpty())
                <div class="bg-white rounded-2xl border border-gray-200 p-12 text-center">
                    <p class="text-lg font-semibold text-gray-900">Tidak ada ujian untuk dipantau</p>
                    <p class="text-sm text-gray-500 mt-1">
                        @if(auth()->user()->hasRole('proktor')) Anda belum ditugaskan ke ujian manapun atau filter tidak cocok. @else Belum ada ujian berstatus PUBLISHED / PAUSED yang sesuai filter. @endif
                    </p>
                </div>
            @endif

            @foreach($phaseGroups as $key => $grp)
                @continue($grp['items']->isEmpty())
                <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden">
                    <div class="px-5 py-3 {{ $grp['cls'] }} text-white flex justify-between items-center">
                        <h3 class="font-bold">{{ $grp['label'] }}</h3>
                        <span class="text-xs font-bold px-2.5 py-0.5 rounded-full bg-white/20">{{ $grp['items']->count() }} Ujian</span>
                    </div>
                    <div class="p-4 space-y-4 bg-gray-50/40">
                        @foreach($grp['items']->groupBy(fn($e) => $e->subject?->name ?? 'Lainnya') as $subjName => $subjExams)
                            <div>
                                <h4 class="text-sm font-bold text-gray-800 border-b border-gray-200 pb-1 mb-2">{{ $subjName }}</h4>
                                <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                                    @foreach($subjExams as $exam)
                                        @php $t = $exam->exam_type_label; @endphp
                                        <div class="rounded-xl border p-4 bg-white {{ $exam->locked_count > 0 ? 'border-red-300' : ($exam->alert_count > 0 ? 'border-yellow-300' : 'border-gray-200') }}">
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="min-w-0">
                                                    <div class="flex items-center gap-1.5 mb-1">
                                                        <span class="px-2 py-0.5 rounded text-[11px] font-extrabold {{ $t === 'ASAS' ? 'bg-indigo-700 text-white' : ($t === 'ASTS' ? 'bg-amber-600 text-white' : 'bg-gray-700 text-white') }}">{{ $t }}</span>
                                                        <span class="text-[11px] font-mono text-gray-500">{{ $exam->code }}</span>
                                                    </div>
                                                    <div class="font-bold text-gray-900 truncate">{{ $exam->title }}</div>
                                                    <div class="text-xs text-gray-500">{{ $exam->start_at?->format('d M Y H:i') }} – {{ $exam->end_at?->format('H:i') }}</div>
                                                </div>
                                                <a href="{{ route('exams.monitoring.index', $exam) }}" class="shrink-0 px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg">Pantau</a>
                                            </div>
                                            <div class="grid grid-cols-3 gap-2 mt-3 text-center text-xs">
                                                <div class="rounded-lg bg-blue-50 py-1.5"><div class="font-bold text-blue-700">{{ $exam->active_count }}/{{ $exam->total_count }}</div><div class="text-gray-500">Aktif</div></div>
                                                <div class="rounded-lg bg-yellow-50 py-1.5"><div class="font-bold text-yellow-700">{{ $exam->alert_count }}</div><div class="text-gray-500">Peringatan</div></div>
                                                <div class="rounded-lg bg-red-50 py-1.5"><div class="font-bold text-red-700">{{ $exam->locked_count }}</div><div class="text-gray-500">Dikunci</div></div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
