<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use Illuminate\Http\Request;

class ExamResultController extends Controller
{
    public function index(Request $request, Exam $exam)
    {
        if ($request->user()->cannot('viewResults', $exam)) {
            abort(403);
        }

        // Proactively auto-submit & grade any expired attempts for this exam
        app(\App\Services\ExamAttemptService::class)->finalizeExpiredAttempts($exam->id);

        $attemptsQuery = $exam->attempts()
            ->with(['student.user', 'student.schoolClass'])
            ->whereIn('status', ['SUBMITTED', 'AUTO_SUBMITTED', 'IN_PROGRESS']);

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $attemptsQuery->whereHas('student', function ($q) use ($s) {
                $q->where('nis', 'like', "%{$s}%")
                  ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$s}%"));
            });
        }
        if ($request->filled('school_class_id')) {
            $attemptsQuery->whereHas('student', fn ($q) => $q->where('school_class_id', $request->school_class_id));
        }
        if ($request->filled('status')) {
            $attemptsQuery->where('status', $request->status);
        }

        $summaryBase = $exam->attempts()->whereIn('status', ['SUBMITTED', 'AUTO_SUBMITTED']);
        $summary = [
            'finished' => (clone $summaryBase)->count(),
            'in_progress' => $exam->attempts()->where('status', 'IN_PROGRESS')->count(),
            'avg' => (clone $summaryBase)->where('max_total_score', '>', 0)->get()
                ->avg(fn ($a) => $a->total_score / $a->max_total_score * 100),
            'waiting_manual' => $exam->attempts()->where('grading_status', 'WAITING_MANUAL')->count(),
        ];

        $classes = \App\Models\SchoolClass::whereIn(
            'id',
            \App\Models\Student::whereIn('id', $exam->attempts()->pluck('student_id'))->pluck('school_class_id')
        )->orderBy('name')->get();

        $attempts = $attemptsQuery
            ->orderByRaw("CASE WHEN status IN ('SUBMITTED', 'AUTO_SUBMITTED') THEN 1 ELSE 2 END")
            ->latest('updated_at')
            ->paginate(25)
            ->withQueryString();

        return view('exams.results.index', [
            'exam' => $exam,
            'attempts' => $attempts,
            'summary' => $summary,
            'classes' => $classes,
        ]);
    }

    public function publishResults(Request $request, Exam $exam)
    {
        if ($request->user()->cannot('publishResults', $exam)) {
            abort(403);
        }

        // Additional check: Ensure all attempts are graded before publishing (optional, but good practice)
        $ungraded = $exam->attempts()->where('grading_status', 'WAITING_MANUAL')->count();
        if ($ungraded > 0) {
            return back()->with('error', 'Tidak dapat mempublikasi nilai. Terdapat ' . $ungraded . ' jawaban yang perlu dikoreksi manual.');
        }

        $exam->update([
            'results_published_at' => now(),
        ]);

        \App\Models\AuditLog::record(
            'results_published',
            $exam,
            null,
            null,
            'success',
            'User published results for exam'
        );

        return back()->with('success', 'Nilai ujian berhasil dipublikasikan. Siswa sekarang dapat melihat nilai mereka.');
    }
}
