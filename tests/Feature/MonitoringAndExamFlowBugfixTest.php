<?php

namespace Tests\Feature;

use App\Models\AttemptQuestionSnapshot;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ProctorExamAssignment;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonitoringAndExamFlowBugfixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function createStudentWithClass(?int $classId = null): array
    {
        $studentUser = User::factory()->create(['status' => 'active']);
        $studentUser->assignRole('siswa');

        $student = Student::factory()->create(array_filter([
            'user_id' => $studentUser->id,
            'class_id' => $classId,
        ], fn ($v) => $v !== null));

        return [$studentUser, $student];
    }

    public function test_monitoring_page_uses_single_unified_alpine_root_and_json_refresh_works(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super_admin');

        $exam = Exam::factory()->create([
            'status' => 'PUBLISHED',
            'start_at' => now()->subMinutes(15),
            'end_at' => now()->addMinutes(45),
        ]);

        [, $student] = $this->createStudentWithClass();
        $exam->participants()->create(['student_id' => $student->id]);

        ExamAttempt::create([
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'status' => 'IN_PROGRESS',
            'attempt_number' => 1,
            'started_at' => now()->subMinutes(10),
            'deadline_at' => now()->addMinutes(50),
            'last_seen_at' => now(),
        ]);

        // HTML page must contain exactly ONE x-data="monitoringDashboard()" root
        $htmlResponse = $this->actingAs($admin)->get(route('exams.monitoring.index', $exam));
        $htmlResponse->assertOk();
        $this->assertSame(
            1,
            substr_count($htmlResponse->getContent(), 'x-data="monitoringDashboard()"'),
            'Monitoring view must mount monitoringDashboard() once so table buttons and modals share state.'
        );

        // JSON polling / Refresh endpoint must return attempts & server_now
        $jsonResponse = $this->actingAs($admin)->getJson(route('exams.monitoring.index', ['exam' => $exam, '_t' => time()]));
        $jsonResponse->assertOk()
            ->assertJsonStructure([
                'attempts' => [
                    ['id', 'student_name', 'status', 'connection_status', 'is_locked', 'deadline_at'],
                ],
                'server_now',
            ]);
    }

    public function test_admin_and_assigned_proctor_can_execute_monitoring_controls_while_kurikulum_and_guru_blocked(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super_admin');

        $kurikulum = User::factory()->create(['status' => 'active']);
        $kurikulum->assignRole('kurikulum');

        $teacher = User::factory()->create(['status' => 'active']);
        $teacher->assignRole('guru');

        $exam = Exam::factory()->create([
            'created_by' => $teacher->id,
            'status' => 'PUBLISHED',
            'start_at' => now()->subMinutes(10),
            'end_at' => now()->addMinutes(60),
        ]);

        $proctor = User::factory()->create(['status' => 'active']);
        $proctor->assignRole('proktor');
        ProctorExamAssignment::create([
            'proctor_id' => $proctor->id,
            'exam_id' => $exam->id,
            'active' => true,
        ]);

        [$studentUser, $student] = $this->createStudentWithClass();
        $exam->participants()->create(['student_id' => $student->id]);

        $attempt = ExamAttempt::create([
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'status' => 'IN_PROGRESS',
            'attempt_number' => 1,
            'started_at' => now()->subMinutes(5),
            'deadline_at' => now()->addMinutes(30),
        ]);

        // Kurikulum and Guru are blocked from monitoring and proctoring controls
        $this->actingAs($kurikulum)->get(route('exams.monitoring.list'))->assertForbidden();
        $this->actingAs($kurikulum)->get(route('exams.monitoring.index', $exam))->assertForbidden();
        $this->actingAs($kurikulum)
            ->postJson(route('exams.attempts.lock', [$exam, $attempt]), ['reason' => 'Unauthorized'])
            ->assertForbidden();

        $this->actingAs($teacher)->get(route('exams.monitoring.list'))->assertForbidden();
        $this->actingAs($teacher)->get(route('exams.monitoring.index', $exam))->assertForbidden();
        $this->actingAs($teacher)
            ->postJson(route('exams.attempts.lock', [$exam, $attempt]), ['reason' => 'Unauthorized'])
            ->assertForbidden();

        // Admin (super_admin) can add extra time, lock, and unlock
        $this->actingAs($admin)
            ->postJson(route('exams.attempts.extra-time', [$exam, $attempt]), ['minutes' => 10])
            ->assertOk()
            ->assertJsonPath('status', 'IN_PROGRESS');

        $this->actingAs($admin)
            ->postJson(route('exams.attempts.lock', [$exam, $attempt]), ['reason' => 'Perpindahan tab mencurigakan'])
            ->assertOk()
            ->assertJsonPath('is_locked', true);

        // Student heartbeat immediately reflects lock state and updated deadline without WebSockets
        $this->actingAs($studentUser)
            ->postJson(route('exams.attempts.heartbeat', [$exam, $attempt]))
            ->assertOk()
            ->assertJsonPath('is_locked', true)
            ->assertJsonPath('attempt_status', 'IN_PROGRESS');

        $this->actingAs($admin)
            ->postJson(route('exams.attempts.unlock', [$exam, $attempt]))
            ->assertOk()
            ->assertJsonPath('is_locked', false);

        // Assigned proctor can force submit
        $this->actingAs($proctor)
            ->postJson(route('exams.attempts.force-submit', [$exam, $attempt]))
            ->assertOk()
            ->assertJsonPath('status', 'AUTO_SUBMITTED');

        $this->assertDatabaseHas('exam_attempts', [
            'id' => $attempt->id,
            'status' => 'AUTO_SUBMITTED',
        ]);
    }

    public function test_exam_session_includes_csrf_meta_and_student_answer_plus_submit_updates_monitoring(): void
    {
        $teacher = User::factory()->create(['status' => 'active']);
        $teacher->assignRole('guru');

        $exam = Exam::factory()->create([
            'created_by' => $teacher->id,
            'status' => 'PUBLISHED',
            'start_at' => now()->subMinutes(10),
            'end_at' => now()->addMinutes(50),
        ]);

        [$studentUser, $student] = $this->createStudentWithClass();
        $exam->participants()->create(['student_id' => $student->id]);

        $attempt = ExamAttempt::create([
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'status' => 'IN_PROGRESS',
            'attempt_number' => 1,
            'started_at' => now()->subMinutes(5),
            'deadline_at' => now()->addMinutes(45),
        ]);

        $snapshot = AttemptQuestionSnapshot::create([
            'exam_attempt_id' => $attempt->id,
            'exam_question_id' => null,
            'question_type' => 'multiple_choice',
            'content' => 'Berapakah 2 + 2?',
            'order' => 1,
            'weight' => 10,
        ]);

        $optionSnapshot = \App\Models\AttemptOptionSnapshot::create([
            'attempt_question_snapshot_id' => $snapshot->id,
            'content' => '4',
            'is_correct' => true,
            'order' => 1,
            'weight' => 1,
        ]);

        $sessionPage = $this->actingAs($studentUser)->get(route('exams.attempts.session', [$exam, $attempt]));
        $sessionPage->assertOk();
        $sessionPage->assertSee('<meta name="csrf-token"', false);

        $this->actingAs($studentUser)->postJson(route('exams.attempts.answers.store', [$exam, $attempt]), [
            'attempt_question_snapshot_id' => $snapshot->id,
            'answer' => ['option_id' => $optionSnapshot->id],
            'client_timestamp' => time(),
        ])->assertOk();

        $this->actingAs($studentUser)->postJson(route('exams.attempts.submit', [$exam, $attempt]))
            ->assertOk()
            ->assertJsonPath('status', 'SUBMITTED');

        // Monitoring immediately shows SUBMITTED (not stuck in IN_PROGRESS)
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super_admin');
        $monitoringJson = $this->actingAs($admin)->getJson(route('exams.monitoring.index', $exam));
        $monitoringJson->assertOk()
            ->assertJsonPath('attempts.0.status', 'SUBMITTED');
    }

    public function test_expired_attempt_auto_finalizes_on_monitoring_and_completed_exam_stays_on_student_dashboard(): void
    {
        $teacher = User::factory()->create(['status' => 'active']);
        $teacher->assignRole('guru');

        $exam = Exam::factory()->create([
            'created_by' => $teacher->id,
            'title' => 'Ujian Matematika Semester Ganjil',
            'status' => 'PUBLISHED',
            'start_at' => now()->subHours(3),
            'end_at' => now()->subHour(), // Exam schedule has already ended
        ]);

        [$studentUser, $student] = $this->createStudentWithClass();
        $exam->participants()->create(['student_id' => $student->id]);

        $attempt = ExamAttempt::create([
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'status' => 'IN_PROGRESS',
            'attempt_number' => 1,
            'started_at' => now()->subHours(2),
            'deadline_at' => now()->subMinutes(30), // Expired without cron running
        ]);

        // Visiting monitoring as admin auto-finalizes the expired IN_PROGRESS attempt
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super_admin');
        $this->actingAs($admin)->getJson(route('exams.monitoring.index', $exam))
            ->assertOk()
            ->assertJsonPath('attempts.0.status', 'AUTO_SUBMITTED');

        $attempt->refresh();
        $this->assertSame('AUTO_SUBMITTED', $attempt->status);

        // Student dashboard still shows the completed exam even though end_at is in the past
        $dashboard = $this->actingAs($studentUser)->get(route('dashboard'));
        $dashboard->assertOk();
        $dashboard->assertSee('Ujian Matematika Semester Ganjil');
        $dashboard->assertSee('SELESAI');
        $dashboard->assertSee('Sudah Dikumpulkan');
    }

    public function test_exam_results_report_never_loses_student_data_across_reopen_or_repeated_checks(): void
    {
        $teacher = User::factory()->create(['status' => 'active']);
        $teacher->assignRole('guru');

        $proctor = User::factory()->create(['status' => 'active']);
        $proctor->assignRole('proktor');

        $exam = Exam::factory()->create([
            'created_by' => $teacher->id,
            'status' => 'OPEN',
            'start_at' => now()->subMinutes(30),
            'end_at' => now()->addMinutes(60),
        ]);

        ProctorExamAssignment::create([
            'proctor_id' => $proctor->id,
            'exam_id' => $exam->id,
            'active' => true,
        ]);

        [$studentUser, $student] = $this->createStudentWithClass();
        $studentUser->update(['name' => 'Ahmad Fauzi Sapmar']);
        $exam->participants()->create(['student_id' => $student->id]);

        $attempt = ExamAttempt::create([
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'status' => 'SUBMITTED',
            'grading_status' => 'FINAL',
            'total_score' => 85,
            'max_total_score' => 100,
            'attempt_number' => 1,
            'started_at' => now()->subMinutes(25),
            'deadline_at' => now()->addMinutes(35),
            'submitted_at' => now()->subMinutes(5),
        ]);

        // First check on Laporan Hasil Ujian: student is visible
        $this->actingAs($teacher)->get(route('exams.results.index', $exam))
            ->assertOk()
            ->assertSee('Ahmad Fauzi Sapmar');

        // Reopen attempt from Integrity Review (status transitions back to IN_PROGRESS)
        $this->actingAs($proctor)->post(route('exams.attempts.reopen-review', [$exam, $attempt]), [
            'reason' => 'Koneksi sempat terputus saat ujian',
        ])->assertRedirect();

        $attempt->refresh();
        $this->assertSame('IN_PROGRESS', $attempt->status);

        // Subsequent check on Laporan Hasil Ujian: student is STILL visible (does not disappear!)
        $this->actingAs($teacher)->get(route('exams.results.index', $exam))
            ->assertOk()
            ->assertSee('Ahmad Fauzi Sapmar')
            ->assertSee('Sedang Mengerjakan');
    }

    public function test_only_guru_can_manage_exam_results_and_concurrent_login_is_blocked(): void
    {
        $guru = User::factory()->create(['status' => 'active', 'password' => bcrypt('Pass12345!')]);
        $guru->assignRole('guru');

        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super_admin');

        $kurikulum = User::factory()->create(['status' => 'active']);
        $kurikulum->assignRole('kurikulum');

        $exam = Exam::factory()->create([
            'created_by' => $guru->id,
            'status' => 'PUBLISHED',
            'results_published_at' => null,
        ]);

        // Super admin & kurikulum can read results, but CANNOT manage (publish / grade)
        $this->actingAs($admin)->get(route('exams.results.index', $exam))->assertOk();
        $this->actingAs($admin)->post(route('exams.results.publish', $exam))->assertForbidden();
        $this->actingAs($admin)->get(route('exams.grading.index', $exam))->assertForbidden();

        $this->actingAs($kurikulum)->post(route('exams.results.publish', $exam))->assertForbidden();
        $this->actingAs($kurikulum)->get(route('exams.grading.index', $exam))->assertForbidden();

        // Guru CAN publish results directly without password confirmation (step-up)
        $this->actingAs($guru)->post(route('exams.results.publish', $exam))->assertRedirect();
        $this->assertNotNull($exam->fresh()->results_published_at);
        $this->actingAs($kurikulum)->get(route('exams.results.index', $exam->fresh()))->assertOk();

        // Concurrent login check: first session creates an active DeviceSession; second login is blocked
        $siswaUser = User::factory()->create([
            'username' => 'siswa_single_1',
            'email' => 'single1@example.com',
            'password' => bcrypt('SecretPass123!'),
            'status' => 'active',
        ]);
        $siswaUser->assignRole('siswa');

        $device = \App\Models\UserDevice::create([
            'user_id' => $siswaUser->id,
            'device_uid' => hash('sha256', 'device-1'),
            'token_hash' => hash('sha256', 'tok-1'),
            'device_name' => 'Chrome Windows',
            'approval_status' => 'APPROVED',
            'last_seen_at' => now(),
        ]);

        $oldSession = \App\Models\DeviceSession::create([
            'user_id' => $siswaUser->id,
            'user_device_id' => $device->id,
            'session_id_hash' => hash('sha256', 'first-active-session-id'),
            'ip_address' => '127.0.0.1',
            'started_at' => now()->subMinutes(5),
            'last_active_at' => now(),
        ]);

        \Illuminate\Support\Facades\Auth::guard('web')->logout();

        // Single Active Session: logging in from another browser/incognito (e.g. after closing tab without logout)
        // succeeds and immediately revokes the previous session so only 1 session stays active at a time.
        $secondLogin = $this->post('/login', [
            'login' => 'siswa_single_1',
            'password' => 'SecretPass123!',
        ]);
        $secondLogin->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($siswaUser);
        $this->assertNotNull($oldSession->fresh()->revoked_at);
    }

    public function test_profile_avatar_uses_relative_route_and_serves_stored_file(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $user = User::factory()->create([
            'avatar' => 'avatars/sample-avatar.png',
            'status' => 'active',
        ]);
        \Illuminate\Support\Facades\Storage::disk('local')->put('avatars/sample-avatar.png', 'fake-png-binary');

        $this->assertStringStartsWith('/profile/avatar/' . $user->id, $user->avatar_url);

        $this->actingAs($user)
            ->get(route('profile.avatar', $user, false))
            ->assertOk();
    }

    public function test_login_ignores_cross_role_intended_url_and_lands_on_dashboard(): void
    {
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'siswa']);
        $siswa = User::factory()->create([
            'username' => 'siswa_intended_1',
            'password' => bcrypt('SecretPass123!'),
            'status' => 'active',
        ]);
        $siswa->assignRole('siswa');

        // Simulate user opening a copied admin link (/security) while logged out, then logging in as siswa
        $this->withSession(['url.intended' => url('/security')])
            ->post('/login', [
                'login' => 'siswa_intended_1',
                'password' => 'SecretPass123!',
            ])
            ->assertRedirect(route('dashboard', absolute: false));
    }
}
