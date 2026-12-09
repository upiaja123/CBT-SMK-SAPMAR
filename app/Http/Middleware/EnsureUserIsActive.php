<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Terminate active sessions immediately if a user account becomes inactive or suspended.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('web')->check() && ! Auth::guard('web')->user()->isActive()) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Akun Anda belum aktif atau sedang ditangguhkan.',
                ], 403);
            }

            return redirect()->route('login')->withErrors([
                'login' => 'Akun Anda belum aktif atau sedang ditangguhkan oleh Administrator.',
            ]);
        }

        return $next($request);
    }
}
