<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DeviceSession;
use App\Models\SecurityPolicy;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DeviceSecurityService
{
    /**
     * Resolve or register the server-bound device record and track the active session.
     *
     * IMPORTANT SECURITY NOTE:
     * - A cookie-bound token ('session_bound') identifies a recurring browser profile
     *   issued by the server, NOT proof that hardware is school-managed.
     * - Managed/Compliant status ('is_managed' = true, 'compliance_status' = 'COMPLIANT')
     *   is ONLY granted via cryptographically signed Identity Gateway attestation
     *   (e.g. Microsoft Entra ID Conditional Access / mTLS proxy) or explicit Admin provisioning.
     */
    public function resolveOrRegisterDevice(Request $request, User $user): UserDevice
    {
        $cookieName = (string) config('security.device_cookie_name', 'cbt_device_token');
        $rawCookieToken = $request->cookie($cookieName);
        if (! is_string($rawCookieToken) || strlen($rawCookieToken) < 32) {
            // Within the same request lifecycle (e.g. right after login), reuse transient attribute if present
            $rawCookieToken = $request->attributes->get('_issued_device_token');
        }

        $gatewayAttestation = $this->verifyIdentityGatewayAttestation($request);
        [$platform, $browser] = $this->parseUserAgentDisplayInfo((string) $request->userAgent());
        $defaultName = trim("{$platform} - {$browser}", ' -') ?: 'Browser Perangkat';

        $device = null;

        // 1. Prefer verified external managed device ID when attested by Identity Gateway
        if ($gatewayAttestation !== null) {
            $device = UserDevice::where('user_id', $user->id)
                ->where('external_device_id', $gatewayAttestation['external_device_id'])
                ->first();
        }

        // 2. Otherwise match by SHA-256 hash of server-issued HttpOnly device token
        if (! $device && is_string($rawCookieToken) && strlen($rawCookieToken) >= 32) {
            $tokenHash = hash('sha256', $rawCookieToken);
            $device = UserDevice::where('user_id', $user->id)
                ->where('token_hash', $tokenHash)
                ->first();
        }

        if (! $device) {
            $newRawToken = Str::random(64);
            $request->attributes->set('_issued_device_token', $newRawToken);

            $isGatewayCompliant = $gatewayAttestation !== null && $gatewayAttestation['is_compliant'];
            $autoApprove = $user->hasRole('super_admin') || $isGatewayCompliant;

            $device = UserDevice::create([
                'user_id' => $user->id,
                'device_uid' => 'DEV-' . strtoupper(Str::random(12)),
                'token_hash' => hash('sha256', $newRawToken),
                'device_name' => $gatewayAttestation
                    ? "Managed ({$gatewayAttestation['external_device_id']}) - {$defaultName}"
                    : $defaultName,
                'platform' => $platform,
                'browser' => $browser,
                'trust_source' => $gatewayAttestation ? 'identity_gateway' : 'session_bound',
                'external_device_id' => $gatewayAttestation['external_device_id'] ?? null,
                'approval_status' => $autoApprove ? 'APPROVED' : 'PENDING',
                'compliance_status' => $gatewayAttestation
                    ? ($isGatewayCompliant ? 'COMPLIANT' : 'NON_COMPLIANT')
                    : 'UNVERIFIED',
                'is_managed' => $gatewayAttestation !== null,
                'approved_at' => $autoApprove ? now() : null,
                'last_ip' => $request->ip(),
                'last_user_agent' => $request->userAgent(),
                'last_seen_at' => now(),
            ]);

            Cookie::queue(cookie(
                name: $cookieName,
                value: $newRawToken,
                minutes: ((int) config('security.device_cookie_days', 365)) * 1440,
                path: '/',
                domain: config('session.domain'),
                secure: $request->isSecure() || (bool) config('session.secure'),
                httpOnly: true,
                raw: false,
                sameSite: config('session.same_site', 'lax')
            ));

            $request->attributes->set('current_device', $device);

            AuditLog::record(
                'device.registered',
                $device,
                null,
                [
                    'device_uid' => $device->device_uid,
                    'trust_source' => $device->trust_source,
                    'approval_status' => $device->approval_status,
                    'compliance_status' => $device->compliance_status,
                ],
                'success',
                'Perangkat baru terdeteksi pada sesi pengguna',
                $user->id
            );
        } else {
            $updates = [
                'last_ip' => $request->ip(),
                'last_user_agent' => $request->userAgent(),
                'last_seen_at' => now(),
            ];

            if ($gatewayAttestation !== null) {
                $updates['trust_source'] = 'identity_gateway';
                $updates['external_device_id'] = $gatewayAttestation['external_device_id'];
                $updates['is_managed'] = true;
                $updates['compliance_status'] = $gatewayAttestation['is_compliant'] ? 'COMPLIANT' : 'NON_COMPLIANT';
                if ($gatewayAttestation['is_compliant'] && $device->approval_status === 'PENDING') {
                    $updates['approval_status'] = 'APPROVED';
                    $updates['approved_at'] = now();
                }
            }

            $device->update($updates);
        }

        // Track active session bound to this device
        $this->syncDeviceSession($request, $user, $device);

        return $device;
    }

    /**
     * Track or update the authenticated session record (hashed session ID only).
     */
    public function syncDeviceSession(Request $request, User $user, UserDevice $device): ?DeviceSession
    {
        if (! $request->hasSession()) {
            return null;
        }

        $sid = $request->session()->getId();
        if (! $sid) {
            return null;
        }

        $sessionHash = hash('sha256', $sid);
        $existing = DeviceSession::where('session_id_hash', $sessionHash)->first();

        if ($existing) {
            $existing->update([
                'user_id' => $user->id,
                'user_device_id' => $device->id,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'last_active_at' => now(),
            ]);

            return $existing;
        }

        return DeviceSession::create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'session_id_hash' => $sessionHash,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'started_at' => now(),
            'last_active_at' => now(),
        ]);
    }

    /**
     * Check whether the current session ID has been explicitly revoked.
     */
    public function isCurrentSessionRevoked(Request $request): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        $sid = $request->session()->getId();
        if (! $sid) {
            return false;
        }

        return DeviceSession::where('session_id_hash', hash('sha256', $sid))
            ->whereNotNull('revoked_at')
            ->exists();
    }

    /**
     * Evaluate server-side device access policy.
     *
     * @return 'ALLOW'|'DENY_BLOCKED'|'HOLD_PENDING_APPROVAL'|'DENY_NON_COMPLIANT'
     */
    public function evaluateAccessPolicy(User $user, UserDevice $device): string
    {
        if ($device->isBlocked()) {
            return 'DENY_BLOCKED';
        }

        // Super Admin always retains emergency access unless their specific device was explicitly BLOCKED
        if ($user->hasRole('super_admin')) {
            return 'ALLOW';
        }

        $policy = (string) SecurityPolicy::getValue(
            'device_policy',
            (string) config('security.device_policy', 'audit')
        );

        if ($policy === 'managed_compliant_only') {
            return $device->isCompliant() ? 'ALLOW' : 'DENY_NON_COMPLIANT';
        }

        if ($policy === 'registered_only') {
            return $device->isApproved() ? 'ALLOW' : 'HOLD_PENDING_APPROVAL';
        }

        return 'ALLOW';
    }

    /**
     * Approve a registered device.
     */
    public function approveDevice(UserDevice $device, User $actor, bool $markManagedCompliant = false): void
    {
        $old = $device->only(['approval_status', 'compliance_status', 'is_managed']);

        $updates = [
            'approval_status' => 'APPROVED',
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'revoked_by' => null,
            'revoked_at' => null,
            'revoke_reason' => null,
        ];

        if ($markManagedCompliant) {
            $updates['is_managed'] = true;
            $updates['compliance_status'] = 'COMPLIANT';
            $updates['trust_source'] = 'admin_provisioned';
        }

        $device->update($updates);

        AuditLog::record(
            'device.approved',
            $device,
            $old,
            $device->only(['approval_status', 'compliance_status', 'is_managed', 'trust_source']),
            'success',
            'Perangkat disetujui oleh Administrator'
        );
    }

    /**
     * Block/revoke a device and immediately invalidate all its tracked sessions.
     */
    public function blockDevice(UserDevice $device, User $actor, string $reason): void
    {
        $old = $device->only(['approval_status', 'revoked_at', 'revoke_reason']);

        DB::transaction(function () use ($device, $actor, $reason) {
            $device->update([
                'approval_status' => 'BLOCKED',
                'revoked_by' => $actor->id,
                'revoked_at' => now(),
                'revoke_reason' => $reason,
            ]);

            DeviceSession::where('user_device_id', $device->id)
                ->whereNull('revoked_at')
                ->update([
                    'revoked_at' => now(),
                    'revoked_by' => $actor->id,
                    'revoke_reason' => 'Perangkat diblokir: ' . $reason,
                ]);
        });

        AuditLog::record(
            'device.blocked',
            $device,
            $old,
            ['approval_status' => 'BLOCKED', 'revoke_reason' => $reason],
            'success',
            $reason
        );
    }

    /**
     * Revoke an individual session so it cannot be reused.
     */
    public function revokeSession(DeviceSession $session, User $actor, string $reason = 'Dicabut oleh Administrator'): void
    {
        $session->update([
            'revoked_at' => now(),
            'revoked_by' => $actor->id,
            'revoke_reason' => $reason,
        ]);

        AuditLog::record(
            'device_session.revoked',
            $session,
            null,
            ['user_id' => $session->user_id, 'user_device_id' => $session->user_device_id, 'reason' => $reason],
            'success',
            $reason
        );
    }

    /**
     * Verify HMAC-signed Identity Gateway headers (e.g. Microsoft Entra Application Proxy /
     * Cloudflare Access / Nginx mTLS gateway). Never trusts unsigned client headers.
     *
     * @return array{external_device_id: string, is_compliant: bool, tenant_id: string}|null
     */
    public function verifyIdentityGatewayAttestation(Request $request): ?array
    {
        if (! config('security.identity_gateway.enabled')) {
            return null;
        }

        $secret = (string) config('security.identity_gateway.shared_secret', '');
        if (strlen($secret) < 16) {
            return null;
        }

        $deviceIdHeader = (string) config('security.identity_gateway.device_id_header', 'X-Managed-Device-Id');
        $compliantHeader = (string) config('security.identity_gateway.compliant_header', 'X-Entra-Device-Compliant');
        $tenantHeader = (string) config('security.identity_gateway.tenant_id_header', 'X-Entra-Tenant-Id');
        $sigHeader = (string) config('security.identity_gateway.signature_header', 'X-Gateway-Signature');

        $externalDeviceId = trim((string) $request->header($deviceIdHeader, ''));
        $compliantRaw = strtolower(trim((string) $request->header($compliantHeader, '')));
        $tenantId = trim((string) $request->header($tenantHeader, ''));
        $providedSig = trim((string) $request->header($sigHeader, ''));

        if ($externalDeviceId === '' || $providedSig === '') {
            return null;
        }

        $allowedTenant = trim((string) config('security.identity_gateway.allowed_entra_tenant_id', ''));
        if ($allowedTenant !== '' && ! hash_equals($allowedTenant, $tenantId)) {
            return null;
        }

        $canonicalPayload = "{$externalDeviceId}|{$compliantRaw}|{$tenantId}";
        $expectedSig = hash_hmac('sha256', $canonicalPayload, $secret);

        if (! hash_equals($expectedSig, $providedSig)) {
            return null;
        }

        return [
            'external_device_id' => $externalDeviceId,
            'is_compliant' => in_array($compliantRaw, ['1', 'true', 'compliant', 'yes'], true),
            'tenant_id' => $tenantId,
        ];
    }

    /**
     * Extract human-readable OS and Browser labels for display ONLY (never used for authz).
     *
     * @return array{0: string, 1: string}
     */
    private function parseUserAgentDisplayInfo(string $ua): array
    {
        $platform = match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone'), str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Mac OS X') => 'macOS',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Unknown OS',
        };

        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Safari/') && ! str_contains($ua, 'Chrome/') => 'Safari',
            default => 'HTTP Client',
        };

        return [$platform, $browser];
    }
}
