<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        app(\App\Services\ExamAttemptService::class)->finalizeExpiredAttempts(
            null,
            $user->hasRole('siswa') ? $user->student?->id : null
        );

        if ($user->hasRole('siswa')) {
            $attemptsQuery = \App\Models\ExamAttempt::with(['exam.subject', 'exam.creator'])
                ->where('student_id', $user->student->id ?? null)
                ->whereIn('status', ['SUBMITTED', 'AUTO_SUBMITTED', 'FINALIZED']);

            if ($request->filled('search')) {
                $s = trim((string) $request->search);
                $attemptsQuery->whereHas('exam', fn ($q) => $q->where('title', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"));
            }
            if ($request->filled('subject_id')) {
                $attemptsQuery->whereHas('exam', fn ($q) => $q->where('subject_id', $request->subject_id));
            }
            if ($request->filled('exam_type')) {
                $t = strtoupper((string) $request->exam_type);
                $attemptsQuery->whereHas('exam', function ($q) use ($t) {
                    if ($t === 'ASAS') {
                        $q->whereIn('exam_type', ['ASAS', 'UAS', 'PAS', 'PAT', 'SAS'])
                          ->orWhere('title', 'like', '%ASAS%');
                    } elseif ($t === 'ASTS') {
                        $q->whereIn('exam_type', ['ASTS', 'UTS', 'PTS', 'STS'])
                          ->orWhere('title', 'like', '%ASTS%');
                    } else {
                        $q->where('exam_type', $t);
                    }
                });
            }

            $attempts = $attemptsQuery->orderBy('updated_at', 'desc')->paginate(15)->withQueryString();
            $subjects = \App\Models\Subject::whereIn(
                'id',
                \App\Models\Exam::whereHas('attempts', fn ($q) => $q->where('student_id', $user->student->id ?? null))->pluck('subject_id')
            )->orderBy('name')->get();

            return view('reports.student', compact('attempts', 'subjects'));
        }

        $query = Exam::with(['subject', 'creator'])
            ->where('status', '!=', 'DRAFT')
            ->withCount('attempts as total_participants')
            ->withCount(['attempts as finished_participants' => function ($q) {
                $q->whereIn('status', ['SUBMITTED', 'AUTO_SUBMITTED', 'FINALIZED']);
            }]);

        if ($user->hasRole('guru')) {
            $query->where(function ($q) use ($user) {
                $q->where('created_by', $user->id);
                if ($user->teacher) {
                    $q->orWhereHas('subject.teachers', fn ($subQ) => $subQ->where('teachers.id', $user->teacher->id));
                }
            });
        } elseif (! $user->hasAnyRole(['super_admin', 'kurikulum'])) {
            abort(403, 'Akses ditolak.');
        }

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $query->where(fn ($q) => $q->where('title', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"));
        }
        if ($request->filled('subject_id')) {
            $query->where('subject_id', $request->subject_id);
        }
        if ($request->filled('grade')) {
            $query->where('grade', $request->grade);
        }
        if ($request->filled('year')) {
            $query->whereYear('start_at', (int) $request->year);
        }

        $exams = $query->orderByDesc('start_at')->get();

        if ($request->filled('exam_type')) {
            $t = strtoupper((string) $request->exam_type);
            $exams = $exams->filter(fn (Exam $e) => $e->exam_type_label === $t)->values();
        }
        if ($request->input('publish') === 'published') {
            $exams = $exams->whereNotNull('results_published_at')->values();
        } elseif ($request->input('publish') === 'pending') {
            $exams = $exams->whereNull('results_published_at')->values();
        }

        $subjects = ($user->hasRole('guru') && $user->teacher)
            ? $user->teacher->subjects()->orderBy('name')->get()
            : \App\Models\Subject::where('is_active', true)->orderBy('name')->get();

        $yearExpr = DB::getDriverName() === 'sqlite' ? "strftime('%Y', start_at)" : 'YEAR(start_at)';
        $availableYears = Exam::whereNotNull('start_at')->selectRaw("DISTINCT {$yearExpr} as yr")
            ->pluck('yr')->filter()->map(fn ($y) => (int) $y)->push((int) now()->year)->unique()->sortDesc()->values();

        $hasActiveFilter = collect($request->only(['search', 'subject_id', 'grade', 'year', 'exam_type', 'publish']))
            ->filter(fn ($v) => filled($v))->isNotEmpty();

        return view('reports.index', [
            'exams' => $exams,
            'activeExams' => $exams->reject(fn (Exam $e) => $e->is_past_exam)->values(),
            'pastExams' => $exams->filter(fn (Exam $e) => $e->is_past_exam)->values(),
            'subjects' => $subjects,
            'availableYears' => $availableYears,
            'hasActiveFilter' => $hasActiveFilter,
        ]);
    }
}
