<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\SecurityAlert;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class SecurityMonitorService
{
    /**
     * Inspect authenticated requests for abnormal volume, rapid automation loops,
     * and bulk data extraction WITHOUT blocking legitimate users on a single weak signal
     * and WITHOUT relying on User-Agent or fake AI detection heuristics.
     */
    public function inspectRequest(Request $request, Response $response): void
    {
        $user = $request->user();
        if (! $user) {
            return;
        }

        $routeName = (string) ($request->route()?->getName() ?? '');
        $statusCode = $response->getStatusCode();

        // Do not interfere with student exam autosave / heartbeat / integrity telemetry
        if (str_starts_with($routeName, 'exams.attempts.')) {
            return;
        }

        $sessionKey = $this->actorWindowKey($request, $user);

        // 1. Monitor Question Bank & Question Mutations (Primary target of browser form automation)
        if (in_array($routeName, ['questions.store', 'questions.update'], true) && $statusCode < 400) {
            $this->monitorQuestionMutationPattern($request, $user, $sessionKey, $routeName);
        }

        // 2. Monitor Bulk Data Extraction / Enumeration (Exports, Printables, Student Search)
        if (
            (str_starts_with($routeName, 'exports.') || str_starts_with($routeName, 'prints.')) &&
            $statusCode < 400
        ) {
            $count5m = $this->recordSlidingTimestamp("sec:exports:{$sessionKey}", 300);
            $threshold = (int) config('security.anomaly_thresholds.exports_5min', 5);
            if ($count5m >= $threshold) {
                $this->raiseAlertOnce(
                    dedupKey: "alert:exports:{$user->id}",
                    ttlSeconds: 300,
                    request: $request,
                    user: $user,
                    alertType: 'BULK_DATA_ACCESS',
                    severity: 'medium',
                    title: 'Pengunduhan laporan/ekspor berulang dalam waktu singkat',
                    description: "Pengguna mengunduh {$count5m} berkas ekspor/cetak dalam rentang 5 menit.",
                    evidence: [
                        'observed_exports_5m' => $count5m,
                        'threshold_5m' => $threshold,
                        'route' => $routeName,
                    ]
                );
            }
        }

        if ($routeName === 'api.students.search' && $statusCode < 400) {
            $searchCount5m = $this->recordSlidingTimestamp("sec:student_search:{$sessionKey}", 300);
            $threshold = (int) config('security.anomaly_thresholds.student_searches_5min', 25);
            if ($searchCount5m >= $threshold) {
                $this->raiseAlertOnce(
                    dedupKey: "alert:student_search:{$user->id}",
                    ttlSeconds: 300,
                    request: $request,
                    user: $user,
                    alertType: 'BULK_STUDENT_ENUMERATION',
                    severity: 'medium',
                    title: 'Pencarian data siswa berfrekuensi tinggi',
                    description: "Terdeteksi {$searchCount5m} kueri pencarian siswa dalam 5 menit dari satu sesi.",
                    evidence: [
                        'observed_searches_5m' => $searchCount5m,
                        'threshold_5m' => $threshold,
                    ]
                );
            }
        }

        // 3. Monitor General State-Changing Request Bursts & Repeated Identical Mutations
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $writeBurst1m = $this->recordSlidingTimestamp("sec:writes_1m:{$sessionKey}", 60);
            $burstThreshold = (int) config('security.anomaly_thresholds.write_burst_1min', 35);

            if ($writeBurst1m >= $burstThreshold) {
                $this->raiseAlertOnce(
                    dedupKey: "alert:write_burst:{$user->id}",
                    ttlSeconds: 180,
                    request: $request,
                    user: $user,
                    alertType: 'WRITE_REQUEST_BURST',
                    severity: 'high',
                    title: 'Lonjakan transaksi perubahan data tidak wajar',
                    description: "Terdeteksi {$writeBurst1m} permintaan tulis (POST/PUT/DELETE) dalam 60 detik.",
                    evidence: [
                        'observed_writes_60s' => $writeBurst1m,
                        'threshold_60s' => $burstThreshold,
                        'last_route' => $routeName ?: $request->path(),
                    ]
                );
            }

            $endpointSig = md5($request->method() . '|' . $request->path());
            $sameEndpoint30s = $this->recordSlidingTimestamp("sec:same_ep:{$sessionKey}:{$endpointSig}", 30);
            $sameEpThreshold = (int) config('security.anomaly_thresholds.identical_endpoint_writes_30s', 6);

            if ($sameEndpoint30s >= $sameEpThreshold) {
                $this->raiseAlertOnce(
                    dedupKey: "alert:same_ep:{$user->id}:{$endpointSig}",
                    ttlSeconds: 180,
                    request: $request,
                    user: $user,
                    alertType: 'REPEATED_TRANSACTION',
                    severity: 'medium',
                    title: 'Pengulangan transaksi identik secara cepat',
                    description: "Endpoint tulis yang sama dipanggil {$sameEndpoint30s} kali dalam 30 detik.",
                    evidence: [
                        'observed_30s' => $sameEndpoint30s,
                        'threshold_30s' => $sameEpThreshold,
                        'method' => $request->method(),
                        'path' => '/' . ltrim($request->path(), '/'),
                    ]
                );
            }
        }
    }

    /**
     * Multi-signal detection for rapid question creation/modification (e.g. automated form agents).
     * Evaluates 2-minute volume, 10-minute volume, AND inter-submission cadence.
     */
    private function monitorQuestionMutationPattern(
        Request $request,
        User $user,
        string $sessionKey,
        string $routeName
    ): void {
        $nowMs = (int) round(microtime(true) * 1000);
        $historyKey = "sec:q_mutations:{$sessionKey}";
        /** @var array<int, int> $timestampsMs */
        $timestampsMs = Cache::get($historyKey, []);
        $cutoff10m = $nowMs - (600 * 1000);
        $timestampsMs = array_values(array_filter($timestampsMs, fn ($t) => $t >= $cutoff10m));
        $timestampsMs[] = $nowMs;
        Cache::put($historyKey, $timestampsMs, 660);

        $cutoff2m = $nowMs - (120 * 1000);
        $recent2m = array_values(array_filter($timestampsMs, fn ($t) => $t >= $cutoff2m));

        $count2m = count($recent2m);
        $count10m = count($timestampsMs);

        $intervalsMs = [];
        for ($i = 1; $i < count($recent2m); $i++) {
            $intervalsMs[] = $recent2m[$i] - $recent2m[$i - 1];
        }

        $avgIntervalMs = ! empty($intervalsMs)
            ? (int) round(array_sum($intervalsMs) / count($intervalsMs))
            : null;

        $limit2m = (int) config('security.anomaly_thresholds.question_writes_2min', 8);
        $limit10m = (int) config('security.anomaly_thresholds.question_writes_10min', 25);

        // Multi-indicator evaluation: high volume in 2m, sustained volume in 10m,
        // or >= 5 question submissions within 2m with sub-5-second average cadence
        $rapidCadenceDetected = $count2m >= 5 && $avgIntervalMs !== null && $avgIntervalMs < 5000;

        if ($count2m >= $limit2m || $count10m >= $limit10m || $rapidCadenceDetected) {
            $this->raiseAlertOnce(
                dedupKey: "alert:q_mutation:{$user->id}",
                ttlSeconds: 180,
                request: $request,
                user: $user,
                alertType: 'RAPID_QUESTION_MUTATION',
                severity: 'high',
                title: 'Pola pembuatan/perubahan soal berkecepatan tidak wajar',
                description: "Terdeteksi {$count2m} operasi soal dalam 2 menit ({$count10m} dalam 10 menit). Pola ini mengindikasikan kemungkinan otomatisasi pengisian form atau skrip massal dan memerlukan tinjauan administrator.",
                evidence: [
                    'count_2min' => $count2m,
                    'count_10min' => $count10m,
                    'avg_interval_ms' => $avgIntervalMs,
                    'rapid_cadence_indicator' => $rapidCadenceDetected,
                    'route' => $routeName,
                ]
            );
        }
    }

    /**
     * Record a security alert when a server-side rate limiter rejects a burst (HTTP 429).
     */
    public function recordRateLimitExceeded(Request $request, string $limiterName): void
    {
        $user = $request->user();

        $this->raiseAlertOnce(
            dedupKey: 'alert:ratelimit:' . ($user?->id ?? $request->ip()) . ':' . $limiterName,
            ttlSeconds: 120,
            request: $request,
            user: $user,
            alertType: 'RATE_LIMIT_EXCEEDED',
            severity: 'medium',
            title: "Batas frekuensi permintaan terlampaui ({$limiterName})",
            description: "Permintaan ditolak dengan HTTP 429 karena melampaui batas wajar pada limiter '{$limiterName}'.",
            evidence: [
                'limiter' => $limiterName,
                'method' => $request->method(),
                'path' => '/' . ltrim($request->path(), '/'),
            ]
        );
    }

    /**
     * Record an alert when a blocked/revoked device attempts access.
     */
    public function recordBlockedDeviceAttempt(Request $request, User $user, UserDevice $device): void
    {
        $this->raiseAlertOnce(
            dedupKey: "alert:blocked_device:{$device->id}",
            ttlSeconds: 120,
            request: $request,
            user: $user,
            alertType: 'BLOCKED_DEVICE_ATTEMPT',
            severity: 'critical',
            title: 'Percobaan akses dari perangkat yang telah diblokir',
            description: "Perangkat {$device->device_uid} ({$device->device_name}) yang berstatus BLOCKED mencoba mengakses sistem dan sesinya langsung dihentikan.",
            evidence: [
                'device_uid' => $device->device_uid,
                'revoke_reason' => $device->revoke_reason,
            ]
        );
    }

    /**
     * @param array<string, mixed> $evidence
     */
    private function raiseAlertOnce(
        string $dedupKey,
        int $ttlSeconds,
        Request $request,
        ?User $user,
        string $alertType,
        string $severity,
        string $title,
        string $description,
        array $evidence = []
    ): void {
        if (! Cache::add($dedupKey, true, $ttlSeconds)) {
            return;
        }

        /** @var UserDevice|null $device */
        $device = $request->attributes->get('current_device');

        $alert = SecurityAlert::create([
            'user_id' => $user?->id,
            'user_device_id' => $device?->id,
            'role' => $user?->roles->first()?->name,
            'alert_type' => $alertType,
            'severity' => $severity,
            'status' => 'OPEN',
            'title' => $title,
            'description' => $description,
            'endpoint' => '/' . ltrim($request->path(), '/'),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'request_id' => $request->attributes->get('request_id'),
            'evidence' => $evidence,
        ]);

        AuditLog::record(
            'security.alert_raised',
            $alert,
            null,
            [
                'alert_type' => $alertType,
                'severity' => $severity,
                'evidence' => $evidence,
            ],
            'warning',
            $title,
            $user?->id
        );
    }

    private function recordSlidingTimestamp(string $cacheKey, int $windowSeconds): int
    {
        $now = time();
        /** @var array<int, int> $entries */
        $entries = Cache::get($cacheKey, []);
        $cutoff = $now - $windowSeconds;
        $entries = array_values(array_filter($entries, fn ($ts) => $ts >= $cutoff));
        $entries[] = $now;
        Cache::put($cacheKey, $entries, $windowSeconds + 30);

        return count($entries);
    }

    private function actorWindowKey(Request $request, User $user): string
    {
        return "u:{$user->id}";
    }
}
