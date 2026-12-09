<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Hasil Ujian: ') }} {{ $exam->title }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <div class="flex justify-between items-center mb-6">
                        <div>
                            <h3 class="text-xl font-bold">{{ $exam->title }}</h3>
                            <p class="text-gray-500">{{ $exam->subject->name ?? '-' }} | Dibuat oleh: {{ $exam->creator->name ?? '-' }}</p>
                        </div>
                        <div class="flex items-center space-x-3">
                            @can('viewResults', $exam)
                                <a href="{{ route('analytics.exam', $exam) }}" class="inline-flex items-center px-4 py-2 bg-indigo-50 border border-indigo-300 rounded-md font-semibold text-xs text-indigo-700 uppercase tracking-widest shadow-sm hover:bg-indigo-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                                    Analitik
                                </a>
                            @endcan
                            
                            @can('grade', $exam)
                              @unless(auth()->user()->hasAnyRole(['super_admin', 'kurikulum']))
                                <a href="{{ route('exams.grading.index', $exam) }}" class="inline-flex items-center px-4 py-2 bg-purple-50 border border-purple-300 rounded-md font-semibold text-xs text-purple-700 uppercase tracking-widest shadow-sm hover:bg-purple-100 focus:outline-none focus:ring-2 focus:ring-purple-500 focus:ring-offset-2 transition ease-in-out duration-150">
                                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                    Koreksi Manual
                                </a>
                              @endunless
                            @endcan

                            @if(is_null($exam->results_published_at) && !auth()->user()->hasAnyRole(['super_admin', 'kurikulum']))
                                <form action="{{ route('exams.results.publish', $exam->id) }}" method="POST" onsubmit="return confirm('Apakah Anda yakin ingin mempublikasikan nilai ini? Semua siswa yang berpartisipasi akan dapat melihat nilai mereka.')">
                                    @csrf
                                    <button type="submit" class="inline-flex items-center px-4 py-2 bg-blue-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest shadow-sm hover:bg-blue-700 focus:outline-none focus:border-blue-700 focus:ring ring-blue-300 disabled:opacity-25 transition ease-in-out duration-150">
                                        Validasi & Publikasi
                                    </button>
                                </form>
                            @elseif(!is_null($exam->results_published_at))
                                <span class="inline-flex items-center px-4 py-2 bg-green-100 text-green-800 border border-green-200 rounded-md font-semibold text-xs uppercase tracking-widest shadow-sm">
                                    Telah Dipublikasikan
                                </span>
                            @endif
                            <a href="{{ route('reports.index') }}" class="inline-flex items-center px-4 py-2 bg-gray-200 border border-transparent rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest shadow-sm hover:bg-gray-300 focus:outline-none focus:border-gray-400 focus:ring ring-gray-300 disabled:opacity-25 transition ease-in-out duration-150">
                                Kembali
                            </a>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
                        <div class="rounded-xl border border-emerald-200 p-3"><div class="text-xs text-emerald-700 font-semibold">Sudah Mengumpulkan</div><div class="text-xl font-bold text-emerald-700">{{ $summary['finished'] }}</div></div>
                        <div class="rounded-xl border border-blue-200 p-3"><div class="text-xs text-blue-700 font-semibold">Sedang Mengerjakan</div><div class="text-xl font-bold text-blue-700">{{ $summary['in_progress'] }}</div></div>
                        <div class="rounded-xl border border-indigo-200 p-3"><div class="text-xs text-indigo-700 font-semibold">Rata-rata Nilai</div><div class="text-xl font-bold text-indigo-700">{{ $summary['avg'] !== null ? number_format($summary['avg'], 1) . '%' : '-' }}</div></div>
                        <div class="rounded-xl border border-orange-200 p-3"><div class="text-xs text-orange-700 font-semibold">Menunggu Koreksi Manual</div><div class="text-xl font-bold text-orange-700">{{ $summary['waiting_manual'] }}</div></div>
                    </div>

                    <form method="GET" class="mb-5 grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Cari Nama / NIS</label>
                            <input type="text" name="search" value="{{ request('search') }}" class="w-full text-sm border-gray-300 rounded-xl" placeholder="Nama siswa atau NIS...">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Kelas</label>
                            <select name="school_class_id" class="w-full text-sm border-gray-300 rounded-xl">
                                <option value="">Semua Kelas</option>
                                @foreach($classes as $c)
                                    <option value="{{ $c->id }}" @selected((string) request('school_class_id') === (string) $c->id)>{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex gap-2">
                            <select name="status" class="flex-1 text-sm border-gray-300 rounded-xl">
                                <option value="">Semua Status</option>
                                <option value="SUBMITTED" @selected(request('status') === 'SUBMITTED')>Manual Submit</option>
                                <option value="AUTO_SUBMITTED" @selected(request('status') === 'AUTO_SUBMITTED')>Auto Submit</option>
                                <option value="IN_PROGRESS" @selected(request('status') === 'IN_PROGRESS')>Mengerjakan</option>
                            </select>
                            <button class="px-4 py-2 rounded-xl bg-sapta-900 text-white text-xs font-semibold">Filter</button>
                        </div>
                    </form>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 border">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nama Peserta</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status Submit</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status Nilai</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nilai Akhir</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Persentase</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                @forelse($attempts as $attempt)
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm font-medium text-gray-900">{{ $attempt->student?->user?->name ?? 'Siswa Terhapus' }}</div>
                                            <div class="text-sm text-gray-500">{{ $attempt->student?->nis ?? '-' }} &bull; {{ $attempt->student?->schoolClass?->name ?? '-' }}</div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            @if($attempt->status === 'SUBMITTED')
                                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-green-100 text-green-800">
                                                    Manual Submit
                                                </span>
                                            @elseif($attempt->status === 'AUTO_SUBMITTED')
                                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-yellow-100 text-yellow-800">
                                                    Auto Submit
                                                </span>
                                            @elseif($attempt->status === 'IN_PROGRESS')
                                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-blue-100 text-blue-800">
                                                    Sedang Mengerjakan
                                                </span>
                                            @else
                                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-gray-100 text-gray-800">
                                                    {{ $attempt->status }}
                                                </span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            @if($attempt->status === 'IN_PROGRESS')
                                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-gray-100 text-gray-600">
                                                    Belum Dikumpulkan
                                                </span>
                                            @else
                                                @if(!is_null($exam->results_published_at))
                                                    <span class="px-2 mb-1 inline-flex text-[10px] leading-4 font-semibold rounded-full bg-blue-100 text-blue-800">
                                                        Dipublikasi
                                                    </span><br>
                                                @endif
                                                @if($attempt->grading_status === 'FINAL' || $attempt->grading_status === 'GRADED')
                                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-green-100 text-green-800">
                                                        Final
                                                    </span>
                                                @elseif($attempt->grading_status === 'WAITING_MANUAL')
                                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-orange-100 text-orange-800">
                                                        Menunggu Manual
                                                    </span>
                                                @elseif($attempt->grading_status === 'AUTO_GRADED')
                                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-gray-100 text-gray-800">
                                                        Auto Graded
                                                    </span>
                                                @else
                                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-red-100 text-red-800">
                                                        {{ $attempt->grading_status }}
                                                    </span>
                                                @endif
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            @if($attempt->status === 'IN_PROGRESS')
                                                <span class="text-xs text-gray-400 italic">Menunggu Selesai</span>
                                            @else
                                                <span class="font-bold">{{ rtrim(rtrim(number_format($attempt->total_score, 2), '0'), '.') }}</span>
                                                <span class="text-gray-500">/ {{ rtrim(rtrim(number_format($attempt->max_total_score, 2), '0'), '.') }}</span>
                                                @if(!in_array($attempt->grading_status, ['FINAL', 'AUTO_GRADED', 'GRADED']))
                                                    <div class="text-xs text-orange-500 italic mt-1">Belum Final</div>
                                                @endif
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            @if($attempt->status === 'IN_PROGRESS')
                                                <span class="text-xs text-gray-400">-</span>
                                            @else
                                                @php
                                                    $maxScore = $attempt->max_total_score > 0 ? $attempt->max_total_score : 1;
                                                    $percentage = ($attempt->total_score / $maxScore) * 100;
                                                @endphp
                                                {{ number_format($percentage, 0) }}%
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                            @can('viewResult', $attempt)
                                                <a href="{{ route('exams.attempts.result', [$exam->id, $attempt->id]) }}" class="text-blue-600 hover:text-blue-900 inline-flex items-center" target="_blank">
                                                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                                    Detail Jawaban
                                                </a>
                                            @endcan
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 text-center">
                                            Belum ada hasil ujian yang disubmit.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="mt-4">
                        {{ $attempts->links() }}
                    </div>
                    
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
