<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class ExamAttemptController extends Controller
{
    protected $attemptService;

    public function __construct(\App\Services\ExamAttemptService $attemptService)
    {
        $this->attemptService = $attemptService;
    }

    public function store(Request $request, \App\Models\Exam $exam)
    {
        $user = $request->user();
        if (!$user->hasRole('siswa') || !$user->student) {
            return back()->with('error', 'Hanya siswa yang dapat memulai ujian.');
        }

        // 1. Validasi Token Ujian jika ujian dikonfigurasi menggunakan token
        if (!empty($exam->token)) {
            $request->validate([
                'token' => 'required|string',
            ], [
                'token.required' => 'Token ujian wajib diisi untuk memulai ujian.',
            ]);

            if (strtoupper(trim($request->token)) !== strtoupper(trim($exam->token))) {
                return back()->with('error', 'Token ujian yang Anda masukkan tidak valid.');
            }
        }

        try {
            // 2. Pendelegasian pembuatan attempt & snapshot ke ExamAttemptService
            $attempt = $this->attemptService->startAttempt($exam, $user->student);

            return redirect()->route('exams.attempts.session', ['exam' => $exam->id, 'attempt' => $attempt->id]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return back()->with('error', $e->getMessage() ?: 'Tidak bisa masuk ke sesi ujian, silakan hubungi admin/pengawas.');
        }
    }

    private const VIOLATION_EVENT_TYPES = [
        'TAB_HIDDEN',
        'WINDOW_BLUR',
        'FULLSCREEN_EXIT',
    ];

    private const MAX_VIOLATIONS = 5;

    public function show(Request $request, \App\Models\Exam $exam, \App\Models\ExamAttempt $attempt)
    {
        abort_if($attempt->exam_id !== $exam->id, 404);

        // 1. Authorization
        if ($request->user()->cannot('view', $attempt)) {
            abort(403);
        }

        $violationCount = $this->countActiveViolations($attempt);

        // Do not expose raw question content to students whose attempt is locked or already finalized
        if (
            $request->user()->hasRole('siswa') &&
            ($attempt->is_locked || in_array($attempt->status, ['SUBMITTED', 'AUTO_SUBMITTED', 'CANCELLED']))
        ) {
            return response()->json([
                'attempt_id' => $attempt->id,
                'status' => $attempt->status,
                'is_locked' => $attempt->is_locked,
                'violation_count' => $violationCount,
                'max_violations' => self::MAX_VIOLATIONS,
                'started_at' => $attempt->started_at,
                'deadline_at' => $attempt->deadline_at,
                'server_now' => now(),
                'questions' => [],
            ]);
        }

        // 2. Fetch snapshots and answers
        $attempt->load(['questionSnapshots.optionSnapshots.originalOption.media', 'questionSnapshots.participantAnswer', 'questionSnapshots.originalVersion.media']);

        // 3. Map for student reading (do NOT expose is_correct or correct_answer)
        $questions = $attempt->questionSnapshots->map(function ($q) {
            $answerPayload = $q->participantAnswer ? $q->participantAnswer->answer : null;
            $leftItems = [];
            $rightItems = [];

            if ($q->question_type === 'matching' && $q->scoring_metadata && isset($q->scoring_metadata['pairs'])) {
                foreach ($q->scoring_metadata['pairs'] as $pair) {
                    $leftItems[] = \App\Support\HtmlSanitizer::clean((string) ($pair['left'] ?? ''));
                    $rightItems[] = \App\Support\HtmlSanitizer::clean((string) ($pair['right'] ?? ''));
                }
                shuffle($rightItems); // Randomize the right side for the student
            }

            return [
                'id' => $q->id,
                'content' => \App\Support\HtmlSanitizer::clean($q->content),
                'question_type' => $q->question_type,
                'order' => $q->order,
                'participant_answer' => $answerPayload,
                'left_items' => $leftItems,
                'right_items' => $rightItems,
                'media' => $q->originalVersion ? $q->originalVersion->media->map(function ($m) {
                    return [
                        'id' => $m->id,
                        'url' => route('media.show', $m->id, false),
                        'mime_type' => $m->mime_type,
                    ];
                }) : [],
                'options' => $q->optionSnapshots->map(function ($opt) {
                    return [
                        'id' => $opt->id,
                        'content' => $opt->content !== null ? \App\Support\HtmlSanitizer::clean($opt->content) : null,
                        'order' => $opt->order,
                        'media' => $opt->originalOption && $opt->originalOption->media ? $opt->originalOption->media->map(function ($m) {
                            return [
                                'id' => $m->id,
                                'url' => route('media.show', $m->id, false),
                                'mime_type' => $m->mime_type,
                            ];
                        }) : [],
                        // STRIPPED: is_correct
                        // STRIPPED: weight
                    ];
                })
            ];
        });

        return response()->json([
            'attempt_id' => $attempt->id,
            'status' => $attempt->status,
            'is_locked' => $attempt->is_locked,
            'violation_count' => $violationCount,
            'max_violations' => self::MAX_VIOLATIONS,
            'started_at' => $attempt->started_at,
            'deadline_at' => $attempt->deadline_at,
            'server_now' => now(),
            'questions' => $questions
        ]);
    }

    public function session(Request $request, \App\Models\Exam $exam, \App\Models\ExamAttempt $attempt)
    {
        abort_if($attempt->exam_id !== $exam->id, 404);

        if ($request->user()->cannot('view', $attempt)) {
            abort(403);
        }

        $serverNow = now();

        // Proactive finalization on view if past deadline
        if ($attempt->status === 'IN_PROGRESS' && $attempt->deadline_at && $serverNow->gt($attempt->deadline_at)) {
            $this->attemptService->finalizeAttempt($attempt, true);
            $attempt->refresh();
        }

        // Prevent accessing session if already finalized/submitted
        if (in_array($attempt->status, ['SUBMITTED', 'AUTO_SUBMITTED', 'FINALIZED'])) {
            return redirect()->route('dashboard')->with('success', 'Ujian telah selesai dikerjakan.');
        }

        $attempt->load('exam');

        return view('exams.session', [
            'exam' => $attempt->exam,
            'attempt' => $attempt,
        ]);
    }

    public function saveAnswer(Request $request, \App\Models\Exam $exam, \App\Models\ExamAttempt $attempt)
    {
        abort_if($attempt->exam_id !== $exam->id, 404);

        // 1. Authorization
        if ($request->user()->cannot('view', $attempt)) {
            abort(403);
        }

        if ($exam->status === 'PAUSED') {
            return response()->json(['message' => 'Ujian sedang dijeda oleh panitia. Mohon tunggu.'], 403);
        }

        // 2. Validate request
        $validated = $request->validate([
            'attempt_question_snapshot_id' => 'required|integer',
            'answer' => 'required',
            'client_timestamp' => 'required|integer',
        ]);

        // 3. Delegate to service
        try {
            $this->attemptService->saveAnswer(
                $attempt,
                $validated['attempt_question_snapshot_id'],
                $validated['answer'],
                $validated['client_timestamp']
            );

            return response()->json(['message' => 'Answer saved successfully.']);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }
    }

    public function submit(Request $request, \App\Models\Exam $exam, \App\Models\ExamAttempt $attempt)
    {
        abort_if($attempt->exam_id !== $exam->id, 404);

        if ($request->user()->cannot('view', $attempt)) {
            abort(403);
        }

        if ($exam->status === 'PAUSED') {
            return response()->json(['message' => 'Ujian sedang dijeda oleh panitia. Mohon tunggu.'], 403);
        }

        $this->attemptService->finalizeAttempt($attempt, false);
        $attempt->refresh();

        return response()->json([
            'message' => 'Ujian berhasil dikumpulkan.',
            'status' => $attempt->status,
        ]);
    }

    public function result(Request $request, \App\Models\Exam $exam, \App\Models\ExamAttempt $attempt)
    {
        abort_if($attempt->exam_id !== $exam->id, 404);

        // Must be able to view result (policy ensures status is SUBMITTED/AUTO_SUBMITTED and correct ownership)
        if ($request->user()->cannot('viewResult', $attempt)) {
            abort(403);
        }

        $attempt->load([
            'exam', 
            'questionSnapshots.optionSnapshots', 
            'questionSnapshots.participantAnswer'
        ]);

        // Audit logging if the student is viewing it
        if ($request->user()->hasRole('siswa')) {
            \App\Models\AuditLog::record(
                'exam_result_viewed',
                $attempt,
                null,
                null,
                'success',
                'Student viewed exam result'
            );
        }

        return view('exams.result', [
            'exam' => $attempt->exam,
            'attempt' => $attempt,
        ]);
    }

    public function heartbeat(Request $request, \App\Models\Exam $exam, \App\Models\ExamAttempt $attempt)
    {
        if ($request->user()->cannot('heartbeat', $attempt)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        if ($attempt->exam_id !== $exam->id) {
            return response()->json(['message' => 'Invalid attempt'], 400);
        }

        if ($attempt->status !== 'IN_PROGRESS') {
            return response()->json([
                'message' => 'Attempt is not active',
                'attempt_status' => $attempt->status,
                'is_locked' => (bool) $attempt->is_locked,
                'server_time' => now()->toIso8601String(),
            ], 400);
        }

        if ($attempt->deadline_at && now()->gt($attempt->deadline_at)) {
            $this->attemptService->finalizeAttempt($attempt, true);
            $attempt->refresh();

            return response()->json([
                'status' => 'ended',
                'attempt_status' => $attempt->status,
                'is_locked' => (bool) $attempt->is_locked,
                'server_time' => now()->toIso8601String(),
            ]);
        }

        $previousStatus = $attempt->connection_status;

        $attempt->update(['last_seen_at' => now()]);

        if ($previousStatus !== 'ONLINE') {
            try {
                event(new \App\Events\ExamAttemptPresenceUpdated($attempt));
            } catch (\Illuminate\Broadcasting\BroadcastException $e) {
                \Illuminate\Support\Facades\Log::warning('Broadcast failed on heartbeat: ' . $e->getMessage());
            }
        }

        return response()->json([
            'status' => 'success',
            'attempt_status' => $attempt->status,
            'is_locked' => (bool) $attempt->is_locked,
            'deadline_at' => $attempt->deadline_at?->toIso8601String(),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function storeIntegrityEvent(Request $request, \App\Models\Exam $exam, \App\Models\ExamAttempt $attempt)
    {
        if ($request->user()->cannot('storeIntegrityEvent', $attempt)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        if ($attempt->exam_id !== $exam->id) {
            return response()->json(['message' => 'Invalid attempt'], 400);
        }

        if ($attempt->status !== 'IN_PROGRESS') {
            return response()->json(['message' => 'Attempt is not active'], 400);
        }

        $validated = $request->validate([
            'event_type' => 'required|string|in:TAB_HIDDEN,TAB_VISIBLE,WINDOW_BLUR,WINDOW_FOCUS,FULLSCREEN_EXIT,FULLSCREEN_ENTER,NETWORK_OFFLINE,NETWORK_ONLINE',
            'occurred_at' => 'required|date',
            'metadata' => 'nullable|array'
        ]);

        // Rate limiting or duplication prevention:
        // Do not insert if the same event_type occurred in the last 2 seconds.
        $recentEvent = \App\Models\IntegrityEvent::where('exam_attempt_id', $attempt->id)
            ->where('event_type', $validated['event_type'])
            ->where('server_received_at', '>=', now()->subSeconds(2))
            ->exists();

        if ($recentEvent) {
            $violationCount = $this->countActiveViolations($attempt);

            // Silently ignore rapid duplicates
            return response()->json([
                'status' => 'ignored',
                'reason' => 'duplicate',
                'violation_count' => $violationCount,
                'max_violations' => self::MAX_VIOLATIONS,
                'is_locked' => (bool) $attempt->is_locked,
            ]);
        }

        $event = \App\Models\IntegrityEvent::create([
            'exam_attempt_id' => $attempt->id,
            'student_id' => $attempt->student_id,
            'event_type' => $validated['event_type'],
            'occurred_at' => \Carbon\Carbon::parse($validated['occurred_at']),
            'server_received_at' => now(),
            'metadata' => $validated['metadata'] ?? null,
        ]);

        try {
            event(new \App\Events\IntegrityEventRecorded($event));
        } catch (\Illuminate\Broadcasting\BroadcastException $e) {
            \Illuminate\Support\Facades\Log::warning('Broadcast failed on storeIntegrityEvent: ' . $e->getMessage());
        }

        $violationCount = $this->countActiveViolations($attempt);
        if (
            in_array($validated['event_type'], self::VIOLATION_EVENT_TYPES, true) &&
            $violationCount >= self::MAX_VIOLATIONS &&
            $attempt->status === 'IN_PROGRESS' &&
            !$attempt->is_locked
        ) {
            $this->attemptService->lockAttempt(
                $attempt,
                $request->user(),
                'Otomatis dikunci oleh server: Melebihi batas maksimum ' . self::MAX_VIOLATIONS . ' pelanggaran integritas.'
            );
            $attempt->refresh();
        }

        return response()->json([
            'status' => 'success',
            'violation_count' => $violationCount,
            'max_violations' => self::MAX_VIOLATIONS,
            'is_locked' => (bool) $attempt->is_locked,
        ]);
    }

    private function countActiveViolations(\App\Models\ExamAttempt $attempt): int
    {
        $lastResetAt = \App\Models\AuditLog::where('auditable_type', 'exam_attempts')
            ->where('auditable_id', $attempt->id)
            ->whereIn('action', ['exam_attempt_unlocked', 'exam_attempt_reopened'])
            ->latest('created_at')
            ->value('created_at');

        $query = \App\Models\IntegrityEvent::where('exam_attempt_id', $attempt->id)
            ->whereIn('event_type', self::VIOLATION_EVENT_TYPES);

        if ($lastResetAt) {
            $query->where('server_received_at', '>', $lastResetAt);
        }

        return $query->count();
    }
}
