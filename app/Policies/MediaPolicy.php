<?php

namespace App\Policies;

use App\Models\AttemptOptionSnapshot;
use App\Models\AttemptQuestionSnapshot;
use App\Models\Media;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\QuestionVersion;
use App\Models\User;

class MediaPolicy
{
    public function view(User $user, Media $media): bool
    {
        if ($user->hasRole('super_admin') || $user->hasRole('kurikulum')) {
            return true;
        }

        if ($user->hasRole('proktor')) {
            return false;
        }

        if ($media->created_by === $user->id) {
            return true;
        }

        if ($media->mediable_type === Question::class) {
            $question = Question::find($media->mediable_id);
            return $question ? $user->can('view', $question) : false;
        }

        if ($media->mediable_type === QuestionVersion::class) {
            $version = QuestionVersion::with('question')->find($media->mediable_id);
            if ($version && $version->question && $user->can('view', $version->question)) {
                return true;
            }

            if ($user->hasRole('siswa') && $user->student) {
                return AttemptQuestionSnapshot::where('original_question_version_id', $media->mediable_id)
                    ->whereHas('attempt', fn($q) => $this->scopeStudentAttemptMediaAccess($q, $user->student->id))
                    ->exists();
            }

            return false;
        }

        if ($media->mediable_type === QuestionOption::class) {
            $option = QuestionOption::with('questionVersion.question')->find($media->mediable_id);
            if ($option && $option->questionVersion?->question && $user->can('view', $option->questionVersion->question)) {
                return true;
            }

            if ($user->hasRole('siswa') && $user->student) {
                return AttemptOptionSnapshot::where('original_option_id', $media->mediable_id)
                    ->whereHas('questionSnapshot.attempt', fn($q) => $this->scopeStudentAttemptMediaAccess($q, $user->student->id))
                    ->exists();
            }

            return false;
        }

        return false;
    }

    private function scopeStudentAttemptMediaAccess($query, int $studentId): void
    {
        $query->where('student_id', $studentId)
            ->where(function ($statusQuery) {
                $statusQuery->where(function ($activeQuery) {
                    $activeQuery->where('status', 'IN_PROGRESS')
                        ->whereNull('locked_at')
                        ->where(function ($deadlineQuery) {
                            $deadlineQuery->whereNull('deadline_at')
                                ->orWhere('deadline_at', '>=', now());
                        });
                })->orWhere(function ($reviewQuery) {
                    $reviewQuery->whereIn('status', ['SUBMITTED', 'AUTO_SUBMITTED'])
                        ->whereHas('exam', function ($examQuery) {
                            $examQuery->whereNotNull('results_published_at')
                                ->where('review_summary', true);
                        });
                });
            });
    }

    public function create(User $user): bool
    {
        // Users who can create or update questions can upload media
        return $user->hasPermissionTo('questions.create') || $user->hasPermissionTo('questions.update');
    }

    public function delete(User $user, Media $media): bool
    {
        if ($user->hasRole('super_admin') || $user->hasRole('kurikulum')) {
            return true;
        }

        return $media->created_by === $user->id;
    }
}
