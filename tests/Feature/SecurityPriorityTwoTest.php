<?php

namespace Tests\Feature;

use App\Models\AttemptOptionSnapshot;
use App\Models\AttemptQuestionSnapshot;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Media;
use App\Models\ParticipantAnswer;
use App\Models\ProctorExamAssignment;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionOption;
use App\Models\QuestionVersion;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\ExamAttemptService;
use App\Services\GradingService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityPriorityTwoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_cbt_04_inactive_and_suspended_users_cannot_login_or_keep_active_session(): void
    {
        $inactiveUser = User::factory()->create([
            'username' => 'inactive_user',
            'status' => 'inactive',
        ]);
        $inactiveUser->assignRole('siswa');

        $this->post('/login', [
            'login' => 'inactive_user',
            'password' => 'password',
        ])->assertSessionHasErrors('login');
        $this->assertGuest();

        $suspendedUser = User::factory()->create([
            'username' => 'suspended_user',
            'status' => 'suspended',
        ]);
        $suspendedUser->assignRole('guru');

        $this->post('/login', [
            'login' => 'suspended_user',
            'password' => 'password',
        ])->assertSessionHasErrors('login');
        $this->assertGuest();

        // Active user suspended mid-session is immediately logged out on next request
        $activeUser = User::factory()->create([
            'username' => 'active_then_suspended',
            'status' => 'active',
        ]);
        $activeUser->assignRole('guru');

        $this->actingAs($activeUser)->get('/dashboard')->assertOk();

        $activeUser->update(['status' => 'suspended']);

        $this->actingAs($activeUser->fresh())
            ->getJson('/dashboard')
            ->assertStatus(403);
        $this->assertGuest();
    }

    public function test_cbt_03_complex_multiple_choice_and_matching_grading_prevent_score_inflation(): void
    {
        $exam = Exam::factory()->create();
        $student = Student::factory()->create();
        $attempt = ExamAttempt::factory()->create([
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'status' => 'IN_PROGRESS',
            'started_at' => now()->subMinutes(5),
            'deadline_at' => now()->addMinutes(30),
        ]);

        // 1. Complex Multiple Choice (max weight 20: 2 correct @ 50% each, 2 wrong @ 0%)
        $cmcSnapshot = AttemptQuestionSnapshot::create([
            'exam_attempt_id' => $attempt->id,
            'question_version_id' => null,
            'question_type' => 'complex_multiple_choice',
            'content' => 'Pilih dua bilangan prima',
            'weight' => 20,
            'order' => 1,
        ]);
        $opt1 = AttemptOptionSnapshot::create(['attempt_question_snapshot_id' => $cmcSnapshot->id, 'content' => '2', 'is_correct' => true, 'weight' => 50, 'order' => 1]);
        $opt2 = AttemptOptionSnapshot::create(['attempt_question_snapshot_id' => $cmcSnapshot->id, 'content' => '3', 'is_correct' => true, 'weight' => 50, 'order' => 2]);
        $opt3 = AttemptOptionSnapshot::create(['attempt_question_snapshot_id' => $cmcSnapshot->id, 'content' => '4', 'is_correct' => false, 'weight' => 0, 'order' => 3]);
        $opt4 = AttemptOptionSnapshot::create(['attempt_question_snapshot_id' => $cmcSnapshot->id, 'content' => '6', 'is_correct' => false, 'weight' => 0, 'order' => 4]);

        // 2. Matching (max weight 30: 3 pairs)
        $matchingSnapshot = AttemptQuestionSnapshot::create([
            'exam_attempt_id' => $attempt->id,
            'question_version_id' => null,
            'question_type' => 'matching',
            'content' => 'Jodohkan ibukota',
            'scoring_metadata' => [
                'pairs' => [
                    ['left' => 'Indonesia', 'right' => 'Jakarta'],
                    ['left' => 'Jepang', 'right' => 'Tokyo'],
                    ['left' => 'Prancis', 'right' => 'Paris'],
                ],
            ],
            'weight' => 30,
            'order' => 2,
        ]);

        $attemptService = app(ExamAttemptService::class);

        // Duplicate option_ids rejected on saveAnswer
        try {
            $attemptService->saveAnswer($attempt, $cmcSnapshot->id, ['option_ids' => [$opt1->id, $opt1->id]], 100);
            $this->fail('Expected InvalidArgumentException for duplicate option_ids');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('duplikat', $e->getMessage());
        }

        // Duplicate left keys rejected on saveAnswer
        try {
            $attemptService->saveAnswer($attempt, $matchingSnapshot->id, [
                'pairs' => [
                    ['left' => 'Indonesia', 'right' => 'Jakarta'],
                    ['left' => 'Indonesia', 'right' => 'Jakarta'],
                ],
            ], 101);
            $this->fail('Expected InvalidArgumentException for duplicate matching left keys');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('duplikasi', $e->getMessage());
        }

        // Simulate raw tampered answers in DB: selecting ALL options on CMC + duplicated matching pairs
        $cmcAnswer = ParticipantAnswer::create([
            'exam_attempt_id' => $attempt->id,
            'attempt_question_snapshot_id' => $cmcSnapshot->id,
            'answer' => ['option_ids' => [$opt1->id, $opt2->id, $opt3->id, $opt4->id]],
            'client_timestamp' => 200,
        ]);

        $matchAnswer = ParticipantAnswer::create([
            'exam_attempt_id' => $attempt->id,
            'attempt_question_snapshot_id' => $matchingSnapshot->id,
            'answer' => [
                'pairs' => [
                    ['left' => 'Indonesia', 'right' => 'Jakarta'],
                    ['left' => 'Indonesia', 'right' => 'Jakarta'],
                    ['left' => 'Indonesia', 'right' => 'Jakarta'],
                    ['left' => 'Indonesia', 'right' => 'Jakarta'],
                ],
            ],
            'client_timestamp' => 201,
        ]);

        $attempt->update(['status' => 'SUBMITTED', 'submitted_at' => now()]);
        app(GradingService::class)->gradeAttempt($attempt->fresh());

        $attempt->refresh();
        $cmcAnswer->refresh();
        $matchAnswer->refresh();

        $this->assertSame('AUTO_GRADED', $attempt->grading_status);
        // Selecting all 4 options (2 right + 2 wrong) yields 0, NOT 20!
        $this->assertEquals(0.0, (float) $cmcAnswer->awarded_score);
        // Repeating 1 correct pair 4 times yields only 1/3 of 30 = 10, NOT 40!
        $this->assertEquals(10.0, (float) $matchAnswer->awarded_score);
        $this->assertEquals(10.0, (float) $attempt->total_score);
        $this->assertLessThanOrEqual((float) $attempt->max_total_score, (float) $attempt->total_score);
    }

    public function test_cbt_05_proctor_isolated_to_assigned_monitoring_only_and_kurikulum_respects_published_results(): void
    {
        $guru = User::factory()->create();
        $guru->assignRole('guru');

        $proctor = User::factory()->create();
        $proctor->assignRole('proktor');

        $kurikulum = User::factory()->create();
        $kurikulum->assignRole('kurikulum');

        $assignedExam = Exam::factory()->create([
            'created_by' => $guru->id,
            'status' => 'PUBLISHED',
            'token' => 'TOK999',
            'start_at' => now()->subMinutes(10),
            'end_at' => now()->addMinutes(50),
            'results_published_at' => null,
        ]);

        $unassignedExam = Exam::factory()->create([
            'created_by' => $guru->id,
            'status' => 'PUBLISHED',
            'token' => 'SECRET',
            'start_at' => now()->subMinutes(10),
            'end_at' => now()->addMinutes(50),
        ]);

        ProctorExamAssignment::create([
            'proctor_id' => $proctor->id,
            'exam_id' => $assignedExam->id,
            'active' => true,
        ]);

        // Proctor blocked from /exams list, /exams/{exam} detail (both assigned and unassigned), and /results
        $this->actingAs($proctor)->get(route('exams.index'))->assertForbidden();
        $this->actingAs($proctor)->get(route('exams.show', $assignedExam))->assertForbidden();
        $this->actingAs($proctor)->get(route('exams.show', $unassignedExam))->assertForbidden();
        $this->actingAs($proctor)->get(route('exams.results.index', $assignedExam))->assertForbidden();

        // Proctor CAN open assigned monitoring view (which displays token) and is blocked from unassigned monitoring
        $this->actingAs($proctor)
            ->get(route('exams.monitoring.index', $assignedExam))
            ->assertOk()
            ->assertSee('TOK999');
        $this->actingAs($proctor)
            ->get(route('exams.monitoring.index', $unassignedExam))
            ->assertForbidden();

        // Proctor dashboard only shows assigned exam, never unassigned exam
        $this->actingAs($proctor)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee($assignedExam->title)
            ->assertDontSee($unassignedExam->title);

        // Kurikulum cannot view unpublished results or publish results directly
        $this->actingAs($kurikulum)->get(route('exams.results.index', $assignedExam))->assertForbidden();
        $this->actingAs($kurikulum)->post(route('exams.results.publish', $assignedExam))->assertForbidden();

        // Once guru publishes results (with step-up password confirmation), kurikulum can view results
        $this->actingAs($guru)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('exams.results.publish', $assignedExam))
            ->assertRedirect();
        $this->actingAs($kurikulum)->get(route('exams.results.index', $assignedExam->fresh()))->assertOk();
    }

    public function test_cbt_06_cross_teacher_ownership_enforced_on_media_questions_and_subjects(): void
    {
        Storage::fake('local');

        $mtk = Subject::create(['code' => 'MTK06', 'name' => 'Matematika', 'is_active' => true]);
        $bin = Subject::create(['code' => 'BIN06', 'name' => 'Bahasa Indonesia', 'is_active' => true]);

        $guruA = User::factory()->create();
        $guruA->assignRole('guru');
        $teacherA = Teacher::create(['user_id' => $guruA->id, 'nip' => '1001', 'status' => 'active']);
        $teacherA->subjects()->attach($mtk->id);

        $guruB = User::factory()->create();
        $guruB->assignRole('guru');
        $teacherB = Teacher::create(['user_id' => $guruB->id, 'nip' => '1002', 'status' => 'active']);
        $teacherB->subjects()->attach($bin->id);

        $bankA = QuestionBank::create(['subject_id' => $mtk->id, 'name' => 'Bank A', 'teacher_id' => $teacherA->id]);
        $questionA = Question::create(['question_bank_id' => $bankA->id, 'status' => 'PUBLISHED', 'created_by' => $guruA->id]);
        $versionA = QuestionVersion::create([
            'question_id' => $questionA->id,
            'version' => 1,
            'type' => 'essay',
            'content' => 'Soal Rahasia Guru A',
            'created_by' => $guruA->id,
        ]);
        $questionA->update(['current_version_id' => $versionA->id]);

        $mediaA = Media::create([
            'file_path' => 'media/a.jpg',
            'file_name' => 'a.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 512,
            'mediable_type' => QuestionVersion::class,
            'mediable_id' => $versionA->id,
            'created_by' => $guruA->id,
        ]);

        // 1. Guru B cannot upload media attached to Guru A's question
        $this->actingAs($guruB)->postJson(route('media.store'), [
            'file' => UploadedFile::fake()->image('hijack.jpg'),
            'mediable_id' => $questionA->id,
            'mediable_type' => Question::class,
        ])->assertForbidden();

        // 2. Guru B cannot hijack Guru A's media_ids when creating their own question
        $bankB = QuestionBank::create(['subject_id' => $bin->id, 'name' => 'Bank B', 'teacher_id' => $teacherB->id]);
        $this->actingAs($guruB)->postJson(route('questions.store', $bankB), [
            'type' => 'essay',
            'content' => '<p>Soal Guru B</p>',
            'media_ids' => [$mediaA->id],
        ])->assertOk();
        $this->assertEquals($versionA->id, $mediaA->fresh()->mediable_id);

        // 3. Guru B cannot create an exam for Guru A's subject (MTK)
        $this->actingAs($guruB)->post(route('exams.store'), [
            'title' => 'Ujian Lintas Mapel',
            'code' => 'EX-LINTAS-01',
            'subject_id' => $mtk->id,
            'duration' => 60,
            'start_at' => now()->addHour()->toDateTimeString(),
            'end_at' => now()->addHours(3)->toDateTimeString(),
        ])->assertForbidden();

        // 4. Guru B cannot attach Guru A's question_version_id to Guru B's own exam
        $examB = Exam::factory()->create([
            'subject_id' => $bin->id,
            'created_by' => $guruB->id,
            'status' => 'DRAFT',
        ]);

        $this->actingAs($guruB)->putJson(route('exams.updateQuestions', $examB), [
            'questions' => [
                [
                    'question_version_id' => $versionA->id,
                    'order' => 1,
                    'weight' => 10,
                ],
            ],
        ])->assertForbidden();
    }

    public function test_cbt_08_backup_download_blocks_arbitrary_paths_and_allows_only_valid_backup_zip(): void
    {
        Storage::fake('local');
        config(['backup.backup.destination.disks' => ['local']]);
        config(['backup.backup.name' => 'CBT-Backups']);

        Storage::disk('local')->put('.env', 'APP_KEY=secret');
        Storage::disk('local')->put('media/private.jpg', 'imgdata');
        Storage::disk('local')->put('CBT-Backups/notes.txt', 'not-a-zip');
        Storage::disk('local')->put('CBT-Backups/2026-11-30-backup.zip', 'PK-fake-zip-content');

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');
        $stepUpSession = ['auth.password_confirmed_at' => time()];

        $this->actingAs($superAdmin)->withSession($stepUpSession)
            ->get(route('system.backup.download', ['path' => '.env']))
            ->assertForbidden();

        $this->actingAs($superAdmin)->withSession($stepUpSession)
            ->get(route('system.backup.download', ['path' => 'CBT-Backups/../.env']))
            ->assertForbidden();

        $this->actingAs($superAdmin)->withSession($stepUpSession)
            ->get(route('system.backup.download', ['path' => 'media/private.jpg']))
            ->assertForbidden();

        $this->actingAs($superAdmin)->withSession($stepUpSession)
            ->get(route('system.backup.download', ['path' => 'CBT-Backups/notes.txt']))
            ->assertForbidden();

        $this->actingAs($superAdmin)->withSession($stepUpSession)
            ->get(route('system.backup.download', ['path' => 'CBT-Backups/2026-11-30-backup.zip']))
            ->assertOk();
    }
}
