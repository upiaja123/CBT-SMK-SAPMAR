<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DeviceSession;
use App\Models\SecurityAlert;
use App\Models\SecurityPolicy;
use App\Models\UserDevice;
use App\Services\DeviceSecurityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SecurityDashboardController extends Controller
{
    public function __construct(
        private readonly DeviceSecurityService $deviceService
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->hasRole('super_admin'), 403, 'Akses khusus Super Admin.');

        $deviceQuery = UserDevice::with(['user.roles', 'approver', 'revoker'])->latest('last_seen_at');

        if ($request->filled('device_status')) {
            $deviceQuery->where('approval_status', (string) $request->device_status);
        }

        if ($request->filled('device_search')) {
            $escaped = addcslashes(trim((string) $request->device_search), '%_\\');
            $deviceQuery->where(function ($q) use ($escaped) {
                $q->where('device_uid', 'like', "%{$escaped}%")
                    ->orWhere('device_name', 'like', "%{$escaped}%")
                    ->orWhere('external_device_id', 'like', "%{$escaped}%")
                    ->orWhereHas('user', function ($uq) use ($escaped) {
                        $uq->where('name', 'like', "%{$escaped}%")
                            ->orWhere('username', 'like', "%{$escaped}%");
                    });
            });
        }

        $devices = $deviceQuery->paginate(15, ['*'], 'devices_page')->withQueryString();

        $verificationRequests = UserDevice::with('user.roles')
            ->where('approval_status', 'PENDING')
            ->whereNotNull('verification_requested_at')
            ->latest('verification_requested_at')
            ->limit(25)
            ->get();

        $activeSessions = DeviceSession::with(['user.roles', 'device'])
            ->whereNull('revoked_at')
            ->latest('last_active_at')
            ->limit(30)
            ->get();

        $deviceHistory = DeviceSession::with(['user.roles', 'device', 'revoker'])
            ->latest('started_at')
            ->limit(30)
            ->get();

        $alerts = SecurityAlert::with(['user', 'device', 'resolver'])
            ->orderByRaw("CASE status WHEN 'OPEN' THEN 1 WHEN 'ACKNOWLEDGED' THEN 2 ELSE 3 END")
            ->latest()
            ->paginate(15, ['*'], 'alerts_page')
            ->withQueryString();

        $loginHistory = AuditLog::with(['user', 'device'])
            ->whereIn('action', ['auth.login', 'auth.login_google', 'auth.logout', 'auth.revoked_session_rejected'])
            ->latest()
            ->limit(25)
            ->get();

        $recentDataChanges = AuditLog::with(['user', 'device'])
            ->whereNotIn('action', ['auth.login', 'auth.login_google', 'auth.logout', 'device.registered'])
            ->latest()
            ->limit(25)
            ->get();

        $metrics = [
            'total_devices' => UserDevice::count(),
            'approved_devices' => UserDevice::where('approval_status', 'APPROVED')->count(),
            'pending_devices' => UserDevice::where('approval_status', 'PENDING')->count(),
            'blocked_devices' => UserDevice::where('approval_status', 'BLOCKED')->count(),
            'verification_requests' => UserDevice::where('approval_status', 'PENDING')->whereNotNull('verification_requested_at')->count(),
            'active_sessions' => DeviceSession::whereNull('revoked_at')->count(),
            'open_alerts' => SecurityAlert::where('status', 'OPEN')->count(),
        ];

        $currentPolicy = (string) SecurityPolicy::getValue(
            'device_policy',
            (string) config('security.device_policy', 'audit')
        );

        $gatewayEnabled = (bool) config('security.identity_gateway.enabled', false);

        return view('security.dashboard', compact(
            'devices',
            'verificationRequests',
            'activeSessions',
            'deviceHistory',
            'alerts',
            'loginHistory',
            'recentDataChanges',
            'metrics',
            'currentPolicy',
            'gatewayEnabled'
        ));
    }

    public function updatePolicy(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);

        $validated = $request->validate([
            'device_policy' => ['required', 'in:audit,registered_only,managed_compliant_only'],
        ]);

        $oldPolicy = (string) SecurityPolicy::getValue('device_policy', (string) config('security.device_policy', 'audit'));
        SecurityPolicy::setValue('device_policy', $validated['device_policy'], $request->user()->id);

        AuditLog::record(
            'security.device_policy_updated',
            null,
            ['device_policy' => $oldPolicy],
            ['device_policy' => $validated['device_policy']],
            'success',
            'Kebijakan kontrol perangkat diperbarui'
        );

        return back()->with('success', 'Kebijakan kontrol akses perangkat berhasil diperbarui.');
    }

    public function approveDevice(Request $request, UserDevice $device): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);

        $validated = $request->validate([
            'mark_managed' => ['nullable', 'boolean'],
            'device_name' => ['nullable', 'string', 'max:150'],
        ]);

        if (! empty($validated['device_name'])) {
            $device->update(['device_name' => $validated['device_name']]);
        }

        $this->deviceService->approveDevice(
            $device,
            $request->user(),
            (bool) ($validated['mark_managed'] ?? false)
        );

        return back()->with('success', "Perangkat {$device->device_uid} berhasil disetujui.");
    }

    public function blockDevice(Request $request, UserDevice $device): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        // Prevent super_admin from accidentally blocking the exact device they are currently using
        $currentDevice = $request->attributes->get('current_device');
        if ($currentDevice && $currentDevice->id === $device->id) {
            return back()->with('error', 'Anda tidak dapat memblokir perangkat yang sedang Anda gunakan saat ini.');
        }

        $this->deviceService->blockDevice($device, $request->user(), $validated['reason']);

        return back()->with('success', "Perangkat {$device->device_uid} telah diblokir dan seluruh sesi aktifnya dicabut.");
    }

    public function revokeSession(Request $request, DeviceSession $session): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);

        $reason = trim((string) $request->input('reason', 'Dicabut paksa melalui Security Dashboard'));
        $this->deviceService->revokeSession($session, $request->user(), $reason ?: 'Dicabut oleh Administrator');

        return back()->with('success', 'Sesi pengguna berhasil dicabut dan tidak dapat digunakan kembali.');
    }

    public function updateAlertStatus(Request $request, SecurityAlert $alert): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);

        $validated = $request->validate([
            'status' => ['required', 'in:ACKNOWLEDGED,RESOLVED'],
            'resolution_note' => ['nullable', 'string', 'max:500'],
        ]);

        $oldStatus = $alert->status;
        $alert->update([
            'status' => $validated['status'],
            'resolved_by' => $request->user()->id,
            'resolved_at' => now(),
            'resolution_note' => $validated['resolution_note'] ?? null,
        ]);

        AuditLog::record(
            'security.alert_status_updated',
            $alert,
            ['status' => $oldStatus],
            ['status' => $validated['status'], 'resolution_note' => $validated['resolution_note'] ?? null],
            'success',
            'Pembaruan status peringatan keamanan'
        );

        return back()->with('success', 'Status peringatan keamanan berhasil diperbarui.');
    }

    public function pendingDeviceNotice(Request $request): View|RedirectResponse
    {
        /** @var UserDevice|null $device */
        $device = $request->attributes->get('current_device');
        if (! $device) {
            $device = $this->deviceService->resolveOrRegisterDevice($request, $request->user());
        }

        $decision = $this->deviceService->evaluateAccessPolicy($request->user(), $device);
        if ($decision === 'ALLOW') {
            return redirect()->route('dashboard');
        }

        return view('security.device_pending', [
            'device' => $device,
            'decision' => $decision,
        ]);
    }

    public function requestDeviceVerification(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'verification_note' => ['required', 'string', 'max:500'],
        ]);

        /** @var UserDevice|null $device */
        $device = $request->attributes->get('current_device');
        if (! $device) {
            $device = $this->deviceService->resolveOrRegisterDevice($request, $request->user());
        }

        $device->update([
            'verification_requested_at' => now(),
            'verification_note' => $validated['verification_note'],
        ]);

        AuditLog::record(
            'device.verification_requested',
            $device,
            null,
            ['device_uid' => $device->device_uid, 'note' => $validated['verification_note']],
            'success',
            'Pengguna mengajukan verifikasi perangkat'
        );

        return back()->with('success', 'Permintaan verifikasi perangkat telah dikirim ke Administrator.');
    }
}
