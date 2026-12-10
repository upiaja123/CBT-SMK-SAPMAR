<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/device-pending', [\App\Http\Controllers\SecurityDashboardController::class, 'pendingDeviceNotice'])
        ->name('security.device.pending');
    Route::post('/device-pending/request', [\App\Http\Controllers\SecurityDashboardController::class, 'requestDeviceVerification'])
        ->middleware('throttle:bulk-operation')
        ->name('security.device.request-verification');
});

Route::get('/dashboard', [\App\Http\Controllers\DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('/profile/avatar/{user}', [ProfileController::class, 'avatar'])->name('profile.avatar');
    Route::patch('/profile', [ProfileController::class, 'update'])->middleware('throttle:general-write')->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->middleware('throttle:bulk-operation')->name('profile.destroy');

    // Master Data Routes
    Route::prefix('master')->name('master.')->middleware(['not.superadmin', 'throttle:general-write'])->group(function () {
        Route::resource('academic-years', \App\Http\Controllers\Master\AcademicYearController::class)->except(['create', 'edit', 'show']);
        Route::resource('majors', \App\Http\Controllers\Master\MajorController::class)->except(['create', 'edit', 'show']);
        Route::resource('classes', \App\Http\Controllers\Master\SchoolClassController::class)->except(['create', 'edit', 'show']);
        Route::resource('subjects', \App\Http\Controllers\Master\SubjectController::class)->except(['create', 'edit', 'show']);
    });

    // Users (Teachers & Students) Routes
    Route::prefix('users')->name('users.')->group(function () {
        Route::get('verifications', [\App\Http\Controllers\UserVerificationController::class, 'index'])->middleware('deny.role:kurikulum')->name('verifications.index');
        Route::put('verifications/{user}', [\App\Http\Controllers\UserVerificationController::class, 'update'])->middleware(['deny.role:kurikulum', 'throttle:general-write'])->name('verifications.update');
        Route::delete('verifications/{user}', [\App\Http\Controllers\UserVerificationController::class, 'destroy'])->middleware(['deny.role:kurikulum', 'throttle:general-write'])->name('verifications.destroy');

        Route::get('staff', [\App\Http\Controllers\User\StaffController::class, 'index'])->middleware('deny.role:kurikulum')->name('staff.index');
        Route::post('staff', [\App\Http\Controllers\User\StaffController::class, 'store'])->middleware(['deny.role:kurikulum', 'throttle:general-write'])->name('staff.store');
        Route::put('staff/{staff}', [\App\Http\Controllers\User\StaffController::class, 'update'])->middleware(['deny.role:kurikulum', 'throttle:general-write'])->name('staff.update');
        Route::delete('staff/{staff}', [\App\Http\Controllers\User\StaffController::class, 'destroy'])->middleware(['deny.role:kurikulum', 'throttle:general-write'])->name('staff.destroy');

        Route::get('teachers', [\App\Http\Controllers\User\TeacherController::class, 'index'])->name('teachers.index');
        Route::post('teachers', [\App\Http\Controllers\User\TeacherController::class, 'store'])->middleware(['throttle:general-write'])->name('teachers.store');
        Route::put('teachers/{teacher}', [\App\Http\Controllers\User\TeacherController::class, 'update'])->middleware('throttle:general-write')->name('teachers.update');
        Route::delete('teachers/{teacher}', [\App\Http\Controllers\User\TeacherController::class, 'destroy'])->middleware(['throttle:general-write'])->name('teachers.destroy');

        Route::get('students/import', [\App\Http\Controllers\User\StudentImportController::class, 'show'])->name('students.import.show');
        Route::post('students/import', [\App\Http\Controllers\User\StudentImportController::class, 'store'])->middleware(['throttle:bulk-operation'])->name('students.import.store');
        Route::resource('students', \App\Http\Controllers\User\StudentController::class)->except(['create', 'edit', 'show'])->middleware('throttle:general-write');
    });

    // Audit Logs & Security Center
    Route::get('/audit-logs', [\App\Http\Controllers\AuditLogController::class, 'index'])->name('audit-logs.index');

    Route::prefix('security')->name('security.')->group(function () {
        Route::get('/', [\App\Http\Controllers\SecurityDashboardController::class, 'index'])->name('dashboard');
        Route::post('/policy', [\App\Http\Controllers\SecurityDashboardController::class, 'updatePolicy'])->middleware(['throttle:bulk-operation'])->name('policy.update');
        Route::post('/devices/{device}/approve', [\App\Http\Controllers\SecurityDashboardController::class, 'approveDevice'])->middleware(['throttle:general-write'])->name('devices.approve');
        Route::post('/devices/{device}/block', [\App\Http\Controllers\SecurityDashboardController::class, 'blockDevice'])->middleware(['throttle:general-write'])->name('devices.block');
        Route::post('/sessions/{session}/revoke', [\App\Http\Controllers\SecurityDashboardController::class, 'revokeSession'])->middleware(['throttle:general-write'])->name('sessions.revoke');
        Route::post('/alerts/{alert}/status', [\App\Http\Controllers\SecurityDashboardController::class, 'updateAlertStatus'])->middleware('throttle:general-write')->name('alerts.status');
    });

    // Student search API (lightweight, for live-search dropdowns)
    Route::get('/api/students/search', function (\Illuminate\Http\Request $request) {
        abort_unless($request->user()->hasAnyRole(['super_admin', 'kurikulum', 'guru']), 403);

        $q = trim((string) $request->input('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $escaped = addcslashes($q, '%_\\');
        $students = \App\Models\Student::with(['user', 'schoolClass'])
            ->whereHas('user', fn ($query) => $query->where('name', 'like', "%{$escaped}%"))
            ->limit(15)
            ->get();

        return response()->json($students->map(fn ($s) => [
            'id' => $s->id,
            'name' => $s->user->name,
            'class_name' => $s->schoolClass->name ?? '-',
        ]));
    })->middleware('throttle:student-search')->name('api.students.search');

    // Phase 1: Question Bank & Exams (tidak dapat diakses Super Admin)
    Route::middleware('not.superadmin')->group(function () {
        Route::get('question_banks/create', [\App\Http\Controllers\QuestionBankController::class, 'create'])->middleware('deny.role:kurikulum')->name('question_banks.create');
        Route::post('question_banks', [\App\Http\Controllers\QuestionBankController::class, 'store'])->middleware(['deny.role:kurikulum', 'throttle:general-write'])->name('question_banks.store');
        Route::resource('question_banks', \App\Http\Controllers\QuestionBankController::class)->except(['create', 'store']);
        Route::delete('question_banks/{question_bank}/force', [\App\Http\Controllers\QuestionBankController::class, 'forceDestroy'])->middleware('throttle:general-write')->name('question_banks.force_destroy');

        // Questions are nested inside question_banks for creation, but can be updated/deleted independently
        Route::get('question_banks/{question_bank}/questions/word-template', [\App\Http\Controllers\QuestionController::class, 'downloadWordTemplate'])->name('questions.word_template');
        Route::post('question_banks/{question_bank}/questions/import-word', [\App\Http\Controllers\QuestionController::class, 'importWord'])->middleware(['deny.role:kurikulum', 'throttle:bulk-operation'])->name('questions.import_word');
        Route::post('question_banks/{question_bank}/questions/publish-all', [\App\Http\Controllers\QuestionController::class, 'publishAllDrafts'])->middleware(['deny.role:kurikulum', 'throttle:bulk-operation'])->name('questions.publish_all');
        Route::get('question_banks/{question_bank}/questions/create', [\App\Http\Controllers\QuestionController::class, 'create'])->middleware('deny.role:kurikulum')->name('questions.create');
        Route::post('question_banks/{question_bank}/questions', [\App\Http\Controllers\QuestionController::class, 'store'])->middleware(['deny.role:kurikulum', 'throttle:question-mutation'])->name('questions.store');
        Route::get('questions/{question}/edit', [\App\Http\Controllers\QuestionController::class, 'edit'])->middleware('deny.role:kurikulum')->name('questions.edit');
        Route::put('questions/{question}', [\App\Http\Controllers\QuestionController::class, 'update'])->middleware(['deny.role:kurikulum', 'throttle:question-mutation'])->name('questions.update');
        Route::delete('questions/{question}', [\App\Http\Controllers\QuestionController::class, 'destroy'])->middleware(['deny.role:kurikulum', 'throttle:question-mutation'])->name('questions.destroy');
        Route::delete('questions/{question}/force', [\App\Http\Controllers\QuestionController::class, 'forceDestroy'])->middleware(['deny.role:kurikulum', 'throttle:question-mutation'])->name('questions.force_destroy');
        Route::post('questions/{question}/publish', [\App\Http\Controllers\QuestionController::class, 'publish'])->middleware(['deny.role:kurikulum', 'throttle:question-mutation'])->name('questions.publish');
        Route::post('questions/{question}/draft', [\App\Http\Controllers\QuestionController::class, 'draft'])->middleware(['deny.role:kurikulum', 'throttle:question-mutation'])->name('questions.draft');
        Route::get('questions/{question}/preview', [\App\Http\Controllers\QuestionController::class, 'preview'])->name('questions.preview');
        Route::get('questions/{question}/history', [\App\Http\Controllers\QuestionController::class, 'history'])->name('questions.history');

        // Exams
        Route::get('exams/create', [\App\Http\Controllers\ExamBuilderController::class, 'create'])->middleware('deny.role:kurikulum')->name('exams.create');
        Route::post('exams', [\App\Http\Controllers\ExamBuilderController::class, 'store'])->middleware(['deny.role:kurikulum', 'throttle:general-write'])->name('exams.store');
        Route::resource('exams', \App\Http\Controllers\ExamBuilderController::class)->except(['create', 'store']);
        Route::delete('exams/{exam}/force', [\App\Http\Controllers\ExamBuilderController::class, 'forceDestroy'])->middleware('throttle:general-write')->name('exams.force_destroy');
        Route::put('exams/{exam}/participants', [\App\Http\Controllers\ExamBuilderController::class, 'updateParticipants'])->middleware('throttle:bulk-operation')->name('exams.updateParticipants');
        Route::put('exams/{exam}/questions', [\App\Http\Controllers\ExamBuilderController::class, 'updateQuestions'])->middleware('throttle:bulk-operation')->name('exams.updateQuestions');
        Route::post('exams/{exam}/publish', [\App\Http\Controllers\ExamBuilderController::class, 'publish'])->middleware(['throttle:bulk-operation'])->name('exams.publish');
        Route::post('exams/{exam}/regenerate-token', [\App\Http\Controllers\ExamBuilderController::class, 'regenerateToken'])->middleware(['throttle:bulk-operation'])->name('exams.regenerate-token');
        Route::post('exams/{exam}/pause', [\App\Http\Controllers\ExamBuilderController::class, 'pause'])->middleware('throttle:general-write')->name('exams.pause');
        Route::post('exams/{exam}/unpause', [\App\Http\Controllers\ExamBuilderController::class, 'unpause'])->middleware('throttle:general-write')->name('exams.unpause');
        Route::post('exams/{exam}/susulan', [\App\Http\Controllers\ExamBuilderController::class, 'updateSusulan'])->middleware(['throttle:general-write'])->name('exams.susulan');
        Route::post('exams/{exam}/ekstra', [\App\Http\Controllers\ExamBuilderController::class, 'addEkstra'])->middleware('throttle:general-write')->name('exams.add_ekstra');
        Route::delete('exams/{exam}/participants/{participant}', [\App\Http\Controllers\ExamBuilderController::class, 'removeParticipant'])->middleware('throttle:general-write')->name('exams.remove_participant');

        // Phase 2.4C: Manual Essay Grading (Hanya Guru pengampu ujian)
        Route::get('exams/{exam}/grading', [\App\Http\Controllers\ManualGradingController::class, 'index'])->middleware(['not.superadmin', 'deny.role:kurikulum'])->name('exams.grading.index');
        Route::get('exams/{exam}/grading/{attempt}', [\App\Http\Controllers\ManualGradingController::class, 'show'])->middleware(['not.superadmin', 'deny.role:kurikulum'])->name('exams.grading.show');
        Route::put('exams/{exam}/grading/{attempt}/answers/{participantAnswer}', [\App\Http\Controllers\ManualGradingController::class, 'update'])->middleware(['not.superadmin', 'deny.role:kurikulum', 'throttle:general-write'])->name('exams.grading.update');
    });

    // Media (Securely served)
    Route::post('media', [\App\Http\Controllers\MediaController::class, 'store'])->middleware('throttle:question-mutation')->name('media.store');
    Route::get('media/{media}', [\App\Http\Controllers\MediaController::class, 'show'])->name('media.show');
    Route::delete('media/{media}', [\App\Http\Controllers\MediaController::class, 'destroy'])->middleware('throttle:question-mutation')->name('media.destroy');

    // Phase 2.1 & 2.2: Exam Attempt & Session
    Route::post('exams/{exam}/attempts', [\App\Http\Controllers\ExamAttemptController::class, 'store'])->middleware('throttle:general-write')->name('exams.attempts.store');
    Route::get('exams/{exam}/attempts/{attempt}', [\App\Http\Controllers\ExamAttemptController::class, 'show'])->name('exams.attempts.show');
    Route::get('exams/{exam}/attempts/{attempt}/session', [\App\Http\Controllers\ExamAttemptController::class, 'session'])->name('exams.attempts.session');

    // Phase 2.3: Answer Persistence (Generous rate limit so student autosave is never interrupted)
    Route::post('exams/{exam}/attempts/{attempt}/answers', [\App\Http\Controllers\ExamAttemptController::class, 'saveAnswer'])->middleware('throttle:exam-autosave')->name('exams.attempts.answers.store');
    Route::post('exams/{exam}/attempts/{attempt}/submit', [\App\Http\Controllers\ExamAttemptController::class, 'submit'])->middleware('throttle:exam-autosave')->name('exams.attempts.submit');

    // Phase 2.4D: Result & Finalization
    Route::get('reports', [\App\Http\Controllers\ReportController::class, 'index'])->name('reports.index');
    Route::get('exams/{exam}/attempts/{attempt}/result', [\App\Http\Controllers\ExamAttemptController::class, 'result'])->name('exams.attempts.result');
    Route::get('exams/{exam}/results', [\App\Http\Controllers\ExamResultController::class, 'index'])->name('exams.results.index');
    Route::post('exams/{exam}/results/publish', [\App\Http\Controllers\ExamResultController::class, 'publishResults'])->middleware(['not.superadmin', 'deny.role:kurikulum', 'throttle:bulk-operation'])->name('exams.results.publish');

    // Phase 4.1: Analytics
    Route::get('analytics', [\App\Http\Controllers\AnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('analytics/exams/{exam}', [\App\Http\Controllers\AnalyticsController::class, 'exam'])->name('analytics.exam');

    // Phase 4.2: Export Reporting
    Route::get('exports/exams/{exam}/excel', [\App\Http\Controllers\ExportController::class, 'exportExamExcel'])->middleware(['throttle:data-export'])->name('exports.exams.excel');
    Route::get('exports/exams/{exam}/pdf', [\App\Http\Controllers\ExportController::class, 'exportExamPdf'])->middleware(['throttle:data-export'])->name('exports.exams.pdf');
    Route::get('exports/exams/{exam}/classes/{schoolClass}/excel', [\App\Http\Controllers\ExportController::class, 'exportClassExcel'])->middleware(['throttle:data-export'])->name('exports.classes.excel');
    Route::get('exports/exams/{exam}/classes/{schoolClass}/pdf', [\App\Http\Controllers\ExportController::class, 'exportClassPdf'])->middleware(['throttle:data-export'])->name('exports.classes.pdf');

    // Phase 5: Printables (Cards, Attendance, Minutes)
    Route::get('prints/classes/{class}/cards', [\App\Http\Controllers\PrintController::class, 'printCards'])->middleware('throttle:data-export')->name('prints.cards');
    Route::get('prints/exams/{exam}/attendance', [\App\Http\Controllers\PrintController::class, 'printAttendance'])->middleware('throttle:data-export')->name('prints.attendance');
    Route::get('prints/exams/{exam}/berita-acara', [\App\Http\Controllers\PrintController::class, 'printBeritaAcara'])->middleware('throttle:data-export')->name('prints.berita-acara');

    // Phase 3.1: Presence & Integrity Foundation
    Route::post('exams/{exam}/attempts/{attempt}/heartbeat', [\App\Http\Controllers\ExamAttemptController::class, 'heartbeat'])->middleware('throttle:exam-heartbeat')->name('exams.attempts.heartbeat');
    Route::post('exams/{exam}/attempts/{attempt}/integrity-events', [\App\Http\Controllers\ExamAttemptController::class, 'storeIntegrityEvent'])->middleware('throttle:exam-autosave')->name('exams.attempts.integrity-events.store');
    Route::get('monitoring', [\App\Http\Controllers\ExamMonitoringController::class, 'list'])->name('exams.monitoring.list');
    Route::get('exams/{exam}/monitoring', [\App\Http\Controllers\ExamMonitoringController::class, 'index'])->name('exams.monitoring.index');

    // Phase 3.3A: Proctor Assignment
    Route::post('exams/{exam}/proctors', [\App\Http\Controllers\ExamProctorController::class, 'store'])->middleware(['not.superadmin', 'throttle:general-write'])->name('exams.proctors.store');
    Route::delete('exams/{exam}/proctors/{proctorId}', [\App\Http\Controllers\ExamProctorController::class, 'destroy'])->middleware(['not.superadmin', 'throttle:general-write'])->name('exams.proctors.destroy');

    // Phase 3.3B: Proctor Control Actions
    Route::post('exams/{exam}/attempts/{attempt}/extra-time', [\App\Http\Controllers\ExamProctorControlController::class, 'addExtraTime'])->middleware('throttle:general-write')->name('exams.attempts.extra-time');
    Route::post('exams/{exam}/attempts/{attempt}/lock', [\App\Http\Controllers\ExamProctorControlController::class, 'lock'])->middleware('throttle:general-write')->name('exams.attempts.lock');
    Route::post('exams/{exam}/attempts/{attempt}/unlock', [\App\Http\Controllers\ExamProctorControlController::class, 'unlock'])->middleware('throttle:general-write')->name('exams.attempts.unlock');
    Route::post('exams/{exam}/attempts/{attempt}/force-submit', [\App\Http\Controllers\ExamProctorControlController::class, 'forceSubmit'])->middleware('throttle:general-write')->name('exams.attempts.force-submit');

    // Phase 3.4: Integrity Incident & Review
    Route::get('/exams/{exam}/attempts/{attempt}/review', [\App\Http\Controllers\IntegrityReviewController::class, 'show'])->name('exams.attempts.review');
    Route::get('/exams/{exam}/attempts/{attempt}/integrity-events', [\App\Http\Controllers\IntegrityReviewController::class, 'events'])->name('exams.attempts.review.events');
    Route::post('/exams/{exam}/attempts/{attempt}/review/state', [\App\Http\Controllers\IntegrityReviewController::class, 'updateState'])->middleware('throttle:general-write')->name('exams.attempts.review.state');
    Route::post('/exams/{exam}/attempts/{attempt}/review/notes', [\App\Http\Controllers\IntegrityReviewController::class, 'storeNote'])->middleware('throttle:general-write')->name('exams.attempts.review.notes');
    Route::post('/exams/{exam}/attempts/{attempt}/unlock-review', [\App\Http\Controllers\ExamMonitoringController::class, 'unlockFromReview'])->middleware('throttle:general-write')->name('exams.attempts.unlock-review');
    Route::post('/exams/{exam}/attempts/{attempt}/reopen-review', [\App\Http\Controllers\ExamMonitoringController::class, 'reopenFromReview'])->middleware('throttle:general-write')->name('exams.attempts.reopen-review');

    // System Administration
    Route::prefix('system')->name('system.')->group(function () {
        Route::get('/', [\App\Http\Controllers\SystemAdminController::class, 'index'])->name('index');
        Route::post('/maintenance', [\App\Http\Controllers\SystemAdminController::class, 'toggleMaintenance'])->middleware(['throttle:bulk-operation'])->name('maintenance.toggle');
        Route::post('/backup', [\App\Http\Controllers\SystemAdminController::class, 'runBackup'])->middleware(['throttle:bulk-operation'])->name('backup.run');
        Route::get('/backup/download', [\App\Http\Controllers\SystemAdminController::class, 'downloadBackup'])->middleware(['throttle:data-export'])->name('backup.download');
        Route::post('/storage-link', [\App\Http\Controllers\SystemAdminController::class, 'createStorageLink'])->middleware(['throttle:bulk-operation'])->name('storage.link');
    });
});

require __DIR__ . '/auth.php';

// Google OAuth Routes
Route::get('/auth/google', [\App\Http\Controllers\Auth\SocialAuthController::class, 'redirectToGoogle'])->name('google.login');
Route::get('/auth/google/callback', [\App\Http\Controllers\Auth\SocialAuthController::class, 'handleGoogleCallback'])->name('google.callback');
