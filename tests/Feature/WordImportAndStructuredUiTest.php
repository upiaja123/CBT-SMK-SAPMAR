<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ProctorExamAssignment;
use App\Models\QuestionBank;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\WordQuestionImporterService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

class WordImportAndStructuredUiTest extends TestCase
{
    use RefreshDatabase;

    private User $guru;
    private Teacher $teacher;
    private QuestionBank $bank;
    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->guru = User::factory()->create(['status' => 'active']);
        $this->guru->assignRole('guru');
        $this->teacher = Teacher::create(['user_id' => $this->guru->id, 'nip' => '7001', 'status' => 'active']);
        $this->subject = Subject::create(['code' => 'MTK', 'name' => 'Matematika', 'is_active' => true]);
        $this->teacher->subjects()->attach($this->subject->id);

        $this->bank = QuestionBank::create([
            'subject_id' => $this->subject->id,
            'exam_type' => 'ASAS',
            'grade' => 'X',
            'name' => 'Bank ASAS Matematika',
            'teacher_id' => $this->teacher->id,
        ]);
    }

    private function makeDocx(string $bodyXml): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tst') . '.docx';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>' . $bodyXml . '</w:body></w:document>');
        $zip->close();

        return $path;
    }

    private function p(string $text): string
    {
        return '<w:p><w:r><w:t xml:space="preserve">' . htmlspecialchars($text, ENT_XML1) . '</w:t></w:r></w:p>';
    }

    public function test_generated_template_is_parsable_and_imports_two_questions(): void
    {
        $service = app(WordQuestionImporterService::class);
        $path = $service->generateTemplateDocx($this->bank);

        $items = $service->parseDocx($path);
        $this->assertCount(2, $items);
        $this->assertTrue($items[0]['options'][1]['is_correct']); // B = Jakarta
        $this->assertCount(5, $items[0]['options']);
        @unlink($path);
    }

    public function test_guru_can_download_template_and_import_numbered_format_with_proper_weights(): void
    {
        $this->actingAs($this->guru)
            ->get(route('questions.word_template', $this->bank))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $docx = $this->makeDocx(
            $this->p('1. Berapakah 2 + 3?') . $this->p('A. 4') . $this->p('B. 5') . $this->p('C. 6') . $this->p('D. 7') . $this->p('Kunci: B')
            . $this->p('2. Akar dari 81 adalah') . $this->p('A. 7') . $this->p('B. 8') . $this->p('C. 9') . $this->p('D. 10') . $this->p('Kunci: C')
        );

        $file = new UploadedFile($docx, 'soal.docx', null, null, true);

        $this->actingAs($this->guru)
            ->post(route('questions.import_word', $this->bank), ['word_file' => $file, 'initial_status' => 'PUBLISHED'])
            ->assertRedirect(route('question_banks.show', $this->bank));

        $this->bank->refresh();
        $this->assertSame(2, $this->bank->questions()->where('status', 'PUBLISHED')->count());
        $q = $this->bank->questions()->with('currentVersion.options')->first();
        $this->assertSame('multiple_choice', $q->currentVersion->type);
        $this->assertSame(1, $q->currentVersion->options->where('is_correct', true)->count());
        $correctOpt = $q->currentVersion->options->firstWhere('is_correct', true);
        $this->assertStringContainsString('5', $correctOpt->content);
        $this->assertEquals(100, (float) $correctOpt->weight);
    }

    public function test_import_rejects_missing_answer_key_and_blocks_kurikulum_or_other_guru(): void
    {
        $docx = $this->makeDocx($this->p('1. Soal tanpa kunci') . $this->p('A. Satu') . $this->p('B. Dua'));
        $file = new UploadedFile($docx, 'soal.docx', null, null, true);

        $this->actingAs($this->guru)
            ->post(route('questions.import_word', $this->bank), ['word_file' => $file])
            ->assertSessionHas('error');

        $this->assertSame(0, $this->bank->questions()->count());

        // Kurikulum cannot import questions
        $kurikulum = User::factory()->create(['status' => 'active']);
        $kurikulum->assignRole('kurikulum');
        $validPath = app(WordQuestionImporterService::class)->generateTemplateDocx($this->bank);
        $validFile = new UploadedFile($validPath, 'tpl.docx', null, null, true);

        $this->actingAs($kurikulum)
            ->post(route('questions.import_word', $this->bank), ['word_file' => $validFile])
            ->assertForbidden();

        // Another teacher cannot import into someone else's bank
        $otherGuru = User::factory()->create(['status' => 'active']);
        $otherGuru->assignRole('guru');
        Teacher::create(['user_id' => $otherGuru->id, 'nip' => '7002', 'status' => 'active']);

        $this->actingAs($otherGuru)
            ->post(route('questions.import_word', $this->bank), ['word_file' => $validFile])
            ->assertForbidden();

        @unlink($validPath);
    }

    public function test_structured_pages_and_filters_render_across_guru_kurikulum_proktor_and_siswa(): void
    {
        $activeExam = Exam::factory()->create([
            'subject_id' => $this->subject->id,
            'exam_type' => 'ASAS',
            'grade' => 'X',
            'title' => 'ASAS Matematika Aktif',
            'status' => 'PUBLISHED',
            'start_at' => now()->subMinutes(15),
            'end_at' => now()->addHours(1),
            'created_by' => $this->guru->id,
        ]);

        $pastExam = Exam::factory()->create([
            'subject_id' => $this->subject->id,
            'exam_type' => 'ASTS',
            'grade' => 'X',
            'title' => 'ASTS Matematika Lama',
            'status' => 'PUBLISHED',
            'start_at' => now()->subDays(10),
            'end_at' => now()->subDays(10)->addHours(2),
            'created_by' => $this->guru->id,
            'results_published_at' => now()->subDays(9),
        ]);

        // Guru views structured Question Bank, Exam Management, Reports, and Monitoring
        $this->actingAs($this->guru)->get(route('question_banks.index', ['exam_type' => 'ASAS']))
            ->assertOk()
            ->assertSee('Matematika')
            ->assertSee('Bank ASAS Matematika');

        $this->actingAs($this->guru)->get(route('exams.index'))
            ->assertOk()
            ->assertSee('ASAS Matematika Aktif')
            ->assertSee('Riwayat Ujian Lama')
            ->assertSee('ASTS Matematika Lama');

        $this->actingAs($this->guru)->get(route('exams.index', ['exam_type' => 'ASAS']))
            ->assertOk()
            ->assertSee('ASAS Matematika Aktif')
            ->assertDontSee('ASTS Matematika Lama');

        $this->actingAs($this->guru)->get(route('reports.index', ['exam_type' => 'ASTS']))
            ->assertOk()
            ->assertSee('ASTS Matematika Lama')
            ->assertDontSee('ASAS Matematika Aktif');

        // Kurikulum sees structured Question Banks & Exams
        $kurikulum = User::factory()->create(['status' => 'active']);
        $kurikulum->assignRole('kurikulum');
        $this->actingAs($kurikulum)->get(route('question_banks.index'))->assertOk()->assertSee('Bank ASAS Matematika');
        $this->actingAs($kurikulum)->get(route('exams.index'))->assertOk()->assertSee('ASAS Matematika Aktif');

        // Proctor sees structured Monitoring List with phase & exam_type filters
        $proktor = User::factory()->create(['status' => 'active']);
        $proktor->assignRole('proktor');
        ProctorExamAssignment::create(['proctor_id' => $proktor->id, 'exam_id' => $activeExam->id, 'active' => true]);

        $this->actingAs($proktor)->get(route('exams.monitoring.list', ['phase' => 'ongoing', 'exam_type' => 'ASAS']))
            ->assertOk()
            ->assertSee('ASAS Matematika Aktif');

        // Student sees structured Hasil Ujian Saya with ASAS/ASTS filter
        $siswaUser = User::factory()->create(['status' => 'active', 'name' => 'Rina Sapmar']);
        $siswaUser->assignRole('siswa');
        $student = Student::factory()->create(['user_id' => $siswaUser->id]);
        ExamAttempt::create([
            'exam_id' => $pastExam->id,
            'student_id' => $student->id,
            'status' => 'SUBMITTED',
            'grading_status' => 'FINAL',
            'total_score' => 92,
            'max_total_score' => 100,
            'attempt_number' => 1,
            'started_at' => now()->subDays(10),
            'deadline_at' => now()->subDays(10)->addHour(),
            'submitted_at' => now()->subDays(10)->addMinutes(40),
        ]);

        $this->actingAs($siswaUser)->get(route('reports.index', ['exam_type' => 'ASTS']))
            ->assertOk()
            ->assertSee('ASTS Matematika Lama');

        $this->actingAs($this->guru)->get(route('exams.results.index', [$pastExam, 'search' => 'Rina']))
            ->assertOk()
            ->assertSee('Rina Sapmar');
    }

    public function test_word_omml_math_equation_and_symbols_are_converted_to_katex_formula(): void
    {
        $ommlQuestion = '<w:p>'
            . '<w:r><w:t xml:space="preserve">1. Tentukan nilai dari </w:t></w:r>'
            . '<m:oMath xmlns:m="http://schemas.openxmlformats.org/officeDocument/2006/math">'
            . '<m:f><m:num><m:sSup><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSup><m:r><m:t>+1</m:t></m:r></m:num><m:den><m:rad><m:e><m:r><m:t>4</m:t></m:r></m:e></m:rad></m:den></m:f>'
            . '<m:r><w:t xml:space="preserve"> = </w:t></m:r>'
            . '</m:oMath>'
            . '<w:r><w:t xml:space="preserve"> jika x = 3:</w:t></w:r>'
            . '</w:p>';

        $body = $ommlQuestion
            . $this->p('A. 3')
            . '<w:p><w:r><w:t xml:space="preserve">B. </w:t></w:r><m:oMath xmlns:m="http://schemas.openxmlformats.org/officeDocument/2006/math"><m:f><m:num><m:r><m:t>10</m:t></m:r></m:num><m:den><m:r><m:t>2</m:t></m:r></m:den></m:f></m:oMath></w:p>'
            . $this->p('C. 6')
            . $this->p('D. 8')
            . $this->p('Kunci: B');

        $docx = $this->makeDocx($body);
        $file = new UploadedFile($docx, 'matematika.docx', null, null, true);

        $this->actingAs($this->guru)
            ->post(route('questions.import_word', $this->bank), ['word_file' => $file, 'initial_status' => 'PUBLISHED'])
            ->assertRedirect(route('question_banks.show', $this->bank));

        $q = $this->bank->questions()->with('currentVersion.options')->latest('id')->first();
        $this->assertNotNull($q);
        $this->assertStringContainsString('katex-rendered', $q->currentVersion->content);
        $this->assertStringContainsString('\frac{x^{2}+1}{\sqrt{4}}', $q->currentVersion->content);

        $optB = $q->currentVersion->options->where('order', 2)->first();
        $this->assertTrue((bool) $optB->is_correct);
        $this->assertStringContainsString('data-formula="\frac{10}{2}"', $optB->content);

        // Ensure question preview page renders the formula cleanly
        $this->actingAs($this->guru)
            ->get(route('questions.preview', $q))
            ->assertOk()
            ->assertSee('data-formula="\frac{x^{2}+1}{\sqrt{4}} ="', false);
    }
}
