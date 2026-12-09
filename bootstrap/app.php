<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        channels: __DIR__ . '/../routes/channels.php',
        health: '/up',
    )
    ->withSchedule(function (\Illuminate\Console\Scheduling\Schedule $schedule) {
        $schedule->command('exam:auto-submit')->everyMinute()->withoutOverlapping();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $trustedProxies = env('TRUSTED_PROXIES');
        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $middleware->trustProxies(
                at: trim($trustedProxies) === '*'
                    ? '*'
                    : array_map('trim', explode(',', $trustedProxies))
            );
        }

        $middleware->web(append: [
            \App\Http\Middleware\EnsureUserIsActive::class,
            \App\Http\Middleware\AssignRequestIdAndDeviceContext::class,
            \App\Http\Middleware\SetSecurityHeaders::class,
        ]);

        $middleware->alias([
            'not.superadmin' => \App\Http\Middleware\DenySuperAdmin::class,
            'deny.role' => \App\Http\Middleware\DenyRole::class,
            'step.up' => \App\Http\Middleware\EnsureStepUpConfirmed::class,
        ]);

        $middleware->preventRequestsDuringMaintenance(except: [
            '/',
            'login',
            'logout',
            'auth/google*',
            'system*',
            'log-viewer*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn(Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
