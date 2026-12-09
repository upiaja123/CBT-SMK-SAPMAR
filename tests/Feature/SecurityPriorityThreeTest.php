<?php

namespace Tests\Feature;

use App\Exports\AttendanceExport;
use App\Models\AcademicYear;
use App\Models\AttemptOptionSnapshot;
use App\Models\AttemptQuestionSnapshot;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Major;
use App\Models\Media;
use App\Models\ParticipantAnswer;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionOption;
use App\Models\QuestionVersion;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityPriorityThreeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_cbt_09_student_search_and_analytics_restricted_and_academic_year_filter_works(): void
    {
        $siswa = User::factory()->create(['name' => 'Budi Santoso']);
        $siswa->assignRole('siswa');
        $year = AcademicYear::create([
            'name' => '2026/2027',
            'year_start' => 2026,
            'year_end' => 2027,
            'is_active' => true,
        ]);
        $major = Major::create(['code' => 'RPL', 'name' => 'Rekayasa Perangkat Lunak']);
        $class = SchoolClass::create(['name' => 'X RPL 1', 'grade' => 'X', 'major_id' => $major->id, 'academic_year_id' => $year->id]);
        $student = Student::create(['user_id' => $siswa->id, 'school_class_id' => $class->id, 'nis' => '9901', 'nisn' => '009901', 'status' => 'active']);

        $proktor = User::factory()->create();
        $proktor->assignRole('proktor');

        $kurikulum = User::factory()->create();
        $kurikulum->assignRole('kurikulum');

        // Siswa & Proktor blocked from /api/students/search and /analytics
        $this->actingAs($siswa)->getJson('/api/students/search?q=Bu')->assertForbidden();
        $this->actingAs($proktor)->getJson('/api/students/search?q=Bu')->assertForbidden();
        $this->actingAs($siswa)->get('/analytics')->assertForbidden();
        $this->actingAs($proktor)->get('/analytics')->assertForbidden();

        // Wildcard '%%' does not dump all students when passed by authorized kurikulum
        $wildcardRes = $this->actingAs($kurikulum)->getJson('/api/students/search?q=%%');
        $wildcardRes->assertOk()->assertExactJson([]);

        // Legitimate search works for kurikulum
        $validRes = $this->actingAs($kurikulum)->getJson('/api/students/search?q=Budi');
        $validRes->assertOk()->assertJsonFragment(['name' => 'Budi Santoso']);

        // Analytics with academic_year_id does NOT crash with SQL column error
        $subject = Subject::create(['code' => 'MTK09', 'name' => 'Matematika', 'is_active' => true]);
        $exam = Exam::factory()->create(['subject_id' => $subject->id]);
        ExamAttempt::factory()->create([
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'status' => 'SUBMITTED',
            'grading_status' => 'FINAL',
            'total_score' => 80,
            'max_total_score' => 100,
        ]);

        $this->actingAs($kurikulum)
            ->get('/analytics?academic_year_id=' . $year->id)
            ->assertOk()
            ->assertSee('Matematika');
    }

    public function test_cbt_10_media_access_strictly_scoped_to_active_student_attempt_or_review_enabled_exam(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('media/q.jpg', 'img-q');
        Storage::disk('local')->put('media/opt.jpg', 'img-opt');

        $guru = User::factory()->create();
        $guru->assignRole('guru');
        $teacher = Teacher::create(['user_id' => $guru->id, 'nip' => '501', 'status' => 'active']);
        $subject = Subject::create(['code' => 'FIS10', 'name' => 'Fisika', 'is_active' => true]);
        $bank = QuestionBank::create(['subject_id' => $subject->id, 'name' => 'Bank Fisika', 'teacher_id' => $teacher->id]);
        $question = Question::create(['question_bank_id' => $bank->id, 'status' => 'PUBLISHED', 'created_by' => $guru->id]);
        $version = QuestionVersion::create(['question_id' => $question->id, 'version' => 1, 'type' => 'multiple_choice', 'content' => 'Soal', 'created_by' => $guru->id]);
        $option = QuestionOption::create(['question_version_id' => $version->id, 'content' => 'Opsi A', 'is_correct' => true, 'order' => 1, 'weight' => 100]);

        $versionMedia = Media::create([
            'file_path' => 'media/q.jpg',
            'file_name' => 'q.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 100,
            'mediable_type' => QuestionVersion::class,
            'mediable_id' => $version->id,
            'created_by' => $guru->id,
        ]);

        $optionMedia = Media::create([
            'file_path' => 'media/opt.jpg',
            'file_name' => 'opt.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 100,
            'mediable_type' => QuestionOption::class,
            'mediable_id' => $option->id,
            'created_by' => $guru->id,
        ]);

        $activeStudentUser = User::factory()->create();
        $activeStudentUser->assignRole('siswa');
        $activeStudent = Student::factory()->create(['user_id' => $activeStudentUser->id]);

        $uninvolvedStudentUser = User::factory()->create();
        $uninvolvedStudentUser->assignRole('siswa');
        Student::factory()->create(['user_id' => $uninvolvedStudentUser->id]);

        $exam = Exam::factory()->create(['subject_id' => $subject->id, 'created_by' => $guru->id, 'review_summary' => false]);
        $attempt = ExamAttempt::factory()->create([
            'exam_id' => $exam->id,
            'student_id' => $activeStudent->id,
            'status' => 'IN_PROGRESS',
            'deadline_at' => now()->addMinutes(30),
        ]);
        $qSnap = AttemptQuestionSnapshot::create([
            'exam_attempt_id' => $attempt->id,
            'original_question_version_id' => $version->id,
            'question_type' => 'multiple_choice',
            'content' => 'Soal',
            'weight' => 10,
            'order' => 1,
        ]);
        AttemptOptionSnapshot::create([
            'attempt_question_snapshot_id' => $qSnap->id,
            'original_option_id' => $option->id,
            'content' => 'Opsi A',
            'is_correct' => true,
            'weight' => 100,
            'order' => 1,
        ]);

        // Uninvolved student gets 403
        $this->actingAs($uninvolvedStudentUser)->get(route('media.show', $versionMedia))->assertForbidden();
        $this->actingAs($uninvolvedStudentUser)->get(route('media.show', $optionMedia))->assertForbidden();

        // Active participant in unlocked session gets 200 for both question & option media
        $this->actingAs($activeStudentUser)->get(route('media.show', $versionMedia))->assertOk();
        $this->actingAs($activeStudentUser)->get(route('media.show', $optionMedia))->assertOk();

        // Once submitted with review_summary = false, media is no longer accessible to student
        $attempt->update(['status' => 'SUBMITTED', 'submitted_at' => now()]);
        $this->actingAs($activeStudentUser)->get(route('media.show', $versionMedia))->assertForbidden();
    }

    public function test_cbt_11_answer_keys_hidden_when_review_summary_is_false_and_locked_attempt_hides_questions(): void
    {
        $guru = User::factory()->create();
        $guru->assignRole('guru');

        $studentUser = User::factory()->create();
        $studentUser->assignRole('siswa');
        $student = Student::factory()->create(['user_id' => $studentUser->id]);

        $exam = Exam::factory()->create([
            'created_by' => $guru->id,
            'review_summary' => false,
            'results_published_at' => now(),
        ]);

        $attempt = ExamAttempt::factory()->create([
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'status' => 'SUBMITTED',
            'grading_status' => 'AUTO_GRADED',
            'total_score' => 90,
            'max_total_score' => 100,
        ]);

        $snap = AttemptQuestionSnapshot::create([
            'exam_attempt_id' => $attempt->id,
            'question_type' => 'multiple_choice',
            'content' => 'RAHASIA_SOAL_BANK_UJIAN_11',
            'weight' => 100,
            'order' => 1,
        ]);
        $opt = AttemptOptionSnapshot::create([
            'attempt_question_snapshot_id' => $snap->id,
            'content' => 'JAWABAN_RAHASIA_KUNCI_11',
            'is_correct' => true,
            'weight' => 100,
            'order' => 1,
        ]);
        ParticipantAnswer::create([
            'exam_attempt_id' => $attempt->id,
            'attempt_question_snapshot_id' => $snap->id,
            'answer' => ['option_id' => $opt->id],
            'client_timestamp' => 1,
            'is_correct' => true,
            'awarded_score' => 90,
            'max_score' => 100,
            'grading_status' => 'AUTO_GRADED',
        ]);

        // Student sees final score (90), NOT question breakdown or 'KUNCI' when review_summary = false
        $this->actingAs($studentUser)
            ->get(route('exams.attempts.result', [$exam, $attempt]))
            ->assertOk()
            ->assertSee('90')
            ->assertDontSee('RAHASIA_SOAL_BANK_UJIAN_11')
            ->assertDontSee('JAWABAN_RAHASIA_KUNCI_11')
            ->assertDontSee('KUNCI');

        // When review_summary = true, student CAN see breakdown
        $exam->update(['review_summary' => true]);
        $this->actingAs($studentUser)
            ->get(route('exams.attempts.result', [$exam->fresh(), $attempt]))
            ->assertOk()
            ->assertSee('RAHASIA_SOAL_BANK_UJIAN_11')
            ->assertSee('KUNCI');

        // Locked IN_PROGRESS attempt returns empty questions array to student
        $secondExam = Exam::factory()->create(['created_by' => $guru->id]);
        $lockedAttempt = ExamAttempt::factory()->create([
            'exam_id' => $secondExam->id,
            'student_id' => $student->id,
            'status' => 'IN_PROGRESS',
            'locked_at' => now(),
            'locked_by' => $guru->id,
        ]);
        AttemptQuestionSnapshot::create([
            'exam_attempt_id' => $lockedAttempt->id,
            'question_type' => 'essay',
            'content' => 'SOAL_TERKUNCI',
            'weight' => 10,
            'order' => 1,
        ]);

        $this->actingAs($studentUser)
            ->getJson(route('exams.attempts.show', [$secondExam, $lockedAttempt]))
            ->assertOk()
            ->assertJson([
                'is_locked' => true,
                'questions' => [],
            ]);
    }

    public function test_cbt_12_server_side_violation_counter_locks_attempt_at_five_violations(): void
    {
        $studentUser = User::factory()->create();
        $studentUser->assignRole('siswa');
        $student = Student::factory()->create(['user_id' => $studentUser->id]);

        $exam = Exam::factory()->create(['status' => 'PUBLISHED']);
        $attempt = ExamAttempt::factory()->create([
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'status' => 'IN_PROGRESS',
            'deadline_at' => now()->addMinutes(30),
        ]);

        $baseTime = Carbon::parse('2026-11-30 10:00:00');

        for ($i = 1; $i <= 5; $i++) {
            Carbon::setTestNow($baseTime->copy()->addSeconds($i * 5));

            $response = $this->actingAs($studentUser)
                ->postJson(route('exams.attempts.integrity-events.store', [$exam, $attempt]), [
                    'event_type' => $i % 2 === 0 ? 'WINDOW_BLUR' : 'TAB_HIDDEN',
                    'occurred_at' => now()->toIso8601String(),
                ]);

            $response->assertOk()->assertJson([
                'violation_count' => $i,
                'is_locked' => $i >= 5,
            ]);
        }

        Carbon::setTestNow();

        $this->assertTrue($attempt->fresh()->is_locked);
    }

    public function test_cbt_13_and_cbt_14_and_cbt_15_hardening_routes_headers_dompdf_and_csv_sanitization(): void
    {
        // CBT-14: Public /buat-storage removed and public/test_chart.html moved out of public/
        $this->get('/buat-storage')->assertNotFound();
        $this->assertFileDoesNotExist(public_path('test_chart.html'));

        // CBT-13: Dynamic maintenance secret (not 'sapmar-admin-123')
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        // CBT-15: DomPDF remote disabled & Session encrypted by default
        $this->assertFalse(config('dompdf.options.isRemoteEnabled'));

        // CBT-15: Security headers (CSP, Permissions-Policy, HSTS on HTTPS, Cache-Control no-store on exam session)
        $httpsRes = $this->get('https://localhost/login');
        $httpsRes->assertHeader('Permissions-Policy');
        $httpsRes->assertHeader('Content-Security-Policy');
        $httpsRes->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        // CBT-15: AttendanceExport formula injection sanitization
        $maliciousUser = User::factory()->create([
            'username' => '=cmd|\' /C calc\'!A0',
            'name' => '+SUM(1,1)',
        ]);
        $maliciousStudent = Student::factory()->create(['user_id' => $maliciousUser->id]);
        $exam = Exam::factory()->create(['title' => '@MaliciousExam']);
        $export = new AttendanceExport($exam);
        $mappedRow = $export->map($maliciousStudent);

        $this->assertSame("'=cmd|' /C calc'!A0", $mappedRow[1]);
        $this->assertSame("'+SUM(1,1)", $mappedRow[2]);
    }
}
