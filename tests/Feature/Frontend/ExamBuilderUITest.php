<?php

namespace Tests\Feature\Frontend;

use App\Models\Exam;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamBuilderUITest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function createGuruUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('guru');
        Teacher::create([
            'user_id' => $user->id,
            'nip' => (string) random_int(100000, 999999),
            'status' => 'active',
        ]);

        return $user;
    }

    public function test_guru_can_access_exam_builder(): void
    {
        $user = $this->createGuruUser();

        $response = $this->actingAs($user)->get('/exams/create');

        $response->assertStatus(200);
        $response->assertSee('Buat Ujian Baru (Exam Builder)');
        $response->assertSee('x-data="examBuilder"', false);
    }

    public function test_exam_builder_wizard_returns_json_on_post(): void
    {
        $user = $this->createGuruUser();
        $subject = Subject::factory()->create();

        $response = $this->actingAs($user)->postJson('/exams', [
            'title' => 'Ujian Akhir Semester',
            'code' => 'UAS-2026',
            'subject_id' => $subject->id,
            'duration' => 120,
            'start_at' => now()->addHour()->toDateTimeString(),
            'end_at' => now()->addHours(3)->toDateTimeString(),
            'random_question' => true,
            'random_option' => true,
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('message', 'Ujian berhasil dibuat.');
        $response->assertJsonStructure(['message', 'exam' => ['id', 'code']]);
    }

    public function test_guru_can_update_draft_exam(): void
    {
        $user = $this->createGuruUser();
        $subject = Subject::factory()->create();

        $exam = Exam::create([
            'title' => 'Ujian Awal',
            'code' => 'UAS-2026-A',
            'subject_id' => $subject->id,
            'duration' => 120,
            'status' => 'DRAFT',
            'created_by' => $user->id,
        ]);

        $response = $this->actingAs($user)->putJson("/exams/{$exam->id}", [
            'title' => 'Ujian Revisi',
            'code' => 'UAS-2026-A',
            'subject_id' => $subject->id,
            'duration' => 90,
            'start_at' => now()->addHour()->toDateTimeString(),
            'end_at' => now()->addHours(3)->toDateTimeString(),
            'random_question' => true,
            'random_option' => true,
        ]);

        $response->assertStatus(200);
        $this->assertEquals('Ujian Revisi', $exam->fresh()->title);
        $this->assertEquals(90, $exam->fresh()->duration);
    }

    public function test_cannot_update_questions_if_not_draft(): void
    {
        $user = $this->createGuruUser();
        $subject = Subject::factory()->create();

        $exam = Exam::create([
            'title' => 'Ujian Aktif',
            'code' => 'UAS-2026-B',
            'subject_id' => $subject->id,
            'duration' => 120,
            'status' => 'PUBLISHED',
            'created_by' => $user->id,
        ]);

        $response = $this->actingAs($user)->putJson("/exams/{$exam->id}/questions", [
            'questions' => [],
        ]);

        $response->assertStatus(403);
        $response->assertSee('Soal tidak dapat diubah karena ujian sudah berjalan atau dipublikasikan.');
    }
}
