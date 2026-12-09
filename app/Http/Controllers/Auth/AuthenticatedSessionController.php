<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        $classes = \App\Models\SchoolClass::where('is_active', true)->get();
        return view('auth.login', compact('classes'));
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $user = Auth::user();

        // Check if system is in maintenance mode and user is not super_admin
        if (app()->isDownForMaintenance() && !$user->hasRole('super_admin')) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            
            return redirect()->route('login')->withErrors([
                'login' => 'Sistem sedang dalam mode perbaikan (Maintenance). Hanya administrator yang dapat masuk saat ini.',
            ]);
        }

        // Single Active Session Enforcement: block login if another active session exists for this account
        $lifetimeMinutes = max(1, (int) config('session.lifetime', 120));
        $cutoff = now()->subMinutes($lifetimeMinutes);
        $currentSid = $request->hasSession() ? $request->session()->getId() : '';
        $currentSidHash = $currentSid !== '' ? hash('sha256', $currentSid) : '';

        $hasActiveDeviceSession = \Illuminate\Support\Facades\Schema::hasTable('device_sessions')
            && \App\Models\DeviceSession::where('user_id', $user->id)
                ->whereNull('revoked_at')
                ->where('last_active_at', '>=', $cutoff)
                ->when($currentSidHash !== '', fn ($q) => $q->where('session_id_hash', '!=', $currentSidHash))
                ->exists();

        $hasActiveDbSession = config('session.driver') === 'database'
            && \Illuminate\Support\Facades\DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->where('last_activity', '>=', $cutoff->timestamp)
                ->when($currentSid !== '', fn ($q) => $q->where('id', '!=', $currentSid))
                ->exists();

        if ($hasActiveDeviceSession || $hasActiveDbSession) {
            \App\Models\AuditLog::record(
                'auth.concurrent_login_blocked',
                $user,
                null,
                ['ip' => $request->ip()],
                'blocked',
                'Percobaan login ditolak karena akun masih aktif pada sesi lain'
            );

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw \Illuminate\Validation\ValidationException::withMessages([
                'login' => 'Akun ini sedang digunakan di perangkat atau browser lain. Silakan keluar (logout) dari sesi sebelumnya terlebih dahulu.',
            ]);
        }

        $request->session()->regenerate();

        // Register/resolve device context before recording login audit (only if device tables exist)
        if (\Illuminate\Support\Facades\Schema::hasTable('user_devices')) {
            $device = app(\App\Services\DeviceSecurityService::class)->resolveOrRegisterDevice($request, $user);
            $request->attributes->set('current_device', $device);
        }

        // Record login audit & update last_login metadata
        $user->update([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);

        \App\Models\AuditLog::record('auth.login', $user);

        $response = redirect()->intended(route('dashboard', absolute: false));

        // If system is down, we know the user is super_admin (others were blocked above).
        // Attach the bypass cookie so they don't get 503 on other pages.
        if (app()->isDownForMaintenance()) {
            $data = app()->maintenanceMode()->data();
            if (isset($data['secret'])) {
                $response->withCookie(\Illuminate\Foundation\Http\MaintenanceModeBypassCookie::create($data['secret']));
            }
        }

        return $response;
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $user = Auth::user();

        // Record logout audit & mark device session closed before session is invalidated
        if ($user) {
            if ($request->hasSession() && $request->session()->getId()) {
                $sid = $request->session()->getId();
                if (\Illuminate\Support\Facades\Schema::hasTable('device_sessions')) {
                    \App\Models\DeviceSession::where('session_id_hash', hash('sha256', $sid))
                        ->whereNull('revoked_at')
                        ->update([
                            'revoked_at' => now(),
                            'revoked_by' => $user->id,
                            'revoke_reason' => 'Pengguna melakukan logout',
                        ]);
                }

                if (config('session.driver') === 'database') {
                    \Illuminate\Support\Facades\DB::table(config('session.table', 'sessions'))
                        ->where('id', $sid)
                        ->delete();
                }
            }
            \App\Models\AuditLog::record('auth.logout', $user);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
