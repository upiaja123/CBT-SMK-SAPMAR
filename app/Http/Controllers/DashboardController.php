<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Exam;
use App\Models\QuestionBank;
use App\Models\Question;
use App\Models\ExamAttempt;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = auth()->user();
        
        $stats = [];
        $view = 'dashboard.index';

        if ($user->hasRole('super_admin') || $user->hasRole('kurikulum')) {
            $stats = $this->getAdminStats();
            $view = 'dashboard.admin';
        } elseif ($user->hasRole('guru')) {
            $stats = $this->getGuruStats($user);
            $view = 'dashboard.guru';
        } elseif ($user->hasRole('proktor')) {
            $stats = $this->getProktorStats($user);
            $view = 'dashboard.proktor';
        } elseif ($user->hasRole('siswa')) {
            $stats = $this->getSiswaStats($user);
            $view = 'dashboard.siswa';
        } else {
            $view = 'dashboard';
        }

        return view($view, compact('stats'));
    }

    private function getAdminStats(): array
    {
        return [
            'total_users' => User::count(),
            'total_students' => Student::count(),
            'total_teachers' => Teacher::count(),
            'active_exams' => Exam::where('status', 'PUBLISHED')->where('start_at', '<=', now())->where('end_at', '>=', now())->count(),
            'total_question_banks' => QuestionBank::count(),
            'total_questions' => Question::count(),
            'ongoing_attempts' => ExamAttempt::where('status', 'IN_PROGRESS')->count(),
            'recent_exams' => Exam::with('subject')->latest()->take(5)->get(),
        ];
    }

    private function getGuruStats(User $user): array
    {
        $teacherId = $user->teacher?->id;
        
        $myBanks = QuestionBank::where('teacher_id', $teacherId)->get();
        $bankIds = $myBanks->pluck('id');
        
        return [
            'my_question_banks' => $myBanks->count(),
            'my_questions' => Question::whereIn('question_bank_id', $bankIds)->count(),
            'my_exams' => Exam::where('created_by', $user->id)->count(),
            'active_exams' => Exam::where('created_by', $user->id)->where('status', 'PUBLISHED')->where('start_at', '<=', now())->where('end_at', '>=', now())->count(),
            'recent_banks' => $myBanks->sortByDesc('created_at')->take(5),
        ];
    }

    private function getProktorStats(User $user): array
    {
        $assignedExamIds = \App\Models\ProctorExamAssignment::where('proctor_id', $user->id)
            ->where('active', true)
            ->pluck('exam_id');

        return [
            'active_exams' => Exam::whereIn('id', $assignedExamIds)
                ->where('status', 'PUBLISHED')
                ->where('start_at', '<=', now())
                ->where('end_at', '>=', now())
                ->count(),
            'ongoing_attempts' => ExamAttempt::whereIn('exam_id', $assignedExamIds)
                ->where('status', 'IN_PROGRESS')
                ->count(),
            'recent_exams' => Exam::with('subject')
                ->whereIn('id', $assignedExamIds)
                ->where('status', 'PUBLISHED')
                ->latest()
                ->take(5)
                ->get(),
        ];
    }

    private function getSiswaStats(User $user): array
    {
        $student = $user->student;

        if ($student) {
            app(\App\Services\ExamAttemptService::class)->finalizeExpiredAttempts(null, $student->id);
        }

        $availableExams = Exam::where(function ($accessQ) use ($student) {
                $accessQ->whereHas('participants', function ($q) use ($student) {
                    $q->where(function ($q2) use ($student) {
                        $q2->where('student_id', $student?->id)
                           ->orWhere('school_class_id', $student?->school_class_id);
                    });
                })->orWhereHas('attempts', function ($q) use ($student) {
                    $q->where('student_id', $student?->id);
                });
            })
            ->where(function ($q) use ($student) {
                $q->where(function ($activeQ) use ($student) {
                    $activeQ->whereIn('status', ['PUBLISHED', 'PAUSED'])
                        ->where(function ($timeQ) use ($student) {
                            $timeQ->where('end_at', '>=', now())
                                ->orWhereHas('participants', function ($q2) use ($student) {
                                    $q2->where('student_id', $student?->id)
                                        ->where('is_susulan', true)
                                        ->where('susulan_end_at', '>=', now());
                                });
                        });
                })->orWhere(function ($historyQ) use ($student) {
                    $historyQ->where('status', '!=', 'DRAFT')
                        ->whereHas('attempts', function ($q2) use ($student) {
                            $q2->where('student_id', $student?->id);
                        });
                });
            })
            ->with(['subject', 'attempts' => function ($q) use ($student) {
                $q->where('student_id', $student?->id);
            }])
            ->orderByDesc('start_at')
            ->get()
            ->sortBy(function ($exam) {
                $att = $exam->attempts->first();
                return ($att && in_array($att->status, ['SUBMITTED', 'AUTO_SUBMITTED'], true)) ? 1 : 0;
            })
            ->values();

        $ongoingExams = $availableExams->filter(function ($exam) {
            $att = $exam->attempts->first();
            return ! $att || ! in_array($att->status, ['SUBMITTED', 'AUTO_SUBMITTED', 'FINALIZED'], true);
        })->values();

        $historyExams = $availableExams->filter(function ($exam) {
            $att = $exam->attempts->first();
            return $att && in_array($att->status, ['SUBMITTED', 'AUTO_SUBMITTED', 'FINALIZED'], true);
        })->values();

        $completedExams = ExamAttempt::where('student_id', $student?->id)
            ->whereIn('status', ['SUBMITTED', 'AUTO_SUBMITTED', 'FINALIZED'])
            ->count();

        return [
            'available_exams' => $availableExams,
            'ongoing_exams' => $ongoingExams,
            'history_exams' => $historyExams,
            'completed_exams' => $completedExams,
        ];
    }
}
