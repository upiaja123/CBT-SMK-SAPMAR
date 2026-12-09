<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Services\DeviceSecurityService;
use App\Services\SecurityMonitorService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AssignRequestIdAndDeviceContext
{
    public function __construct(
        private readonly DeviceSecurityService $deviceService,
        private readonly SecurityMonitorService $monitorService
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) Str::uuid();
        $request->attributes->set('request_id', $requestId);

        if (Auth::guard('web')->check() && \Illuminate\Support\Facades\Schema::hasTable('user_devices') && \Illuminate\Support\Facades\Schema::hasTable('device_sessions')) {
            $user = Auth::guard('web')->user();

            // 1. Immediately terminate sessions that were revoked on the server
            if ($this->deviceService->isCurrentSessionRevoked($request)) {
                AuditLog::record('auth.revoked_session_rejected', $user, null, null, 'denied', 'Sesi telah dicabut');
                $this->terminateSession($request);

                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => 'Sesi Anda telah dicabut oleh Administrator. Silakan masuk kembali.',
                    ], 403)->header('X-Request-Id', $requestId);
                }

                return redirect()->route('login')
                    ->withErrors(['login' => 'Sesi Anda telah dicabut oleh Administrator.'])
                    ->header('X-Request-Id', $requestId);
            }

            // 2. Resolve or register the server-bound device and evaluate access policy
            $device = $this->deviceService->resolveOrRegisterDevice($request, $user);
            $request->attributes->set('current_device', $device);

            $decision = $this->deviceService->evaluateAccessPolicy($user, $device);

            if ($decision === 'DENY_BLOCKED') {
                $this->monitorService->recordBlockedDeviceAttempt($request, $user, $device);
                $this->terminateSession($request);

                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => 'Perangkat ini telah diblokir oleh Administrator.',
                    ], 403)->header('X-Request-Id', $requestId);
                }

                return redirect()->route('login')
                    ->withErrors(['login' => 'Akses ditolak: Perangkat ini telah diblokir oleh Administrator.'])
                    ->header('X-Request-Id', $requestId);
            }

            if (in_array($decision, ['HOLD_PENDING_APPROVAL', 'DENY_NON_COMPLIANT'], true)) {
                $allowedPendingRoutes = [
                    'security.device.pending',
                    'security.device.request-verification',
                    'logout',
                ];

                if (! $request->routeIs($allowedPendingRoutes)) {
                    if ($request->expectsJson()) {
                        return response()->json([
                            'message' => $decision === 'DENY_NON_COMPLIANT'
                                ? 'Akses memerlukan perangkat sekolah terkelola (Managed & Compliant).'
                                : 'Perangkat Anda belum disetujui oleh Administrator.',
                            'device_uid' => $device->device_uid,
                            'policy_decision' => $decision,
                        ], 403)->header('X-Request-Id', $requestId);
                    }

                    return redirect()->route('security.device.pending')
                        ->header('X-Request-Id', $requestId);
                }
            }
        }

        /** @var Response $response */
        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);

        $this->monitorService->inspectRequest($request, $response);

        return $response;
    }

    private function terminateSession(Request $request): void
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }
}
