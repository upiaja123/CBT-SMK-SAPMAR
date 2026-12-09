<x-app-layout>
    @php
        $examTypeBadge = $questionBank->exam_type_label;
        $draftCount = $questionBank->questions->where('status', 'DRAFT')->count();
        $publishedCount = $questionBank->questions->where('status', 'PUBLISHED')->count();
        $openImportDefault = request()->boolean('import') || $errors->has('word_file') || session('error');
    @endphp

    <x-slot name="header">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div class="flex items-start gap-2.5">
                <a href="{{ route('question_banks.index') }}" class="mt-1 p-1 rounded-lg text-gray-400 hover:text-sapta-700 hover:bg-gray-100 transition" title="Kembali">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                </a>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2 py-0.5 text-xs font-bold rounded {{ $examTypeBadge === 'ASAS' ? 'bg-indigo-100 text-indigo-800' : ($examTypeBadge === 'ASTS' ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-gray-700') }}">
                            {{ $examTypeBadge }}
                        </span>
                        <h2 class="font-semibold text-xl text-sapta-900 leading-tight">
                            {{ $questionBank->name }}
                        </h2>
                    </div>
                    <div class="flex flex-wrap items-center mt-1 text-xs text-gray-500 gap-2">
                        <span class="font-semibold text-gray-700">{{ $questionBank->subject->name }}</span>
                        <span>&bull;</span>
                        <span>{{ $questionBank->grade ? 'Kelas ' . $questionBank->grade : 'Semua Tingkat' }}</span>
                        <span>&bull;</span>
                        <span>{{ $questionBank->teacher?->user?->name ?? '-' }}</span>
                        <span>&bull;</span>
                        <span class="text-emerald-700 font-semibold">{{ $publishedCount }} Siap</span>
                        @if($draftCount > 0)
                            <span>/ {{ $draftCount }} Draft</span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('questions.word_template', $questionBank) }}"
                   class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-gray-300 rounded-lg font-semibold text-xs text-gray-700 hover:bg-gray-50 transition">
                    <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Template Word
                </a>

                @can('update', $questionBank)
                    @unless(auth()->user()->hasRole('kurikulum'))
                        <button type="button"
                                onclick="window.dispatchEvent(new CustomEvent('open-word-import'))"
                                class="inline-flex items-center gap-1.5 px-3 py-2 bg-emerald-600 hover:bg-emerald-700 rounded-lg font-semibold text-xs text-white transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                            Import Word
                        </button>

                        @if($draftCount > 0)
                            <form action="{{ route('questions.publish_all', $questionBank) }}" method="POST" class="m-0" onsubmit="return confirm('Publish seluruh {{ $draftCount }} soal Draft pada bank soal ini?')">
                                @csrf
                                <button type="submit" class="inline-flex items-center px-3 py-2 bg-indigo-600 hover:bg-indigo-700 rounded-lg font-semibold text-xs text-white transition">
                                    Publish Draft ({{ $draftCount }})
                                </button>
                            </form>
                        @endif

                        <a href="{{ route('question_banks.edit', $questionBank) }}" class="inline-flex items-center px-3 py-2 bg-white border border-gray-300 rounded-lg font-semibold text-xs text-gray-700 hover:bg-gray-50 transition">
                            Edit Bank
                        </a>
                    @endunless
                @endcan

                @can('create', App\Models\Question::class)
                    @unless(auth()->user()->hasRole('kurikulum'))
                        <a href="{{ route('questions.create', ['question_bank' => $questionBank->id]) }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-sapta-600 hover:bg-sapta-700 rounded-lg font-semibold text-xs text-white transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            Tambah Soal Manual
                        </a>
                    @endunless
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="py-6"
         x-data="{
            showImportModal: {{ $openImportDefault ? 'true' : 'false' }},
            searchQuery: '',
            statusFilter: '',
            typeFilter: ''
         }"
         @open-word-import.window="showImportModal = true">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-5">

            @if(session('success'))
                <div class="px-4 py-3 bg-emerald-50 border border-emerald-300 text-emerald-800 rounded-xl text-sm font-medium">
                    {{ session('success') }}
                </div>
            @endif

            @if(session('error'))
                <div class="px-4 py-3 bg-red-50 border border-red-300 text-red-800 rounded-xl text-sm font-medium">
                    {{ session('error') }}
                </div>
            @endif

            @if($errors->any())
                <div class="px-4 py-3 bg-red-50 border border-red-300 text-red-800 rounded-xl text-sm">
                    <ul class="list-disc list-inside space-y-1">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <!-- Questions List -->
            <div class="bg-white overflow-hidden shadow-xs sm:rounded-xl border border-gray-200">
                <div class="p-4 border-b border-gray-100 flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <h3 class="text-sm font-bold text-gray-800">Daftar Soal ({{ $questionBank->questions->count() }})</h3>
                    <div class="flex flex-col sm:flex-row gap-2 w-full md:w-auto">
                        <input type="text" x-model="searchQuery" placeholder="Cari soal..."
                               class="text-sm border-gray-300 rounded-lg focus:ring-sapta-500 focus:border-sapta-500 w-full sm:w-56">
                        <select x-model="typeFilter" class="text-sm border-gray-300 rounded-lg focus:ring-sapta-500 focus:border-sapta-500">
                            <option value="">Semua Tipe</option>
                            <option value="multiple_choice">Pilihan Ganda</option>
                            <option value="complex_multiple_choice">PG Kompleks</option>
                            <option value="true_false">Benar / Salah</option>
                            <option value="matching">Menjodohkan</option>
                            <option value="short_answer">Isian Singkat</option>
                            <option value="essay">Esai</option>
                        </select>
                        <select x-model="statusFilter" class="text-sm border-gray-300 rounded-lg focus:ring-sapta-500 focus:border-sapta-500">
                            <option value="">Semua Status</option>
                            <option value="PUBLISHED">PUBLISHED</option>
                            <option value="DRAFT">DRAFT</option>
                            <option value="ARCHIVED">ARCHIVED</option>
                        </select>
                    </div>
                </div>

                <div class="p-5 text-gray-900">
                    @if($questionBank->questions->count() > 0)
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 hidden md:table">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th scope="col" class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider w-12">No</th>
                                        <th scope="col" class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Tipe</th>
                                        <th scope="col" class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Pertanyaan</th>
                                        <th scope="col" class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Status</th>
                                        <th scope="col" class="px-4 py-3 text-right text-xs font-semibold text-gray-500 uppercase tracking-wider">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-100">
                                    @foreach($questionBank->questions->values() as $idx => $question)
                                        @php
                                            $cv = $question->currentVersion;
                                            $plainQuestion = strtolower(strip_tags($cv->content ?? ''));
                                            $letters = ['A', 'B', 'C', 'D', 'E', 'F'];
                                            $correctOptionIdx = $cv->options->search(fn($o) => (bool) $o->is_correct);
                                            $correctBadge = ($cv->type === 'multiple_choice' && $correctOptionIdx !== false)
                                                ? ($letters[$correctOptionIdx] ?? ('#' . ($correctOptionIdx + 1)))
                                                : null;
                                        @endphp
                                        <tr x-show="(statusFilter === '' || statusFilter === '{{ $question->status }}') && (typeFilter === '' || typeFilter === '{{ $cv->type }}') && (searchQuery === '' || {{ json_encode($plainQuestion) }}.includes(searchQuery.toLowerCase()))"
                                            class="hover:bg-gray-50/70 transition">
                                            <td class="px-4 py-3.5 whitespace-nowrap text-sm font-bold text-gray-500">
                                                {{ $idx + 1 }}
                                            </td>
                                            <td class="px-4 py-3.5 whitespace-nowrap text-xs">
                                                <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 font-semibold">
                                                    {{ $cv->type === 'multiple_choice' ? 'Pilihan Ganda' : Str::title(str_replace('_', ' ', $cv->type)) }}
                                                </span>
                                                @if($correctBadge)
                                                    <div class="text-[11px] text-emerald-700 font-semibold mt-1">Kunci: {{ $correctBadge }}</div>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3.5 text-sm text-gray-900">
                                                <div class="line-clamp-2 max-w-xl math-render-area text-sm text-gray-900 prose prose-sm">{!! \App\Support\HtmlSanitizer::clean($cv->content) !!}</div>
                                            </td>
                                            <td class="px-4 py-3.5 whitespace-nowrap">
                                                <span class="px-2 py-0.5 inline-flex text-xs leading-5 font-semibold rounded-full
                                                    {{ $question->status === 'PUBLISHED' ? 'bg-green-100 text-green-800' : '' }}
                                                    {{ $question->status === 'DRAFT' ? 'bg-gray-100 text-gray-800' : '' }}
                                                    {{ $question->status === 'REVIEW' ? 'bg-yellow-100 text-yellow-800' : '' }}
                                                    {{ $question->status === 'APPROVED' ? 'bg-blue-100 text-blue-800' : '' }}
                                                    {{ $question->status === 'ARCHIVED' ? 'bg-red-100 text-red-800' : '' }}">
                                                    {{ $question->status }}
                                                </span>
                                            </td>
                                            <td class="px-4 py-3.5 text-right text-sm font-medium align-middle">
                                                <div class="flex flex-wrap justify-end gap-1.5 min-w-[160px]">
                                                    @can('view', $question)
                                                        <a href="{{ route('questions.preview', $question) }}" class="px-2.5 py-1 text-xs font-medium rounded text-white bg-blue-600 hover:bg-blue-700">Preview</a>
                                                        <a href="{{ route('questions.history', $question) }}" class="px-2.5 py-1 text-xs font-medium rounded text-white bg-gray-600 hover:bg-gray-700">History</a>
                                                    @endcan
                                                    @can('update', $question)
                                                        @unless(auth()->user()->hasRole('kurikulum'))
                                                            <a href="{{ route('questions.edit', $question) }}" class="px-2.5 py-1 text-xs font-medium rounded text-white bg-indigo-600 hover:bg-indigo-700">Edit</a>
                                                        @endunless
                                                    @endcan
                                                    @can('publish', $question)
                                                        @unless(auth()->user()->hasRole('kurikulum'))
                                                            @if(in_array($question->status, ['DRAFT', 'REVIEW', 'APPROVED', 'ARCHIVED']))
                                                                <form action="{{ route('questions.publish', $question) }}" method="POST" class="m-0">
                                                                    @csrf
                                                                    <button type="submit" class="px-2.5 py-1 text-xs font-medium rounded text-white bg-green-600 hover:bg-green-700" onclick="return confirm('Publish soal ini?')">Publish</button>
                                                                </form>
                                                            @endif
                                                        @endunless
                                                    @endcan
                                                    @can('draft', $question)
                                                        @unless(auth()->user()->hasRole('kurikulum'))
                                                            @if(in_array($question->status, ['PUBLISHED', 'ARCHIVED']))
                                                                <form action="{{ route('questions.draft', $question) }}" method="POST" class="m-0">
                                                                    @csrf
                                                                    <button type="submit" class="px-2.5 py-1 text-xs font-medium rounded text-white bg-yellow-500 hover:bg-yellow-600" onclick="return confirm('Kembalikan soal ini ke Draft?')">Draft</button>
                                                                </form>
                                                            @endif
                                                        @endunless
                                                    @endcan
                                                    @can('delete', $question)
                                                        @unless(auth()->user()->hasRole('kurikulum'))
                                                            @if($question->status !== 'ARCHIVED')
                                                                <form action="{{ route('questions.destroy', $question) }}" method="POST" class="m-0">
                                                                    @csrf
                                                                    @method('DELETE')
                                                                    <button type="submit" class="px-2.5 py-1 text-xs font-medium rounded text-white bg-red-600 hover:bg-red-700" onclick="return confirm('Arsipkan soal ini?')">Archive</button>
                                                                </form>
                                                            @endif
                                                        @endunless
                                                    @endcan
                                                    @can('forceDelete', $question)
                                                        @unless(auth()->user()->hasRole('kurikulum'))
                                                            <form action="{{ route('questions.force_destroy', $question) }}" method="POST" class="m-0">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit" class="px-2.5 py-1 text-xs font-medium rounded text-white bg-red-900 hover:bg-red-950" onclick="return confirm('HAPUS PERMANEN soal ini?')">
                                                                    Hapus
                                                                </button>
                                                            </form>
                                                        @endunless
                                                    @endcan
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>

                            <!-- Mobile Cards -->
                            <div class="md:hidden space-y-3">
                                @foreach($questionBank->questions->values() as $idx => $question)
                                    @php
                                        $cv = $question->currentVersion;
                                        $plainQuestion = strtolower(strip_tags($cv->content ?? ''));
                                    @endphp
                                    <div x-show="(statusFilter === '' || statusFilter === '{{ $question->status }}') && (typeFilter === '' || typeFilter === '{{ $cv->type }}') && (searchQuery === '' || {{ json_encode($plainQuestion) }}.includes(searchQuery.toLowerCase()))"
                                         class="border border-gray-200 rounded-xl p-4 bg-white">
                                        <div class="flex justify-between items-start mb-2">
                                            <span class="px-2 py-0.5 text-xs font-semibold rounded-full {{ $question->status === 'PUBLISHED' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' }}">
                                                #{{ $idx + 1 }} &bull; {{ $question->status }}
                                            </span>
                                            <span class="text-xs text-blue-700 font-medium">{{ $cv->type === 'multiple_choice' ? 'Pilihan Ganda' : Str::title(str_replace('_', ' ', $cv->type)) }}</span>
                                        </div>
                                        <div class="text-sm text-gray-900 mb-3 line-clamp-3 math-render-area prose prose-sm">
                                            {!! \App\Support\HtmlSanitizer::clean($cv->content) !!}
                                        </div>
                                        <div class="flex flex-wrap justify-end gap-2 pt-2 border-t border-gray-100">
                                            @can('view', $question)
                                                <a href="{{ route('questions.preview', $question) }}" class="px-2.5 py-1 text-xs font-medium rounded text-white bg-blue-600">Preview</a>
                                            @endcan
                                            @can('update', $question)
                                                @unless(auth()->user()->hasRole('kurikulum'))
                                                    <a href="{{ route('questions.edit', $question) }}" class="px-2.5 py-1 text-xs font-medium rounded text-white bg-indigo-600">Edit</a>
                                                @endunless
                                            @endcan
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <div class="text-center py-10 text-gray-500 text-sm">
                            Belum ada soal. Klik <strong>Import Word</strong> atau <strong>Tambah Soal Manual</strong>.
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- MODAL IMPORT SOAL WORD (.DOCX) -->
        @can('update', $questionBank)
            @unless(auth()->user()->hasRole('kurikulum'))
                <div x-show="showImportModal"
                     x-transition.opacity
                     @keydown.escape.window="showImportModal = false"
                     class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 p-4 overflow-y-auto"
                     style="display: none;">
                    <div @click.outside="showImportModal = false"
                         class="bg-white rounded-2xl shadow-2xl border border-gray-200 max-w-xl w-full overflow-hidden my-8">
                        <div class="px-6 py-4 bg-sapta-900 text-white flex items-center justify-between">
                            <div>
                                <h3 class="text-base font-bold">Import Soal Pilihan Ganda (.docx)</h3>
                                <p class="text-xs text-sapta-200">{{ $questionBank->name }} ({{ $examTypeBadge }})</p>
                            </div>
                            <button type="button" @click="showImportModal = false" class="text-white/80 hover:text-white p-1">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>

                        <form action="{{ route('questions.import_word', $questionBank) }}" method="POST" enctype="multipart/form-data" class="p-6 space-y-4">
                            @csrf

                            <div class="p-3.5 rounded-xl bg-blue-50 border border-blue-200 flex items-center justify-between gap-3">
                                <div class="text-xs text-blue-900">
                                    <strong>Template Resmi (.docx)</strong> — mendukung Tabel Soal &amp; Equation Matematika Word.
                                </div>
                                <a href="{{ route('questions.word_template', $questionBank) }}"
                                   class="shrink-0 px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold rounded-lg">
                                    Download Template
                                </a>
                            </div>

                            <div class="text-xs text-gray-600 bg-gray-50 border border-gray-200 rounded-xl p-3 space-y-1">
                                <div><strong>Format Tabel:</strong> Kolom <code class="bg-white px-1 rounded border">No | Pertanyaan | Opsi A | Opsi B | Opsi C | Opsi D | Opsi E | Kunci</code></div>
                                <div><strong>Format Teks:</strong> <code class="bg-white px-1 rounded border">1. Soal...</code> lalu <code class="bg-white px-1 rounded border">A. ... D. ...</code> dan <code class="bg-white px-1 rounded border">Kunci: B</code></div>
                            </div>

                            <div>
                                <label class="block text-sm font-semibold text-gray-800 mb-1">Pilih File Word (.docx) *</label>
                                <input type="file" name="word_file" accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required
                                       class="block w-full text-sm text-gray-700 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-sapta-50 file:text-sapta-700 hover:file:bg-sapta-100 border border-gray-300 rounded-xl p-1.5">
                            </div>

                            <div>
                                <label class="block text-sm font-semibold text-gray-800 mb-1">Status Awal Soal</label>
                                <select name="initial_status" class="w-full text-sm border-gray-300 rounded-xl focus:ring-sapta-500 focus:border-sapta-500">
                                    <option value="PUBLISHED" selected>PUBLISHED (Langsung siap dipakai ujian)</option>
                                    <option value="DRAFT">DRAFT</option>
                                </select>
                            </div>

                            <div class="pt-3 border-t border-gray-100 flex items-center justify-end gap-2">
                                <button type="button" @click="showImportModal = false" class="px-4 py-2 rounded-lg border border-gray-300 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50">
                                    Batal
                                </button>
                                <button type="submit" class="px-5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-sm font-semibold text-white">
                                    Import Soal
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            @endunless
        @endcan
    </div>
</x-app-layout>
