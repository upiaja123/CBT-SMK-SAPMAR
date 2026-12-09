<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamParticipant;
use App\Models\ExamQuestion;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExamBuilderController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Exam::class);
        $user = $request->user();

        $query = Exam::with(['subject', 'creator', 'participants.schoolClass'])
            ->withCount(['examQuestions', 'attempts']);

        if ($user->hasRole('guru')) {
            $query->where(function ($q) use ($user) {
                $q->where('created_by', $user->id);
                if ($user->teacher) {
                    $q->orWhereHas('subject.teachers', function ($subQ) use ($user) {
                        $subQ->where('teachers.id', $user->teacher->id);
                    });
                }
            });
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhere('token', 'like', "%{$search}%");
            });
        }

        if ($request->filled('subject_id')) {
            $query->where('subject_id', $request->subject_id);
        }

        if ($request->filled('grade')) {
            $query->where('grade', $request->grade);
        }

        if ($request->filled('school_class_id')) {
            $classId = (int) $request->school_class_id;
            $query->whereHas('participants', fn ($q) => $q->where('school_class_id', $classId));
        }

        if ($request->filled('year')) {
            $yr = (int) $request->year;
            $query->where(function ($q) use ($yr) {
                $q->whereYear('start_at', $yr)
                  ->orWhere(function ($q2) use ($yr) {
                      $q2->whereNull('start_at')->whereYear('created_at', $yr);
                  });
            });
        }

        if ($request->filled('date')) {
            $query->whereDate('start_at', $request->date);
        }

        $allExams = $query->orderByDesc('start_at')->orderByDesc('created_at')->get();

        if ($request->filled('exam_type')) {
            $targetType = strtoupper(trim((string) $request->exam_type));
            $allExams = $allExams->filter(fn (Exam $e) => $e->exam_type_label === $targetType)->values();
        }

        if ($request->filled('status')) {
            $statusFilter = strtoupper(trim((string) $request->status));
            $allExams = $allExams->filter(fn (Exam $e) => $e->dynamic_status === $statusFilter)->values();
        }

        // Separate Active / Upcoming / Draft vs Past / Ended / Old Exams
        $activeAndUpcomingExams = $allExams->reject(fn (Exam $e) => $e->is_past_exam)
            ->sortBy(function (Exam $e) {
                $priority = match ($e->dynamic_status) {
                    'ONGOING', 'OPEN' => 1,
                    'SCHEDULED' => 2,
                    'PAUSED' => 3,
                    'DRAFT', 'REVIEW' => 4,
                    default => 5,
                };
                $ts = $e->start_at?->timestamp ?? $e->created_at?->timestamp ?? 0;
                return sprintf('%d-%012d', $priority, $priority <= 2 ? $ts : (999999999999 - $ts));
            })
            ->values();

        $pastExams = $allExams->filter(fn (Exam $e) => $e->is_past_exam)
            ->sortByDesc(fn (Exam $e) => $e->end_at?->timestamp ?? $e->created_at?->timestamp ?? 0)
            ->values();

        if ($user->hasRole('guru') && $user->teacher) {
            $subjects = $user->teacher->subjects()->where('is_active', true)->orderBy('name')->get();
            $classes = $user->teacher->classes()->orderBy('name')->get();
        } else {
            $subjects = \App\Models\Subject::where('is_active', true)->orderBy('name')->get();
            $classes = \App\Models\SchoolClass::orderBy('name')->get();
        }

        $yearExpr = DB::getDriverName() === 'sqlite' ? "strftime('%Y', COALESCE(start_at, created_at))" : 'YEAR(COALESCE(start_at, created_at))';
        $availableYears = Exam::query()
            ->selectRaw("DISTINCT {$yearExpr} as yr")
            ->pluck('yr')
            ->filter()
            ->map(fn ($y) => (int) $y)
            ->push((int) now()->year)
            ->unique()
            ->sortDesc()
            ->values();

        $hasActiveFilter = $request->hasAny(['search', 'subject_id', 'exam_type', 'grade', 'school_class_id', 'year', 'date', 'status'])
            && collect($request->only(['search', 'subject_id', 'exam_type', 'grade', 'school_class_id', 'year', 'date', 'status']))->filter(fn ($v) => filled($v))->isNotEmpty();

        return view('exams.index', [
            'exams' => $allExams,
            'activeExams' => $activeAndUpcomingExams,
            'pastExams' => $pastExams,
            'subjects' => $subjects,
            'classes' => $classes,
            'availableYears' => $availableYears,
            'hasActiveFilter' => $hasActiveFilter,
        ]);
    }

    public function create()
    {
        $this->authorize('create', Exam::class);
        if (auth()->user()->hasRole('guru') && auth()->user()->teacher) {
            $subjects = auth()->user()->teacher->subjects()->where('is_active', true)->get();
            $classes = auth()->user()->teacher->classes()->with('major')->get();
            $students = \App\Models\Student::whereIn('school_class_id', $classes->pluck('id'))->with('user', 'schoolClass')->get();
        } else {
            $subjects = \App\Models\Subject::where('is_active', true)->get();
            $classes = \App\Models\SchoolClass::with('major')->get();
            $students = \App\Models\Student::with('user', 'schoolClass')->get();
        }
        
        // Only load question banks user has access to
        $banksQuery = \App\Models\QuestionBank::with([
            'questions' => function ($q) {
                $q->orderBy('id', 'asc');
            },
            'questions.currentVersion.options',
            'subject'
        ]);
        if (auth()->user()->hasRole('guru')) {
            $banksQuery->where('teacher_id', auth()->user()->teacher?->id);
        }
        $banks = $banksQuery->get();

        return view('exams.builder', compact('subjects', 'classes', 'students', 'banks'));
    }

    public function store(Request $request)
    {
        $this->authorize('create', Exam::class);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'code' => 'required|string|unique:exams,code',
            'subject_id' => 'required|exists:subjects,id',
            'description' => 'nullable|string',
            'exam_type' => 'nullable|string',
            'grade' => 'nullable|in:X,XI,XII',
            'duration' => 'required|integer|min:1',
            'start_at' => 'required|date',
            'end_at' => 'required|date|after_or_equal:start_at',
            'random_question' => 'boolean',
            'random_option' => 'boolean',
            'review_summary' => 'boolean',
        ]);

        $this->ensureTeacherOwnsSubject($request->user(), (int) $validated['subject_id']);

        $validated['exam_type'] = !empty($validated['exam_type']) ? strtoupper(trim($validated['exam_type'])) : 'ASAS';
        $validated['token'] = strtoupper(Str::random(6));
        $validated['status'] = 'DRAFT';
        $validated['created_by'] = auth()->id();

        $exam = Exam::create($validated);

        AuditLog::record('exam.create', $exam, null, $exam->toArray(), 'success', 'Ujian dibuat');

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Ujian berhasil dibuat.',
                'exam' => $exam
            ]);
        }

        return redirect()->route('exams.show', $exam)->with('success', 'Ujian berhasil dibuat.');
    }

    public function show(Exam $exam)
    {
        $this->authorize('view', $exam);
        $exam->load(['subject', 'participants.schoolClass', 'participants.student.user', 'examQuestions.questionVersion.question']);
        return view('exams.show', compact('exam'));
    }

    public function edit(Exam $exam)
    {
        $this->authorize('update', $exam);

        if (auth()->user()->hasRole('guru') && auth()->user()->teacher) {
            $subjects = auth()->user()->teacher->subjects()->where('is_active', true)->get();
        } else {
            $subjects = \App\Models\Subject::where('is_active', true)->get();
        }
        if (auth()->user()->hasRole('guru') && auth()->user()->teacher) {
            $classes = auth()->user()->teacher->classes()->with('major')->get();
            $students = \App\Models\Student::whereIn('school_class_id', $classes->pluck('id'))->with('user', 'schoolClass')->get();
        } else {
            $classes = \App\Models\SchoolClass::with('major')->get();
            $students = \App\Models\Student::with('user', 'schoolClass')->get();
        }
        
        $banksQuery = \App\Models\QuestionBank::with([
            'questions' => function ($q) {
                $q->orderBy('id', 'asc');
            },
            'questions.currentVersion.options',
            'subject'
        ]);
        if (auth()->user()->hasRole('guru')) {
            $banksQuery->where('teacher_id', auth()->user()->teacher?->id);
        }
        $banks = $banksQuery->get();

        $exam->load(['participants', 'examQuestions.questionVersion']);

        return view('exams.builder', compact('exam', 'subjects', 'classes', 'students', 'banks'));
    }

    public function update(Request $request, Exam $exam)
    {
        $this->authorize('update', $exam);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'code' => 'required|string|unique:exams,code,' . $exam->id,
            'subject_id' => 'required|exists:subjects,id',
            'description' => 'nullable|string',
            'exam_type' => 'nullable|string',
            'grade' => 'nullable|in:X,XI,XII',
            'duration' => 'required|integer|min:1',
            'start_at' => 'required|date',
            'end_at' => 'required|date|after_or_equal:start_at',
            'random_question' => 'boolean',
            'random_option' => 'boolean',
            'review_summary' => 'boolean',
        ]);

        $this->ensureTeacherOwnsSubject($request->user(), (int) $validated['subject_id']);

        $validated['exam_type'] = !empty($validated['exam_type']) ? strtoupper(trim($validated['exam_type'])) : ($exam->exam_type ?: 'ASAS');
        $oldValues = $exam->only(['title', 'subject_id', 'exam_type', 'duration', 'start_at', 'end_at', 'review_summary']);
        $exam->update($validated);

        AuditLog::record('exam.update', $exam, $oldValues, $exam->only(['title', 'subject_id', 'exam_type', 'duration', 'start_at', 'end_at', 'review_summary']), 'success', 'Informasi dasar ujian diperbarui');

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Ujian berhasil diperbarui.',
                'exam' => $exam
            ]);
        }

        return redirect()->route('exams.show', $exam)->with('success', 'Ujian berhasil diperbarui.');
    }

    public function updateParticipants(Request $request, Exam $exam)
    {
        $this->authorize('update', $exam);

        if (!in_array($exam->status, ['DRAFT', 'PAUSED'])) {
            abort(403, 'Peserta tidak dapat diubah karena ujian sudah berjalan atau dipublikasikan. (Jeda ujian terlebih dahulu)');
        }

        $maxParticipantsBatch = (int) config('security.bulk_limits.max_exam_participants_batch', 500);

        $validated = $request->validate([
            'school_class_ids' => 'nullable|array|max:100',
            'school_class_ids.*' => 'exists:school_classes,id',
            'student_ids' => "nullable|array|max:{$maxParticipantsBatch}",
            'student_ids.*' => 'exists:students,id',
        ]);

        DB::transaction(function () use ($validated, $exam) {
            // Delete existing
            $exam->participants()->delete();

            if (!empty($validated['school_class_ids'])) {
                foreach ($validated['school_class_ids'] as $classId) {
                    ExamParticipant::create([
                        'exam_id' => $exam->id,
                        'school_class_id' => $classId,
                    ]);
                }
            }

            if (!empty($validated['student_ids'])) {
                foreach ($validated['student_ids'] as $studentId) {
                    ExamParticipant::create([
                        'exam_id' => $exam->id,
                        'student_id' => $studentId,
                    ]);
                }
            }
        });

        AuditLog::record('exam.participants_updated', $exam, null, $validated, 'success', 'Peserta ujian diperbarui');

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Peserta berhasil diperbarui.']);
        }

        return back()->with('success', 'Peserta berhasil diperbarui.');
    }

    public function updateQuestions(Request $request, Exam $exam)
    {
        $this->authorize('update', $exam);

        if (!in_array($exam->status, ['DRAFT', 'PAUSED'])) {
            abort(403, 'Soal tidak dapat diubah karena ujian sudah berjalan atau dipublikasikan. (Jeda ujian terlebih dahulu)');
        }

        $maxExamQuestions = (int) config('security.bulk_limits.max_exam_questions', 200);

        $validated = $request->validate([
            'questions' => "required|array|max:{$maxExamQuestions}",
            'questions.*.question_version_id' => 'required|exists:question_versions,id',
            'questions.*.order' => 'required|integer',
            'questions.*.weight' => 'required|numeric|min:0',
        ]);

        $requestedVersionIds = collect($validated['questions'])
            ->pluck('question_version_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $versions = \App\Models\QuestionVersion::with('question.questionBank')
            ->whereIn('id', $requestedVersionIds)
            ->get();

        if ($versions->count() !== $requestedVersionIds->count()) {
            abort(403, 'Terdapat versi soal yang tidak valid.');
        }

        foreach ($versions as $qv) {
            if (!$qv->question || !$request->user()->can('view', $qv->question)) {
                abort(403, 'Anda tidak diizinkan menambahkan soal dari bank soal milik guru lain.');
            }
        }

        DB::transaction(function () use ($validated, $exam) {
            $exam->examQuestions()->delete();

            foreach ($validated['questions'] as $q) {
                ExamQuestion::create([
                    'exam_id' => $exam->id,
                    'question_version_id' => $q['question_version_id'],
                    'order' => $q['order'],
                    'weight' => $q['weight'],
                ]);
            }
        });

        AuditLog::record('exam.questions_updated', $exam, null, $validated, 'success', 'Soal ujian diperbarui');

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Soal berhasil diperbarui.']);
        }

        return back()->with('success', 'Soal berhasil diperbarui.');
    }

    public function publish(Request $request, Exam $exam)
    {
        $this->authorize('publish', $exam);

        if ($exam->status !== 'DRAFT') {
            abort(403, 'Ujian ini sudah dipublikasi atau tidak dalam status draft.');
        }

        // Validate that exam has questions and participants
        if ($exam->examQuestions()->count() === 0) {
            return back()->with('error', 'Tidak dapat mempublikasi ujian: Belum ada soal yang ditambahkan.');
        }

        // If you want to strictly require participants before publish:
        // if ($exam->participants()->count() === 0) {
        //     return back()->with('error', 'Tidak dapat mempublikasi ujian: Belum ada peserta yang diatur.');
        // }

        $exam->update([
            'status' => 'PUBLISHED'
        ]);

        AuditLog::record('exam.published', $exam, null, null, 'success', 'Ujian dipublikasikan');

        return redirect()->route('exams.index')->with('success', 'Ujian berhasil dipublikasikan dan sekarang dapat diakses oleh peserta pada jadwal yang ditentukan.');
    }

    public function pause(Request $request, Exam $exam)
    {
        $this->authorize('pause', $exam);

        if ($exam->status !== 'PUBLISHED') {
            abort(403, 'Hanya ujian yang sudah dipublikasikan yang dapat dijeda.');
        }

        $exam->update(['status' => 'PAUSED']);

        AuditLog::record('exam.paused', $exam, null, null, 'success', 'Ujian dijeda oleh panitia');

        return back()->with('success', 'Ujian berhasil dijeda. Siswa tidak dapat mengirim jawaban saat ini. Anda dapat mengedit soal/peserta sekarang.');
    }

    public function unpause(Request $request, Exam $exam)
    {
        $this->authorize('pause', $exam);

        if ($exam->status !== 'PAUSED') {
            abort(403, 'Hanya ujian yang sedang dijeda yang dapat dilanjutkan.');
        }

        $exam->update(['status' => 'PUBLISHED']);

        AuditLog::record('exam.unpaused', $exam, null, null, 'success', 'Ujian dilanjutkan oleh panitia');

        return back()->with('success', 'Ujian berhasil dilanjutkan.');
    }

    public function updateSusulan(Request $request, Exam $exam)
    {
        $this->authorize('update', $exam);

        $validated = $request->validate([
            'student_id' => 'required|exists:students,id',
            'susulan_start_at' => 'nullable|date',
            'susulan_end_at' => 'required|date|after_or_equal:susulan_start_at',
        ]);

        // Delete any existing susulan for this student
        ExamParticipant::where('exam_id', $exam->id)
            ->where('student_id', $validated['student_id'])
            ->where('is_susulan', true)
            ->delete();

        // Create the susulan participant entry
        ExamParticipant::create([
            'exam_id' => $exam->id,
            'student_id' => $validated['student_id'],
            'is_susulan' => true,
            'susulan_start_at' => $validated['susulan_start_at'],
            'susulan_end_at' => $validated['susulan_end_at'],
        ]);

        AuditLog::record('exam.susulan_assigned', $exam, null, $validated, 'success', 'Peserta ditambahkan untuk ujian susulan');

        return back()->with('success', 'Jadwal susulan berhasil diatur untuk siswa tersebut.');
    }

    public function addEkstra(Request $request, Exam $exam)
    {
        $this->authorize('update', $exam);

        if (!in_array($exam->status, ['DRAFT', 'PAUSED'])) {
            abort(403, 'Peserta tidak dapat ditambahkan karena ujian sudah berjalan atau dipublikasikan. (Jeda ujian terlebih dahulu)');
        }

        $validated = $request->validate([
            'student_id' => 'required|exists:students,id',
        ]);

        // Check if already exists
        $exists = ExamParticipant::where('exam_id', $exam->id)
            ->where('student_id', $validated['student_id'])
            ->where('is_susulan', false)
            ->exists();

        if ($exists) {
            return back()->with('error', 'Siswa tersebut sudah terdaftar sebagai peserta ekstra.');
        }

        ExamParticipant::create([
            'exam_id' => $exam->id,
            'student_id' => $validated['student_id'],
            'is_susulan' => false,
        ]);

        AuditLog::record('exam.ekstra_added', $exam, null, $validated, 'success', 'Siswa ekstra ditambahkan');

        return back()->with('success', 'Siswa ekstra berhasil ditambahkan.');
    }

    public function removeParticipant(Request $request, Exam $exam, ExamParticipant $participant)
    {
        \Illuminate\Support\Facades\Log::info("removeParticipant hit", ['exam_id' => $exam->id, 'participant_id' => $participant->id]);
        
        $this->authorize('update', $exam);

        if ($participant->exam_id !== $exam->id) {
            \Illuminate\Support\Facades\Log::warning("removeParticipant 404", ['participant_exam_id' => $participant->exam_id]);
            abort(404);
        }

        // Only allow removing if exam is DRAFT/PAUSED, or if it's a susulan (susulan can be managed anytime)
        if (!$participant->is_susulan && !in_array($exam->status, ['DRAFT', 'PAUSED'])) {
            \Illuminate\Support\Facades\Log::warning("removeParticipant 403", ['is_susulan' => $participant->is_susulan, 'status' => $exam->status]);
            abort(403, 'Peserta normal/ekstra hanya dapat dihapus saat ujian berstatus DRAFT atau PAUSED.');
        }

        $res = $participant->delete();
        \Illuminate\Support\Facades\Log::info("removeParticipant deleted", ['result' => $res]);

        AuditLog::record('exam.participant_removed', $exam, null, ['participant_id' => $participant->id], 'success', 'Peserta dihapus dari ujian');

        return back()->with('success', 'Peserta berhasil dihapus.');
    }

    public function forceDestroy(Exam $exam)
    {
        $this->authorize('forceDelete', $exam);

        $examTitle = $exam->title;

        DB::transaction(function () use ($exam) {
            // Hapus semua data terkait ujian
            $exam->participants()->delete();
            $exam->questions()->delete();
            $exam->attempts()->each(function ($attempt) {
                $attempt->answers()->delete();
                $attempt->integrityEvents()->delete();
                $attempt->delete();
            });
            $exam->forceDelete();
        });

        AuditLog::record(
            'exam.force_delete',
            null,
            ['title' => $examTitle],
            null,
            'success',
            'Ujian dihapus permanen oleh Super Admin'
        );

        return redirect()->route('exams.index')->with('success', "Ujian \"{$examTitle}\" berhasil dihapus permanen.");
    }

    public function regenerateToken(Request $request, Exam $exam)
    {
        if (! $request->user()->can('update', $exam) && ! $request->user()->can('schedule', $exam)) {
            abort(403, 'Anda tidak berwenang mengubah token ujian ini.');
        }

        $exam->update([
            'token' => strtoupper(Str::random(6)),
        ]);

        AuditLog::record(
            'exam.token_regenerated',
            $exam,
            null,
            ['exam_id' => $exam->id],
            'success',
            'Token ujian diregenerasi ulang'
        );

        return back()->with('success', 'Token ujian berhasil diperbarui.');
    }

    private function ensureTeacherOwnsSubject(\App\Models\User $user, int $subjectId): void
    {
        if ($user->hasRole('guru') && $user->teacher && $user->teacher->subjects()->exists()) {
            $ownsSubject = $user->teacher->subjects()->where('subjects.id', $subjectId)->exists();
            abort_unless($ownsSubject, 403, 'Anda tidak memiliki akses pengampu pada mata pelajaran ini.');
        }
    }
}
