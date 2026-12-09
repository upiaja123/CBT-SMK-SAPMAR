<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('device_uid', 64)->unique();
            $table->string('token_hash', 64)->unique();
            $table->string('device_name', 150);
            $table->string('platform', 60)->nullable();
            $table->string('browser', 60)->nullable();
            $table->string('trust_source', 40)->default('session_bound');
            $table->string('external_device_id', 128)->nullable()->index();
            $table->string('approval_status', 20)->default('PENDING')->index();
            $table->string('compliance_status', 25)->default('UNVERIFIED')->index();
            $table->boolean('is_managed')->default(false);
            $table->timestamp('verification_requested_at')->nullable();
            $table->string('verification_note', 500)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoke_reason', 500)->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->text('last_user_agent')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'approval_status']);
        });

        Schema::create('device_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_device_id')->nullable()->constrained('user_devices')->nullOnDelete();
            $table->string('session_id_hash', 64)->unique();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('last_active_at')->index();
            $table->timestamp('revoked_at')->nullable()->index();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoke_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'revoked_at']);
        });

        Schema::create('security_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_device_id')->nullable()->constrained('user_devices')->nullOnDelete();
            $table->string('role', 40)->nullable();
            $table->string('alert_type', 80)->index();
            $table->string('severity', 20)->default('medium')->index();
            $table->string('status', 20)->default('OPEN')->index();
            $table->string('title', 255);
            $table->text('description');
            $table->string('endpoint', 255)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('request_id', 64)->nullable();
            $table->json('evidence')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution_note', 500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'created_at']);
        });

        Schema::create('security_policies', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->text('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('role', 40)->nullable()->after('user_id');
            $table->foreignId('user_device_id')->nullable()->after('role')->constrained('user_devices')->nullOnDelete();
            $table->string('device_uid', 64)->nullable()->index()->after('user_device_id');
            $table->string('session_hash', 64)->nullable()->index()->after('device_uid');
            $table->string('request_id', 64)->nullable()->index()->after('session_hash');
            $table->string('http_method', 12)->nullable()->after('request_id');
            $table->string('endpoint', 255)->nullable()->after('http_method');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_device_id');
            $table->dropColumn([
                'role',
                'device_uid',
                'session_hash',
                'request_id',
                'http_method',
                'endpoint',
            ]);
        });

        Schema::dropIfExists('security_policies');
        Schema::dropIfExists('security_alerts');
        Schema::dropIfExists('device_sessions');
        Schema::dropIfExists('user_devices');
    }
};
