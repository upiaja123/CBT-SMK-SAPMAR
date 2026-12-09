<?php

namespace App\Services;

use App\Models\ExamAttempt;
use App\Models\AttemptQuestionSnapshot;
use App\Models\ParticipantAnswer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class GradingService
{
    /**
     * Grade all answers for a finalized attempt.
     * 
     * Source of truth: AttemptQuestionSnapshot + AttemptOptionSnapshot + ParticipantAnswer
     * NEVER reads from mutable Question/QuestionVersion/QuestionOption.
     *
     * Idempotent: safe to call multiple times.
     */
    public function gradeAttempt(ExamAttempt $attempt): void
    {
        // 1. Only grade finalized attempts
        if (!in_array($attempt->status, ['SUBMITTED', 'AUTO_SUBMITTED'])) {
            throw new \InvalidArgumentException('Attempt harus sudah disubmit sebelum di-grade.');
        }

        // 2. Eager-load all snapshots + options + answers in one query (no N+1)
        $attempt->load([
            'questionSnapshots.optionSnapshots',
            'questionSnapshots.participantAnswer',
        ]);

        $totalScore = 0;
        $maxTotalScore = 0;
        $hasEssay = false;
        $allGraded = true;
        $gradedAt = Carbon::now();

        DB::transaction(function () use ($attempt, &$totalScore, &$maxTotalScore, &$hasEssay, &$allGraded, $gradedAt) {
            foreach ($attempt->questionSnapshots as $snapshot) {
                $answer = $snapshot->participantAnswer;
                $maxScore = (float) $snapshot->weight;
                $maxTotalScore += $maxScore;

                $answerData = $answer ? $answer->answer : null;

                if (!$answer) {
                    // No answer submitted — create a placeholder record
                    $answer = ParticipantAnswer::create([
                        'exam_attempt_id' => $attempt->id,
                        'attempt_question_snapshot_id' => $snapshot->id,
                        'answer' => null,
                        'client_timestamp' => 0,
                        'is_correct' => false,
                        'awarded_score' => 0,
                        'max_score' => $maxScore,
                        'grading_status' => 'NOT_GRADED',
                    ]);
                }

                // Dispatch to type-specific grader using the extracted data
                $result = $this->gradeQuestionData($snapshot, $answerData);
                $clampedAwardedScore = $result['awarded_score'] === null
                    ? null
                    : min($maxScore, max(0.0, (float) $result['awarded_score']));

                $answer->update([
                    'is_correct' => $result['is_correct'],
                    'awarded_score' => $clampedAwardedScore,
                    'max_score' => $maxScore,
                    'grading_status' => $result['grading_status'],
                    'graded_at' => $gradedAt,
                ]);

                if ($result['grading_status'] === 'WAITING_MANUAL') {
                    $hasEssay = true;
                    $allGraded = false;
                } else {
                    $totalScore += (float) ($clampedAwardedScore ?? 0);
                }
            }

            $totalScore = min($maxTotalScore, max(0.0, round($totalScore, 2)));

            // 3. Determine attempt-level grading status
            // If there's an essay or question needing manual review, it's WAITING_MANUAL.
            // Otherwise, it's totally auto-graded.
            $gradingStatus = $allGraded ? 'AUTO_GRADED' : 'WAITING_MANUAL';

            $attempt->update([
                'grading_status' => $gradingStatus,
                'total_score' => $totalScore,
                'max_total_score' => $maxTotalScore,
                'graded_at' => $gradedAt,
            ]);
        });

        // 4. Audit log
        \App\Models\AuditLog::create([
            'user_id' => null, // system-initiated
            'action' => 'exam_attempt_graded',
            'auditable_type' => 'exam_attempts',
            'auditable_id' => $attempt->id,
            'new_values' => [
                'grading_status' => $attempt->grading_status,
                'total_score' => $totalScore,
                'max_total_score' => $maxTotalScore,
            ],
        ]);
    }

    protected function gradeQuestionData(AttemptQuestionSnapshot $snapshot, ?array $answerData): array
    {
        return match ($snapshot->question_type) {
            'multiple_choice', 'true_false' => $this->gradeMultipleChoice($snapshot, $answerData),
            'complex_multiple_choice', 'multiple_correct' => $this->gradeMultipleCorrect($snapshot, $answerData),
            'matching' => $this->gradeMatching($snapshot, $answerData),
            'short_answer' => $this->gradeShortAnswer($snapshot, $answerData),
            'essay' => $this->gradeEssay($snapshot),
            default => [
                'is_correct' => null,
                'awarded_score' => 0,
                'grading_status' => 'WAITING_MANUAL',
            ],
        };
    }

    /**
     * Multiple Choice / True-False: exact single-option match.
     * Compare student's selected option_id against snapshot option where is_correct=true.
     */
    protected function gradeMultipleChoice(AttemptQuestionSnapshot $snapshot, ?array $answerData): array
    {
        $maxScore = (float) $snapshot->weight;

        if (!$answerData || !isset($answerData['option_id'])) {
            return ['is_correct' => false, 'awarded_score' => 0, 'grading_status' => 'AUTO_GRADED'];
        }

        $selectedOptionId = $answerData['option_id'];

        $selectedOption = $snapshot->optionSnapshots->firstWhere('id', $selectedOptionId);

        if (!$selectedOption) {
            return ['is_correct' => false, 'awarded_score' => 0, 'grading_status' => 'AUTO_GRADED'];
        }

        // Option weight is a percentage of the question's total score (0 to 100)
        $optionWeight = min(100.0, max(0.0, (float) $selectedOption->weight));
        $awardedScore = min($maxScore, max(0.0, round($maxScore * ($optionWeight / 100), 2)));

        // Consider correct if marked as correct or has full weight
        $isCorrect = $selectedOption->is_correct || $optionWeight >= 100;
        if ($isCorrect && $optionWeight <= 0) {
            $awardedScore = $maxScore;
        }

        return [
            'is_correct' => $isCorrect,
            'awarded_score' => $awardedScore,
            'grading_status' => 'AUTO_GRADED',
        ];
    }

    /**
     * Multiple Correct / Complex Multiple Choice:
     * Deduplicates selected IDs, awards full score on exact set match, and applies
     * proportional penalty for wrong selections so choosing all options cannot yield full score.
     */
    protected function gradeMultipleCorrect(AttemptQuestionSnapshot $snapshot, ?array $answerData): array
    {
        $maxScore = (float) $snapshot->weight;

        if (!$answerData || !isset($answerData['option_ids']) || !is_array($answerData['option_ids'])) {
            return ['is_correct' => false, 'awarded_score' => 0, 'grading_status' => 'AUTO_GRADED'];
        }

        // Get correct option IDs from snapshot
        $correctIds = $snapshot->optionSnapshots
            ->where('is_correct', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->toArray();

        // Student's selection (deduplicated and sorted for comparison)
        $studentIds = collect($answerData['option_ids'])
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->toArray();

        if (empty($studentIds)) {
            return ['is_correct' => false, 'awarded_score' => 0, 'grading_status' => 'AUTO_GRADED'];
        }

        $isCorrect = !empty($correctIds) && $studentIds === $correctIds;
        if ($isCorrect) {
            return [
                'is_correct' => true,
                'awarded_score' => $maxScore,
                'grading_status' => 'AUTO_GRADED',
            ];
        }

        // Calculate partial score from valid options minus proportional penalty for wrong selections
        $selectedOptions = $snapshot->optionSnapshots->whereIn('id', $studentIds);

        $earnedWeight = 0.0;
        $wrongSelectedCount = 0;

        foreach ($selectedOptions as $opt) {
            $optWeight = (float) $opt->weight;
            if ($opt->is_correct || $optWeight > 0) {
                $earnedWeight += max(0.0, $optWeight);
            } else {
                $wrongSelectedCount++;
            }
        }

        $wrongTotal = $snapshot->optionSnapshots
            ->filter(fn ($opt) => !$opt->is_correct && (float) $opt->weight <= 0)
            ->count();

        $penaltyPerWrong = $wrongTotal > 0 ? (100.0 / $wrongTotal) : 100.0;
        $netWeight = max(0.0, min(100.0, $earnedWeight - ($wrongSelectedCount * $penaltyPerWrong)));
        $awardedScore = min($maxScore, max(0.0, round($maxScore * ($netWeight / 100), 2)));

        return [
            'is_correct' => false,
            'awarded_score' => $awardedScore,
            'grading_status' => 'AUTO_GRADED',
        ];
    }

    /**
     * Matching: proportional scoring with unique left-key enforcement and maxScore cap.
     * Each unique correct pair contributes weight * (correct_pairs / total_pairs).
     */
    protected function gradeMatching(AttemptQuestionSnapshot $snapshot, ?array $answerData): array
    {
        $maxScore = (float) $snapshot->weight;
        $metadata = $snapshot->scoring_metadata;

        if (!$metadata || !isset($metadata['pairs']) || !is_array($metadata['pairs'])) {
            return ['is_correct' => null, 'awarded_score' => 0, 'grading_status' => 'WAITING_MANUAL'];
        }

        if (!$answerData || !isset($answerData['pairs']) || !is_array($answerData['pairs'])) {
            return ['is_correct' => false, 'awarded_score' => 0, 'grading_status' => 'AUTO_GRADED'];
        }

        $correctPairs = $metadata['pairs'];
        $studentPairs = $answerData['pairs'];
        $totalPairs = count($correctPairs);

        if ($totalPairs === 0) {
            return ['is_correct' => null, 'awarded_score' => 0, 'grading_status' => 'WAITING_MANUAL'];
        }

        // Build a lookup of correct mappings: left -> right
        $correctMap = [];
        foreach ($correctPairs as $pair) {
            if (is_array($pair) && isset($pair['left'], $pair['right'])) {
                $correctMap[(string) $pair['left']] = (string) $pair['right'];
            }
        }

        $totalValidPairs = count($correctMap);
        if ($totalValidPairs === 0) {
            return ['is_correct' => null, 'awarded_score' => 0, 'grading_status' => 'WAITING_MANUAL'];
        }

        $correctCount = 0;
        $seenLeft = [];

        foreach ($studentPairs as $pair) {
            if (!is_array($pair) || !isset($pair['left'], $pair['right'])) {
                continue;
            }
            if (!is_scalar($pair['left']) || !is_scalar($pair['right'])) {
                continue;
            }

            $left = (string) $pair['left'];
            if (isset($seenLeft[$left])) {
                continue; // Ignore duplicate left keys to prevent score inflation
            }
            $seenLeft[$left] = true;

            $right = (string) $pair['right'];
            if (isset($correctMap[$left]) && $correctMap[$left] === $right) {
                $correctCount++;
            }
        }

        $correctCount = min($correctCount, $totalValidPairs);
        $ratio = min(1.0, max(0.0, $correctCount / $totalValidPairs));
        $awardedScore = min($maxScore, max(0.0, round($maxScore * $ratio, 2)));
        $isCorrect = ($correctCount === $totalValidPairs) && (count($seenLeft) === $totalValidPairs);

        return [
            'is_correct' => $isCorrect,
            'awarded_score' => $awardedScore,
            'grading_status' => 'AUTO_GRADED',
        ];
    }

    /**
     * Short Answer: trimmed + case-insensitive comparison.
     * Accepted answers from scoring_metadata.accepted_answers[] on the snapshot.
     * No fuzzy matching.
     */
    protected function gradeShortAnswer(AttemptQuestionSnapshot $snapshot, ?array $answerData): array
    {
        $maxScore = (float) $snapshot->weight;
        $metadata = $snapshot->scoring_metadata;

        if (!$metadata || !isset($metadata['accepted_answers']) || !is_array($metadata['accepted_answers'])) {
            // No accepted answers defined — cannot auto-grade
            return ['is_correct' => null, 'awarded_score' => 0, 'grading_status' => 'WAITING_MANUAL'];
        }

        if (!$answerData || !isset($answerData['text'])) {
            return ['is_correct' => false, 'awarded_score' => 0, 'grading_status' => 'AUTO_GRADED'];
        }

        $studentText = mb_strtolower(trim($answerData['text']));

        // Normalize each accepted answer and compare
        foreach ($metadata['accepted_answers'] as $accepted) {
            $normalizedAccepted = mb_strtolower(trim($accepted));
            if ($studentText === $normalizedAccepted) {
                return [
                    'is_correct' => true,
                    'awarded_score' => $maxScore,
                    'grading_status' => 'AUTO_GRADED',
                ];
            }
        }

        return [
            'is_correct' => false,
            'awarded_score' => 0,
            'grading_status' => 'AUTO_GRADED',
        ];
    }

    /**
     * Essay: never auto-graded. Mark as WAITING_MANUAL.
     */
    protected function gradeEssay(AttemptQuestionSnapshot $snapshot): array
    {
        return [
            'is_correct' => null,
            'awarded_score' => null,
            'grading_status' => 'WAITING_MANUAL',
        ];
    }
}
