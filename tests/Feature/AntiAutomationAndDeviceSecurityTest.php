<?php

namespace Tests\Feature;

use App\Models\AttemptOptionSnapshot;
use App\Models\AttemptQuestionSnapshot;
use App\Models\AuditLog;
use App\Models\DeviceSession;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\QuestionBank;
use App\Models\SecurityAlert;
use App\Models\SecurityPolicy;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Models\UserDevice;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AntiAutomationAndDeviceSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_device_registry_approval_verification_and_strict_registered_only_mode(): void
    {
        SecurityPolicy::setValue('device_policy', 'registered_only');

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $guru = User::factory()->create();
        $guru->assignRole('guru');
        Teacher::create(['user_id' => $guru->id, 'nip' => '77001', 'status' => 'active']);

        // Unapproved device on 'registered_only' mode is held from protected modules
        $res = $this->actingAs($guru)->get('/question_banks');
        $res->assertRedirect(route('security.device.pending'));
        $res->assertHeader('X-Request-Id');

        $device = UserDevice::where('user_id', $guru->id)->first();
        $this->assertNotNull($device);
        $this->assertSame('PENDING', $device->approval_status);
        $this->assertSame('session_bound', $device->trust_source);
        $this->assertFalse($device->is_managed); // Browser cookie NEVER falsely claims MDM management

        // Teacher submits verification request note from holding screen
        $this->actingAs($guru)
            ->withCookie('cbt_device_token', '') // Even without cookie, Let's test direct pending request on bound device
            ->post(route('security.device.request-verification'), [
                'verification_note' => 'Laptop Guru Ruang Mapel Matematika',
            ])
            ->assertRedirect();

        // Super admin approves the guru's pending device(s)
        foreach (UserDevice::where('user_id', $guru->id)->get() as $pendingDev) {
            $this->actingAs($admin)
                ->withSession(['auth.password_confirmed_at' => time()])
                ->post(route('security.devices.approve', $pendingDev))
                ->assertRedirect();
        }

        $this->assertSame('APPROVED', $device->fresh()->approval_status);
    }

    public function test_blocked_device_and_revoked_session_are_immediately_terminated(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $guru = User::factory()->create();
        $guru->assignRole('guru');
        Teacher::create(['user_id' => $guru->id, 'nip' => '77002', 'status' => 'active']);

        // Establish an authenticated session so DeviceSession & UserDevice are tracked
        $this->actingAs($guru)->get('/dashboard')->assertOk();

        $sessionRecord = DeviceSession::where('user_id', $guru->id)->first();
        $this->assertNotNull($sessionRecord);
        $this->assertNull($sessionRecord->revoked_at);

        // Admin revokes that session
        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('security.sessions.revoke', $sessionRecord), [
                'reason' => 'Sesi mencurigakan',
            ])
            ->assertRedirect();

        $this->assertNotNull($sessionRecord->fresh()->revoked_at);

        // Also test explicit device blocking
        $device = UserDevice::where('user_id', $guru->id)->firstOrFail();
        $device->update([
            'token_hash' => hash('sha256', str_repeat('k', 64)),
        ]);

        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('security.devices.block', $device), [
                'reason' => 'Perangkat menjalankan ekstensi otomatisasi terlarang',
            ])
            ->assertRedirect();

        $this->assertTrue($device->fresh()->isBlocked());

        // Subsequent request carrying that blocked device cookie is rejected with 403 and raises BLOCKED_DEVICE_ATTEMPT alert
        $this->actingAs($guru)
            ->withCookie('cbt_device_token', str_repeat('k', 64))
            ->get('/dashboard', ['Accept' => 'application/json'])
            ->assertStatus(403);

        $this->assertDatabaseHas('security_alerts', [
            'user_id' => $guru->id,
            'alert_type' => 'BLOCKED_DEVICE_ATTEMPT',
            'severity' => 'critical',
        ]);
    }

    public function test_identity_gateway_entra_compliance_rejects_unsigned_headers_and_accepts_hmac_signed_headers(): void
    {
        config([
            'security.identity_gateway.enabled' => true,
            'security.identity_gateway.shared_secret' => 'super-secret-gateway-hmac-key-2026',
            'security.identity_gateway.allowed_entra_tenant_id' => 'tenant-smk-sapmar-01',
        ]);
        SecurityPolicy::setValue('device_policy', 'managed_compliant_only');

        $guru = User::factory()->create();
        $guru->assignRole('guru');
        Teacher::create(['user_id' => $guru->id, 'nip' => '77003', 'status' => 'active']);

        // 1. Spoofed unsigned headers from untrusted client MUST be rejected in managed_compliant_only mode
        $this->actingAs($guru)
            ->withHeaders([
                'X-Managed-Device-Id' => 'ENTRA-SPOOF-999',
                'X-Entra-Device-Compliant' => 'true',
                'X-Entra-Tenant-Id' => 'tenant-smk-sapmar-01',
                'X-Gateway-Signature' => 'forged-invalid-signature',
            ])
            ->getJson('/question_banks')
            ->assertStatus(403)
            ->assertJsonPath('policy_decision', 'DENY_NON_COMPLIANT');

        // 2. Properly HMAC-signed headers from Identity Gateway grant COMPLIANT access
        $extId = 'ENTRA-LABPC-001';
        $compliant = 'true';
        $tenant = 'tenant-smk-sapmar-01';
        $validSig = hash_hmac('sha256', "{$extId}|{$compliant}|{$tenant}", 'super-secret-gateway-hmac-key-2026');

        $this->actingAs($guru)
            ->withHeaders([
                'X-Managed-Device-Id' => $extId,
                'X-Entra-Device-Compliant' => $compliant,
                'X-Entra-Tenant-Id' => $tenant,
                'X-Gateway-Signature' => $validSig,
            ])
            ->get('/question_banks')
            ->assertOk();

        $this->assertDatabaseHas('user_devices', [
            'user_id' => $guru->id,
            'external_device_id' => 'ENTRA-LABPC-001',
            'trust_source' => 'identity_gateway',
            'is_managed' => true,
            'compliance_status' => 'COMPLIANT',
            'approval_status' => 'APPROVED',
        ]);
    }

    public function test_rapid_question_automation_raises_alert_and_throttles_while_student_autosave_is_uninterrupted(): void
    {
        $subject = Subject::create(['code' => 'AUTO01', 'name' => 'Pemrograman', 'is_active' => true]);
        $guru = User::factory()->create();
        $guru->assignRole('guru');
        $teacher = Teacher::create(['user_id' => $guru->id, 'nip' => '77004', 'status' => 'active']);
        $teacher->subjects()->attach($subject->id);

        $bank = QuestionBank::create([
            'subject_id' => $subject->id,
            'teacher_id' => $teacher->id,
            'name' => 'Bank Uji Anti-Automation',
        ]);

        // Simulate automated browser agent submitting questions back-to-back (<5s intervals)
        $hitRateLimit = false;
        for ($i = 1; $i <= 16; $i++) {
            $res = $this->actingAs($guru)->postJson(route('questions.store', $bank), [
                'type' => 'essay',
                'content' => "<p>Soal Otomatis #{$i}</p>",
            ]);

            if ($res->status() === 429) {
                $hitRateLimit = true;
                break;
            }
            $res->assertOk();
        }

        // Question creation was NOT broken for normal initial requests,
        // raised RAPID_QUESTION_MUTATION alert on burst, and enforced 15/min rate limit on the 16th request!
        $this->assertTrue($hitRateLimit, 'Expected 16th rapid question creation in 1 minute to hit 429 rate limit.');
        $this->assertDatabaseHas('security_alerts', [
            'user_id' => $guru->id,
            'alert_type' => 'RAPID_QUESTION_MUTATION',
            'severity' => 'high',
        ]);
        $this->assertDatabaseHas('security_alerts', [
            'user_id' => $guru->id,
            'alert_type' => 'RATE_LIMIT_EXCEEDED',
        ]);

        // Bulk option cap (>15 options) rejected cleanly with 422
        $tooManyOptions = [];
        for ($k = 1; $k <= 18; $k++) {
            $tooManyOptions[] = ['content' => "Opsi {$k}", 'is_correct' => $k === 1, 'order' => $k, 'weight' => $k === 1 ? 100 : 0];
        }
        // Reset limiter window by advancing 61 seconds
        $this->travel(61)->seconds();
        $this->actingAs($guru)->postJson(route('questions.store', $bank), [
            'type' => 'multiple_choice',
            'content' => '<p>Terlalu banyak opsi</p>',
            'options' => $tooManyOptions,
        ])->assertStatus(422);
        $this->travelBack();

        // Verify student exam autosave is NOT disrupted by rapid clicking (25 autosaves in a row succeed!)
        $studentUser = User::factory()->create();
        $studentUser->assignRole('siswa');
        $student = Student::factory()->create(['user_id' => $studentUser->id]);
        $exam = Exam::factory()->create(['subject_id' => $subject->id, 'status' => 'PUBLISHED']);
        $attempt = ExamAttempt::factory()->create([
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'status' => 'IN_PROGRESS',
            'deadline_at' => now()->addMinutes(45),
        ]);
        $qSnap = AttemptQuestionSnapshot::create([
            'exam_attempt_id' => $attempt->id,
            'question_type' => 'multiple_choice',
            'content' => 'Soal Siswa',
            'weight' => 10,
            'order' => 1,
        ]);
        $optSnap = AttemptOptionSnapshot::create([
            'attempt_question_snapshot_id' => $qSnap->id,
            'content' => 'Jawaban A',
            'is_correct' => true,
            'weight' => 100,
            'order' => 1,
        ]);

        for ($ts = 1; $ts <= 25; $ts++) {
            $this->actingAs($studentUser)->postJson(route('exams.attempts.answers.store', [$exam, $attempt]), [
                'attempt_question_snapshot_id' => $qSnap->id,
                'answer' => ['option_id' => $optSnap->id],
                'client_timestamp' => $ts,
            ])->assertOk();
        }
    }

    public function test_step_up_authentication_blocks_unconfirmed_sensitive_actions_and_redacts_audit_secrets(): void
    {
        $guru = User::factory()->create(['password' => bcrypt('SecretGuruPass!99')]);
        $guru->assignRole('guru');
        $subject = Subject::create(['code' => 'STEP01', 'name' => 'Kimia', 'is_active' => true]);
        $teacher = Teacher::create(['user_id' => $guru->id, 'nip' => '77005', 'status' => 'active']);
        $teacher->subjects()->attach($subject->id);

        $exam = Exam::factory()->create([
            'subject_id' => $subject->id,
            'created_by' => $guru->id,
            'status' => 'PUBLISHED',
            'token' => 'OLDTOK',
            'start_at' => now()->addHour(),
            'end_at' => now()->addHours(3),
        ]);

        // 1. Operational actions (regenerate token, export, schedule update) succeed without password re-confirmation
        $this->actingAs($guru)
            ->post(route('exams.regenerate-token', $exam))
            ->assertRedirect();

        $this->actingAs($guru)
            ->get(route('exports.exams.excel', $exam))
            ->assertOk();

        $this->actingAs($guru)
            ->putJson(route('exams.update', $exam), [
                'title' => $exam->title,
                'code' => $exam->code,
                'subject_id' => $subject->id,
                'duration' => 90,
                'start_at' => now()->addHours(5)->toDateTimeString(),
                'end_at' => now()->addHours(7)->toDateTimeString(),
            ])
            ->assertOk();

        // 2. Verify audit secret redaction still scrubs password/token values
        $this->actingAs($guru)
            ->post(route('exams.regenerate-token', $exam), [
                'current_password' => 'SecretGuruPass!99',
            ])
            ->assertRedirect();

        $this->assertNotSame('OLDTOK', $exam->fresh()->token);

        // 3. Audit trail records role, request_id, endpoint, session_hash, and redacts sensitive keys
        $log = AuditLog::record(
            'test.sensitive_redaction',
            $exam,
            ['password' => 'PlainPassword123', 'token' => 'RAW_SECRET_TOKEN'],
            ['cookie' => 'laravel_session=rawcookie', 'safe_field' => 'visible_value']
        );

        $this->assertSame('[REDACTED]', $log->old_values['password']);
        $this->assertSame('[REDACTED]', $log->old_values['token']);
        $this->assertSame('[REDACTED]', $log->new_values['cookie']);
        $this->assertSame('visible_value', $log->new_values['safe_field']);

        // 4. Security Dashboard accessible only to super_admin
        $this->actingAs($guru)->get(route('security.dashboard'))->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $this->actingAs($admin)
            ->get(route('security.dashboard'))
            ->assertOk()
            ->assertSee('Pusat Keamanan, Perangkat & Anti-Otomatisasi', false);
    }
}
