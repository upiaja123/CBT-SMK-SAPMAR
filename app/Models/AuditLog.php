<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    /** @use HasFactory<\Database\Factories\AuditLogFactory> */
    use HasFactory;

    /**
     * Sensitive field names that must NEVER be persisted in audit logs.
     */
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'remember_token',
        'token',
        'token_hash',
        'secret',
        'api_key',
        'access_token',
        'refresh_token',
        'cookie',
        'cookies',
        'session_id',
        'authorization',
        'x-csrf-token',
        '_token',
    ];

    protected $fillable = [
        'user_id',
        'role',
        'user_device_id',
        'device_uid',
        'session_hash',
        'request_id',
        'http_method',
        'endpoint',
        'action',
        'auditable_type',
        'auditable_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
        'reason',
        'outcome',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    /**
     * Audit logs must not be updated or deleted by ordinary application logic.
     */
    public static bool $readonly = true;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(UserDevice::class, 'user_device_id');
    }

    /**
     * Record a traceable, sanitized audit trail entry.
     *
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    public static function record(
        string $action,
        ?Model $target = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        string $outcome = 'success',
        ?string $reason = null,
        ?int $explicitUserId = null
    ): self {
        $req = request();
        $user = auth()->user();
        if (! $user && $explicitUserId) {
            $user = User::find($explicitUserId);
        }

        /** @var UserDevice|null $currentDevice */
        $currentDevice = $req?->attributes->get('current_device');
        $requestId = $req?->attributes->get('request_id');

        $sessionHash = null;
        try {
            if ($req && $req->hasSession()) {
                $sid = $req->session()->getId();
                if ($sid) {
                    $sessionHash = hash('sha256', $sid);
                }
            }
        } catch (\Throwable) {
            $sessionHash = null;
        }

        return self::create([
            'user_id' => $user?->id ?? $explicitUserId,
            'role' => $user?->roles->first()?->name,
            'user_device_id' => $currentDevice?->id,
            'device_uid' => $currentDevice?->device_uid,
            'session_hash' => $sessionHash,
            'request_id' => $requestId,
            'http_method' => $req?->method(),
            'endpoint' => $req ? '/' . ltrim($req->path(), '/') : null,
            'action' => $action,
            'auditable_type' => $target?->getMorphClass(),
            'auditable_id' => $target?->getKey(),
            'old_values' => $oldValues ? self::sanitizePayload($oldValues) : null,
            'new_values' => $newValues ? self::sanitizePayload($newValues) : null,
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent(),
            'reason' => $reason,
            'outcome' => $outcome,
        ]);
    }

    /**
     * Recursively redact secrets, tokens, passwords, and cookies from audit values.
     *
     * @param array<mixed> $payload
     * @return array<mixed>
     */
    public static function sanitizePayload(array $payload): array
    {
        $sanitized = [];

        foreach ($payload as $key => $value) {
            $normalizedKey = strtolower((string) $key);

            if (in_array($normalizedKey, self::REDACTED_KEYS, true) || str_contains($normalizedKey, 'password') || str_contains($normalizedKey, 'secret')) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = self::sanitizePayload($value);
                continue;
            }

            if (is_string($value) && mb_strlen($value) > 2000) {
                $sanitized[$key] = mb_substr($value, 0, 2000) . '...[TRUNCATED]';
                continue;
            }

            $sanitized[$key] = $value;
        }

        return $sanitized;
    }
}
