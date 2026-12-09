<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Support\HtmlSanitizer;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityPriorityOneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_pending_web_registration_appears_in_superadmin_verification_list(): void
    {
        $this->post('/register', [
            'name' => 'Calon Guru Baru',
            'username' => 'calonguru01',
            'email' => 'calonguru01@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super_admin');

        $response = $this->actingAs($admin)->get(route('users.verifications.index'));
        $response->assertStatus(200);
        $response->assertSee('calonguru01');
    }

    public function test_html_sanitizer_strips_xss_vectors_while_preserving_katex_and_math(): void
    {
        $input = '<p>Jika x < 5 maka hitung <span class="katex-rendered" contenteditable="false" data-formula="\frac{2}{3}" onclick="evil()"><span class="katex"><span class="katex-mathml"><math xmlns="http://www.w3.org/1998/Math/MathML"><semantics><mrow><mfrac><mn>2</mn><mn>3</mn></mfrac></mrow><annotation encoding="application/x-tex">\frac{2}{3}</annotation></semantics></math></span><span class="katex-html" aria-hidden="true"><span style="top: -0.5em; position: fixed; background-image: url(javascript:evil)"><svg xmlns="http://www.w3.org/2000/svg" width="1em" height="1em" viewBox="0 0 400 400" onload="evil()"><path d="M0 0 L10 10"/></svg></span></span></span></span></p><script>window.pwn=1</script><img src="x" onerror="window.pwn=2"><a href="javascript:evil()">Klik</a>';

        $clean = HtmlSanitizer::clean($input);

        // Dangerous tags, handlers, protocols, and CSS must be absent
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('window.pwn', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('onload', $clean);
        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringNotContainsString('position: fixed', $clean);

        // Legitimate math inequality, KaTeX attributes, MathML, and SVG radical path must remain intact
        $this->assertStringContainsString('Jika x &lt; 5', $clean);
        $this->assertStringContainsString('class="katex-rendered"', $clean);
        $this->assertStringContainsString('data-formula="\frac{2}{3}"', $clean);
        $this->assertStringContainsString('<mfrac><mn>2</mn><mn>3</mn></mfrac>', $clean);
        $this->assertStringContainsString('top: -0.5em', $clean);
        $this->assertStringContainsString('<path d="M0 0 L10 10">', $clean);
    }

    public function test_question_store_and_update_sanitize_question_and_option_html(): void
    {
        $guruUser = User::factory()->create(['status' => 'active']);
        $guruUser->assignRole('guru');
        $subject = Subject::create(['code' => 'MAT-01', 'name' => 'Matematika', 'is_active' => true]);
        $teacher = Teacher::create(['user_id' => $guruUser->id, 'nip' => '19850101', 'status' => 'active']);
        $teacher->subjects()->attach($subject->id);

        $bank = QuestionBank::create([
            'subject_id' => $subject->id,
            'teacher_id' => $teacher->id,
            'name' => 'Bank Matematika',
            'grade' => 'X',
        ]);

        $response = $this->actingAs($guruUser)->postJson(route('questions.store', $bank), [
            'type' => 'multiple_choice',
            'content' => 'Berapakah <span class="katex-rendered" data-formula="x^2">$x^2$</span>?<script>steal()</script><img src="/media/1" onerror="steal()">',
            'options' => [
                ['content' => '<b>Empat</b><svg onload="steal()"></svg>', 'is_correct' => true, 'order' => 1, 'weight' => 100],
                ['content' => '<iframe src="https://evil.example"></iframe>Lima', 'is_correct' => false, 'order' => 2, 'weight' => 0],
            ],
        ]);

        $response->assertStatus(200);

        $question = Question::with('currentVersion.options')->firstOrFail();
        $this->assertStringContainsString('data-formula="x^2"', $question->currentVersion->content);
        $this->assertStringNotContainsString('<script', $question->currentVersion->content);
        $this->assertStringNotContainsString('onerror', $question->currentVersion->content);

        $firstOption = $question->currentVersion->options->firstWhere('order', 1);
        $secondOption = $question->currentVersion->options->firstWhere('order', 2);
        $this->assertStringContainsString('<b>Empat</b>', $firstOption->content);
        $this->assertStringNotContainsString('onload', $firstOption->content);
        $this->assertStringNotContainsString('<iframe', $secondOption->content);
        $this->assertStringContainsString('Lima', $secondOption->content);
    }
}
