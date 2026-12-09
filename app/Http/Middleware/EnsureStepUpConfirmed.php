<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class EnsureStepUpConfirmed
{
    /**
     * Require recent password confirmation (or inline current_password) for high-impact
     * operations so automated browser agents piggybacking on an open session cannot
     * execute destructive, bulk, publishing, or data-exfiltration actions.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            abort(401);
        }

        $timeout = (int) config('security.step_up_timeout', 900);

        // Option 1: Inline current_password supplied directly in the request payload
        if ($request->filled('current_password') && Hash::check((string) $request->input('current_password'), $user->password)) {
            if ($request->hasSession()) {
                $request->session()->put('auth.password_confirmed_at', time());
            }

            return $next($request);
        }

        // Option 2: Recent session password confirmation within step_up_timeout
        $confirmedAt = $request->hasSession()
            ? (int) $request->session()->get('auth.password_confirmed_at', 0)
            : 0;

        if ($confirmedAt > 0 && (time() - $confirmedAt) <= $timeout) {
            return $next($request);
        }

        AuditLog::record(
            'security.step_up_required',
            null,
            null,
            ['route' => $request->route()?->getName(), 'method' => $request->method()],
            'challenged',
            'Konfirmasi ulang kata sandi diperlukan untuk tindakan sensitif'
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Konfirmasi kata sandi diperlukan untuk menjalankan tindakan sensitif ini.',
                'require_password_confirm' => true,
                'confirm_url' => route('password.confirm'),
            ], 423);
        }

        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        } else {
            $request->session()->put('url.intended', url()->previous() ?: route('dashboard'));
        }

        return redirect()->route('password.confirm')
            ->with('warning', 'Demi keamanan, silakan konfirmasi kata sandi Anda terlebih dahulu sebelum melanjutkan tindakan sensitif tersebut.');
    }
}
