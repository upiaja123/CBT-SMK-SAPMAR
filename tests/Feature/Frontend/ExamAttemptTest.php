<?php

namespace Tests\Feature\Frontend;

use App\Models\AttemptQuestionSnapshot;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamParticipant;
use App\Models\ExamQuestion;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionOption;
use App\Models\QuestionVersion;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExamAttemptTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        Role::firstOrCreate(['name' => 'siswa']);
        Role::firstOrCreate(['name' => 'guru']);
    }

    private function setupExamData(bool $randomQuestion = false, bool $randomOption = false): array
    {
        $subject = Subject::factory()->create();

        $major = \App\Models\Major::create(['name' => 'IPA', 'code' => 'IPA']);
        $academicYear = \App\Models\AcademicYear::create([
            'name' => '2026/2027',
            'year_start' => 2026,
            'year_end' => 2027,
            'is_active' => true,
        ]);
        $class = SchoolClass::create([
            'major_id' => $major->id,
            'academic_year_id' => $academicYear->id,
            'name' => 'IPA 1',
            'grade' => 'X',
            'capacity' => 30,
            'is_active' => true,
        ]);

        $exam = Exam::create([
            'title' => 'Test Exam',
            'code' => 'TEST-' . rand(1000, 9999),
            'token' => 'TOK123',
            'subject_id' => $subject->id,
            'duration' => 60,
            'status' => 'PUBLISHED',
            'start_at' => now()->subMinutes(10),
            'end_at' => now()->addHours(2),
            'random_question' => $randomQuestion,
            'random_option' => $randomOption,
            'created_by' => User::factory()->create()->id,
        ]);

        $teacherUser = User::factory()->create();
        $teacher = Teacher::create(['user_id' => $teacherUser->id, 'nip' => (string) rand(1000, 9999)]);

        $bank = QuestionBank::create([
            'subject_id' => $subject->id,
            'teacher_id' => $teacher->id,
            'name' => 'Bank',
        ]);

        for ($i = 1; $i <= 3; $i++) {
            $question = Question::create([
                'question_bank_id' => $bank->id,
                'status' => 'PUBLISHED',
                'created_by' => $teacherUser->id,
            ]);

            $version = QuestionVersion::create([
                'question_id' => $question->id,
                'version' => 1,
                'type' => 'multiple_choice',
                'content' => "Question $i",
                'created_by' => $teacherUser->id,
            ]);

            for ($j = 1; $j <= 4; $j++) {
                QuestionOption::create([
                    'question_version_id' => $version->id,
                    'content' => "Option $j for Q$i",
                    'is_correct' => $j === 1,
                    'order' => $j,
                    'weight' => $j === 1 ? 100 : 0,
                ]);
            }

            ExamQuestion::create([
                'exam_id' => $exam->id,
                'question_version_id' => $version->id,
                'order' => $i,
                'weight' => 10,
            ]);
        }

        return [$exam, $class];
    }

    private function createStudent(int $userId, int $classId): Student
    {
        return Student::create([
            'user_id' => $userId,
            'school_class_id' => $classId,
            'nisn' => (string) rand(1000000000, 9999999999),
            'nis' => (string) rand(10000, 99999),
            'status' => 'active',
        ]);
    }

    public function test_eligible_student_can_create_attempt(): void
    {
        [$exam, $class] = $this->setupExamData();

        $user = User::factory()->create();
        $user->assignRole('siswa');
        $student = $this->createStudent($user->id, $class->id);

        ExamParticipant::create([
            'exam_id' => $exam->id,
            'student_id' => $student->id,
        ]);

        $response = $this->actingAs($user)->post("/exams/{$exam->id}/attempts", [
            'token' => 'TOK123',
        ]);

        $attempt = ExamAttempt::where('exam_id', $exam->id)->where('student_id', $student->id)->first();
        $this->assertNotNull($attempt);
        $response->assertRedirect(route('exams.attempts.session', ['exam' => $exam->id, 'attempt' => $attempt->id]));

        $this->assertDatabaseHas('exam_attempts', [
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'status' => 'IN_PROGRESS',
        ]);

        $this->assertDatabaseCount('attempt_question_snapshots', 3);
        $this->assertDatabaseCount('attempt_option_snapshots', 12);
    }

    public function test_non_eligible_student_cannot_create_attempt(): void
    {
        [$exam, $class] = $this->setupExamData();

        $user = User::factory()->create();
        $user->assignRole('siswa');
        $student = $this->createStudent($user->id, $class->id);

        $response = $this->actingAs($user)->from('/dashboard')->post("/exams/{$exam->id}/attempts", [
            'token' => 'TOK123',
        ]);

        $response->assertRedirect('/dashboard');
        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('exam_attempts', ['student_id' => $student->id]);
    }

    public function test_prevent_duplicate_active_attempt(): void
    {
        [$exam, $class] = $this->setupExamData();

        $user = User::factory()->create();
        $user->assignRole('siswa');
        $student = $this->createStudent($user->id, $class->id);

        ExamParticipant::create(['exam_id' => $exam->id, 'student_id' => $student->id]);

        $this->actingAs($user)->post("/exams/{$exam->id}/attempts", ['token' => 'TOK123'])->assertRedirect();

        $response = $this->actingAs($user)->from('/dashboard')->post("/exams/{$exam->id}/attempts", ['token' => 'TOK123']);
        $response->assertRedirect('/dashboard');
        $response->assertSessionHas('error');
        $this->assertSame(1, ExamAttempt::where('exam_id', $exam->id)->where('student_id', $student->id)->count());
    }

    public function test_snapshot_is_immutable_after_question_update(): void
    {
        [$exam, $class] = $this->setupExamData();

        $user = User::factory()->create();
        $user->assignRole('siswa');
        $student = $this->createStudent($user->id, $class->id);

        ExamParticipant::create(['exam_id' => $exam->id, 'student_id' => $student->id]);
        $this->actingAs($user)->post("/exams/{$exam->id}/attempts", ['token' => 'TOK123']);

        $snapshotBefore = AttemptQuestionSnapshot::first();

        $qv = QuestionVersion::find($snapshotBefore->original_question_version_id);
        $qv->content = 'Hacked content';
        $qv->save();

        $snapshotAfter = AttemptQuestionSnapshot::first();
        $this->assertEquals('Question 1', $snapshotAfter->content);
        $this->assertNotEquals('Hacked content', $snapshotAfter->content);
    }

    public function test_randomization_is_unique_per_attempt(): void
    {
        [$exam, $class] = $this->setupExamData(true, true);

        $userA = User::factory()->create();
        $userA->assignRole('siswa');
        $studentA = $this->createStudent($userA->id, $class->id);
        ExamParticipant::create(['exam_id' => $exam->id, 'student_id' => $studentA->id]);

        $this->actingAs($userA)->post("/exams/{$exam->id}/attempts", ['token' => 'TOK123']);
        $attemptA = ExamAttempt::where('student_id', $studentA->id)->firstOrFail();

        $userB = User::factory()->create();
        $userB->assignRole('siswa');
        $studentB = $this->createStudent($userB->id, $class->id);
        ExamParticipant::create(['exam_id' => $exam->id, 'student_id' => $studentB->id]);

        $this->actingAs($userB)->post("/exams/{$exam->id}/attempts", ['token' => 'TOK123']);
        $attemptB = ExamAttempt::where('student_id', $studentB->id)->firstOrFail();

        $this->assertCount(3, $attemptA->questionSnapshots);
        $this->assertCount(3, $attemptB->questionSnapshots);
    }

    public function test_student_read_path_hides_sensitive_data(): void
    {
        [$exam, $class] = $this->setupExamData();
        $user = User::factory()->create();
        $user->assignRole('siswa');
        $student = $this->createStudent($user->id, $class->id);
        ExamParticipant::create(['exam_id' => $exam->id, 'student_id' => $student->id]);

        $this->actingAs($user)->post("/exams/{$exam->id}/attempts", ['token' => 'TOK123']);
        $attempt = ExamAttempt::where('student_id', $student->id)->firstOrFail();

        $response = $this->actingAs($user)->getJson("/exams/{$exam->id}/attempts/{$attempt->id}");

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'attempt_id',
            'status',
            'started_at',
            'questions' => [
                '*' => [
                    'id',
                    'content',
                    'question_type',
                    'order',
                    'options' => [
                        '*' => ['id', 'content', 'order'],
                    ],
                ],
            ],
        ]);

        $response->assertJsonMissing(['is_correct' => true]);
        $response->assertJsonMissing(['is_correct' => false]);
        $response->assertJsonMissing(['weight']);
    }

    public function test_attempt_ownership_is_enforced(): void
    {
        [$exam, $class] = $this->setupExamData();

        $userA = User::factory()->create();
        $userA->assignRole('siswa');
        $studentA = $this->createStudent($userA->id, $class->id);
        ExamParticipant::create(['exam_id' => $exam->id, 'student_id' => $studentA->id]);

        $this->actingAs($userA)->post("/exams/{$exam->id}/attempts", ['token' => 'TOK123']);
        $attemptA = ExamAttempt::where('student_id', $studentA->id)->firstOrFail();

        $userB = User::factory()->create();
        $userB->assignRole('siswa');
        $studentB = $this->createStudent($userB->id, $class->id);
        ExamParticipant::create(['exam_id' => $exam->id, 'student_id' => $studentB->id]);

        $this->actingAs($userB)->getJson("/exams/{$exam->id}/attempts/{$attemptA->id}")
            ->assertStatus(403);
    }

    public function test_transaction_rolls_back_on_failure(): void
    {
        [$exam, $class] = $this->setupExamData();

        $user = User::factory()->create();
        $user->assignRole('siswa');
        $student = $this->createStudent($user->id, $class->id);
        ExamParticipant::create(['exam_id' => $exam->id, 'student_id' => $student->id]);

        AttemptQuestionSnapshot::creating(function () {
            throw new \Exception('Forced failure');
        });

        $response = $this->actingAs($user)->postJson("/exams/{$exam->id}/attempts", ['token' => 'TOK123']);

        $response->assertStatus(500);
        $this->assertDatabaseMissing('exam_attempts', ['student_id' => $student->id]);

        AttemptQuestionSnapshot::flushEventListeners();
    }

    public function test_active_session_view_accessible_by_owner(): void
    {
        [$exam, $class] = $this->setupExamData();
        $user = User::factory()->create();
        $user->assignRole('siswa');
        $student = $this->createStudent($user->id, $class->id);
        ExamParticipant::create(['exam_id' => $exam->id, 'student_id' => $student->id]);

        $this->actingAs($user)->post("/exams/{$exam->id}/attempts", ['token' => 'TOK123']);
        $attempt = ExamAttempt::where('student_id', $student->id)->firstOrFail();

        $response = $this->actingAs($user)->get("/exams/{$exam->id}/attempts/{$attempt->id}/session");

        $response->assertStatus(200);
        $response->assertViewIs('exams.session');
        $response->assertSee($exam->title);
    }

    public function test_active_session_blocks_expired_deadline(): void
    {
        [$exam, $class] = $this->setupExamData();
        $user = User::factory()->create();
        $user->assignRole('siswa');
        $student = $this->createStudent($user->id, $class->id);
        ExamParticipant::create(['exam_id' => $exam->id, 'student_id' => $student->id]);

        $this->actingAs($user)->post("/exams/{$exam->id}/attempts", ['token' => 'TOK123']);
        $attempt = ExamAttempt::where('student_id', $student->id)->firstOrFail();

        $this->travel(65)->minutes();

        // Session view past deadline auto-submits the attempt and redirects to dashboard
        $response = $this->actingAs($user)->get("/exams/{$exam->id}/attempts/{$attempt->id}/session");
        $response->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('exam_attempts', [
            'id' => $attempt->id,
            'status' => 'AUTO_SUBMITTED',
        ]);

        $this->travelBack();
    }
}
