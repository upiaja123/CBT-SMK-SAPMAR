<?php

namespace App\Providers;

use App\Services\SecurityMonitorService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Implicitly grant 'super_admin' role all permissions
        Gate::before(function ($user, $ability) {
            return $user->hasRole('super_admin') ? true : null;
        });

        Gate::define('viewLogViewer', function ($user = null) {
            return $user && $user->hasRole('super_admin');
        });

        $this->configureSecurityRateLimiters();
    }

    /**
     * Configure user + session scoped rate limiters with security alert telemetry.
     */
    private function configureSecurityRateLimiters(): void
    {
        $keyResolver = function (Request $request): string {
            $userPart = $request->user()?->id ? 'u:' . $request->user()->id : 'ip:' . $request->ip();
            $sessionPart = ($request->hasSession() && $request->session()->getId())
                ? substr(hash('sha256', $request->session()->getId()), 0, 16)
                : $request->ip();

            return "{$userPart}|{$sessionPart}";
        };

        $buildLimiter = function (string $name, int $perMinute) use ($keyResolver): void {
            RateLimiter::for($name, function (Request $request) use ($name, $perMinute, $keyResolver) {
                $responseCallback = function (Request $req, array $headers) use ($name) {
                    app(SecurityMonitorService::class)->recordRateLimitExceeded($req, $name);

                    if ($req->expectsJson()) {
                        return response()->json([
                            'message' => 'Terlalu banyak permintaan dalam waktu singkat. Silakan tunggu beberapa saat sebelum mencoba lagi.',
                        ], 429, $headers);
                    }

                    abort(429, 'Terlalu banyak permintaan dalam waktu singkat.');
                };

                $userKey = $request->user()?->id
                    ? "u:{$name}:{$request->user()->id}"
                    : "ip:{$name}:{$request->ip()}";
                $sessionScopedKey = "{$name}:" . $keyResolver($request);

                return [
                    Limit::perMinute($perMinute)->by($userKey)->response($responseCallback),
                    Limit::perMinute($perMinute)->by($sessionScopedKey)->response($responseCallback),
                ];
            });
        };

        $buildLimiter('question-mutation', (int) config('security.rate_limits.question_mutation_per_minute', 15));
        $buildLimiter('bulk-operation', (int) config('security.rate_limits.bulk_operation_per_minute', 5));
        $buildLimiter('data-export', (int) config('security.rate_limits.export_per_minute', 10));
        $buildLimiter('student-search', (int) config('security.rate_limits.student_search_per_minute', 30));
        $buildLimiter('general-write', (int) config('security.rate_limits.general_write_per_minute', 60));
        $buildLimiter('exam-autosave', (int) config('security.rate_limits.exam_autosave_per_minute', 180));
        $buildLimiter('exam-heartbeat', (int) config('security.rate_limits.exam_heartbeat_per_minute', 30));
    }
}
