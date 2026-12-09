<?php

namespace Tests\Feature\Frontend;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentResultTest extends TestCase
{
    use RefreshDatabase;

    protected User $studentUser;
    protected Student $student;
    protected User $teacherUser;
    protected Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->teacherUser = User::factory()->create();
        $this->teacherUser->assignRole('guru');

        $this->studentUser = User::factory()->create();
        $this->studentUser->assignRole('siswa');

        $this->student = Student::factory()->create([
            'user_id' => $this->studentUser->id,
        ]);

        $this->exam = Exam::factory()->create([
            'created_by' => $this->teacherUser->id,
            'status' => 'PUBLISHED',
            'results_published_at' => null,
        ]);

        $this->exam->participants()->create([
            'student_id' => $this->student->id,
        ]);
    }

    public function test_student_cannot_view_result_of_unsubmitted_attempt(): void
    {
        $this->exam->update(['results_published_at' => now()]);

        $attempt = ExamAttempt::factory()->create([
            'exam_id' => $this->exam->id,
            'student_id' => $this->student->id,
            'status' => 'IN_PROGRESS',
            'grading_status' => 'NOT_GRADED',
        ]);

        $this->actingAs($this->studentUser)
            ->get(route('exams.attempts.result', [$this->exam->id, $attempt->id]))
            ->assertStatus(403);
    }

    public function test_student_cannot_view_result_before_teacher_publishes_results(): void
    {
        $attempt = ExamAttempt::factory()->create([
            'exam_id' => $this->exam->id,
            'student_id' => $this->student->id,
            'status' => 'SUBMITTED',
            'grading_status' => 'WAITING_MANUAL',
            'total_score' => 999,
            'max_total_score' => 1000,
        ]);

        $this->actingAs($this->studentUser)
            ->get(route('exams.attempts.result', [$this->exam->id, $attempt->id]))
            ->assertStatus(403);
    }

    public function test_student_views_final_score_if_published(): void
    {
        $this->exam->update(['results_published_at' => now()]);

        $attempt = ExamAttempt::factory()->create([
            'exam_id' => $this->exam->id,
            'student_id' => $this->student->id,
            'status' => 'SUBMITTED',
            'grading_status' => 'FINAL',
            'total_score' => 85.5,
            'max_total_score' => 100,
        ]);

        $response = $this->actingAs($this->studentUser)
            ->get(route('exams.attempts.result', [$this->exam->id, $attempt->id]));

        $response->assertStatus(200);
        $response->assertSee('Nilai Akhir Anda');
        $response->assertSee('85.5');
        $response->assertSee('100');
        $response->assertSee('86%');
    }

    public function test_student_cannot_view_other_student_result(): void
    {
        $this->exam->update(['results_published_at' => now()]);

        $otherStudentUser = User::factory()->create();
        $otherStudentUser->assignRole('siswa');

        $otherStudent = Student::factory()->create([
            'user_id' => $otherStudentUser->id,
        ]);

        $attempt = ExamAttempt::factory()->create([
            'exam_id' => $this->exam->id,
            'student_id' => $otherStudent->id,
            'status' => 'SUBMITTED',
            'grading_status' => 'FINAL',
        ]);

        $this->actingAs($this->studentUser)
            ->get(route('exams.attempts.result', [$this->exam->id, $attempt->id]))
            ->assertStatus(403);
    }

    public function test_result_view_creates_audit_log(): void
    {
        $this->exam->update(['results_published_at' => now()]);

        $attempt = ExamAttempt::factory()->create([
            'exam_id' => $this->exam->id,
            'student_id' => $this->student->id,
            'status' => 'SUBMITTED',
            'grading_status' => 'FINAL',
        ]);

        $this->actingAs($this->studentUser)
            ->get(route('exams.attempts.result', [$this->exam->id, $attempt->id]))
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->studentUser->id,
            'action' => 'exam_result_viewed',
            'auditable_type' => ExamAttempt::class,
            'auditable_id' => $attempt->id,
        ]);
    }
}
