<?php

namespace App\Http\Controllers;

use App\Models\QuestionBank;
use App\Models\Subject;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class QuestionBankController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', QuestionBank::class);
        $user = $request->user();

        $query = QuestionBank::with(['subject', 'teacher.user'])
            ->withCount('questions')
            ->withCount([
                'questions as published_questions_count' => fn ($q) => $q->where('status', 'PUBLISHED'),
            ]);

        // Guru only sees their own question banks
        if ($user->hasRole('guru')) {
            $query->where('teacher_id', $user->teacher?->id);
        } elseif ($request->filled('teacher_id')) {
            $query->where('teacher_id', $request->teacher_id);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->filled('subject_id')) {
            $query->where('subject_id', $request->subject_id);
        }

        if ($request->filled('grade')) {
            $query->where('grade', $request->grade);
        }

        if ($request->filled('year')) {
            $query->whereYear('created_at', (int) $request->year);
        }

        $allMatchingBanks = $query->latest()->get();

        if ($request->filled('exam_type')) {
            $targetType = strtoupper(trim((string) $request->exam_type));
            $allMatchingBanks = $allMatchingBanks->filter(
                fn (QuestionBank $b) => $b->exam_type_label === $targetType
            )->values();
        }

        if ($user->hasRole('guru') && $user->teacher) {
            $assignedSubjects = $user->teacher->subjects()->where('is_active', true)->orderBy('name')->get();
            $bankSubjectIds = $allMatchingBanks->pluck('subject_id')->unique();
            $extraSubjects = Subject::whereIn('id', $bankSubjectIds->diff($assignedSubjects->pluck('id')))->orderBy('name')->get();
            $subjects = $assignedSubjects->concat($extraSubjects)->values();
        } else {
            $subjects = Subject::where('is_active', true)->orderBy('name')->get();
        }

        // Build structured Subject -> [ASAS, ASTS, UMUM] grouping
        $banksBySubject = $allMatchingBanks->groupBy('subject_id');
        $displaySubjects = $request->filled('subject_id')
            ? $subjects->where('id', (int) $request->subject_id)->values()
            : $subjects;

        $hasActiveFilter = $request->filled('search')
            || $request->filled('subject_id')
            || $request->filled('exam_type')
            || $request->filled('grade')
            || $request->filled('year')
            || $request->filled('teacher_id');

        $subjectGroups = $displaySubjects->map(function (Subject $subject) use ($banksBySubject) {
            $subjectBanks = $banksBySubject->get($subject->id, collect());
            $asasBanks = $subjectBanks->filter(fn (QuestionBank $b) => $b->exam_type_label === 'ASAS')->values();
            $astsBanks = $subjectBanks->filter(fn (QuestionBank $b) => $b->exam_type_label === 'ASTS')->values();
            $otherBanks = $subjectBanks->reject(fn (QuestionBank $b) => in_array($b->exam_type_label, ['ASAS', 'ASTS'], true))->values();

            return [
                'subject' => $subject,
                'total_banks' => $subjectBanks->count(),
                'total_questions' => $subjectBanks->sum('questions_count'),
                'published_questions' => $subjectBanks->sum('published_questions_count'),
                'asas' => $asasBanks,
                'asts' => $astsBanks,
                'other' => $otherBanks,
                'latest_at' => $subjectBanks->max('created_at'),
            ];
        });

        // If filtering by search/type/grade/year/teacher, hide empty subject boxes so results stand out cleanly
        if ($hasActiveFilter && ! $request->filled('subject_id')) {
            $subjectGroups = $subjectGroups->filter(fn (array $g) => $g['total_banks'] > 0)->values();
        }

        // Available years & teachers for filter dropdowns
        $availableYears = QuestionBank::query()
            ->when($user->hasRole('guru'), fn ($q) => $q->where('teacher_id', $user->teacher?->id))
            ->selectRaw(' DISTINCT ' . (DB::getDriverName() === 'sqlite' ? "strftime('%Y', created_at)" : 'YEAR(created_at)') . ' as yr ')
            ->pluck('yr')
            ->filter()
            ->map(fn ($y) => (int) $y)
            ->push((int) now()->year)
            ->unique()
            ->sortDesc()
            ->values();

        $teachers = $user->hasRole('guru')
            ? collect()
            : \App\Models\Teacher::with('user')->get()->sortBy(fn ($t) => $t->user?->name ?? '')->values();

        return view('question_banks.index', [
            'banks' => $allMatchingBanks,
            'subjects' => $subjects,
            'subjectGroups' => $subjectGroups,
            'availableYears' => $availableYears,
            'teachers' => $teachers,
            'hasActiveFilter' => $hasActiveFilter,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', QuestionBank::class);
        
        if (auth()->user()->hasRole('guru') && auth()->user()->teacher) {
            $subjects = auth()->user()->teacher->subjects()->where('is_active', true)->get();
        } else {
            $subjects = Subject::where('is_active', true)->get();
        }
        
        $teachers = collect();
        if (!auth()->user()->teacher) {
            $teachers = \App\Models\Teacher::with('user')->get();
        }

        return view('question_banks.create', compact('subjects', 'teachers'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', QuestionBank::class);

        $validated = $request->validate([
            'subject_id' => 'required|exists:subjects,id',
            'exam_type' => 'nullable|in:ASAS,ASTS',
            'grade' => 'nullable|in:X,XI,XII',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);
        $validated['exam_type'] = $validated['exam_type'] ?? 'ASAS';

        // Default to the logged-in teacher if they are a guru, else must be specified or default
        $teacherId = auth()->user()->teacher?->id;
        if (!$teacherId && $request->filled('teacher_id') && auth()->user()->hasPermissionTo('users.update')) {
            $teacherId = $request->teacher_id;
        }

        abort_if(!$teacherId, 403, 'Anda tidak terdaftar sebagai guru/pengajar.');

        if (auth()->user()->hasRole('guru') && auth()->user()->teacher && auth()->user()->teacher->subjects()->exists()) {
            $ownsSubject = auth()->user()->teacher->subjects()->where('subjects.id', $validated['subject_id'])->exists();
            abort_unless($ownsSubject, 403, 'Anda tidak memiliki akses pengampu pada mata pelajaran ini.');
        }

        $validated['teacher_id'] = $teacherId;

        $bank = QuestionBank::create($validated);

        AuditLog::record(
            'question_bank.create',
            $bank,
            null,
            $bank->toArray(),
            'success',
            'Bank soal berhasil dibuat'
        );

        return redirect()->route('question_banks.show', $bank)->with('success', 'Bank soal berhasil dibuat.');
    }

    public function show(QuestionBank $questionBank): View
    {
        $this->authorize('view', $questionBank);
        $questionBank->load(['subject', 'teacher.user', 'questions.currentVersion.options']);
        return view('question_banks.show', compact('questionBank'));
    }

    public function edit(QuestionBank $questionBank): View
    {
        $this->authorize('update', $questionBank);
        if (auth()->user()->hasRole('guru') && auth()->user()->teacher) {
            $subjects = auth()->user()->teacher->subjects()->where('is_active', true)->get();
        } else {
            $subjects = Subject::where('is_active', true)->get();
        }
        
        $teachers = collect();
        if (!auth()->user()->teacher) {
            $teachers = \App\Models\Teacher::with('user')->get();
        }

        return view('question_banks.edit', compact('questionBank', 'subjects', 'teachers'));
    }

    public function update(Request $request, QuestionBank $questionBank): RedirectResponse
    {
        $this->authorize('update', $questionBank);

        $validated = $request->validate([
            'subject_id' => 'required|exists:subjects,id',
            'exam_type' => 'nullable|in:ASAS,ASTS',
            'grade' => 'nullable|in:X,XI,XII',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);
        $validated['exam_type'] = $validated['exam_type'] ?? 'ASAS';

        if (auth()->user()->hasRole('guru') && auth()->user()->teacher && auth()->user()->teacher->subjects()->exists()) {
            $ownsSubject = auth()->user()->teacher->subjects()->where('subjects.id', $validated['subject_id'])->exists();
            abort_unless($ownsSubject, 403, 'Anda tidak memiliki akses pengampu pada mata pelajaran ini.');
        }

        $oldData = $questionBank->toArray();
        $questionBank->update($validated);

        AuditLog::record(
            'question_bank.update',
            $questionBank,
            $oldData,
            $questionBank->fresh()->toArray(),
            'success',
            'Informasi bank soal diperbarui'
        );

        return redirect()->route('question_banks.show', $questionBank)->with('success', 'Bank soal berhasil diperbarui.');
    }

    public function destroy(QuestionBank $questionBank): RedirectResponse
    {
        $this->authorize('delete', $questionBank);
        
        $oldData = $questionBank->toArray();
        $questionBank->delete(); // Soft delete

        AuditLog::record(
            'question_bank.archive',
            $questionBank,
            $oldData,
            null,
            'success',
            'Bank soal diarsipkan'
        );

        return redirect()->route('question_banks.index')->with('success', 'Bank soal berhasil diarsipkan.');
    }

    public function forceDestroy(QuestionBank $questionBank): RedirectResponse
    {
        $this->authorize('forceDelete', $questionBank);

        $bankName = $questionBank->name;

        // Hapus semua soal & media terkait terlebih dahulu
        foreach ($questionBank->questions as $question) {
            foreach ($question->versions as $version) {
                $version->options()->delete();
                $version->delete();
            }
            $question->forceDelete();
        }

        $questionBank->forceDelete();

        AuditLog::record(
            'question_bank.force_delete',
            null,
            ['name' => $bankName],
            null,
            'success',
            'Bank soal dihapus permanen oleh Super Admin'
        );

        return redirect()->route('question_banks.index')->with('success', "Bank soal \"{$bankName}\" berhasil dihapus permanen.");
    }
}
