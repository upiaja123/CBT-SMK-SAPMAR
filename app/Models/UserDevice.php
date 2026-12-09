<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UserDevice extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'device_uid',
        'token_hash',
        'device_name',
        'platform',
        'browser',
        'trust_source',
        'external_device_id',
        'approval_status',
        'compliance_status',
        'is_managed',
        'verification_requested_at',
        'verification_note',
        'approved_by',
        'approved_at',
        'revoked_by',
        'revoked_at',
        'revoke_reason',
        'last_ip',
        'last_user_agent',
        'last_seen_at',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'is_managed' => 'boolean',
            'verification_requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(DeviceSession::class, 'user_device_id');
    }

    public function isApproved(): bool
    {
        return $this->approval_status === 'APPROVED' && $this->revoked_at === null;
    }

    public function isBlocked(): bool
    {
        return $this->approval_status === 'BLOCKED' || $this->revoked_at !== null;
    }

    public function isCompliant(): bool
    {
        return $this->is_managed && $this->compliance_status === 'COMPLIANT' && ! $this->isBlocked();
    }
}
