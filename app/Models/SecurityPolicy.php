<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SecurityPolicy extends Model
{
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'key',
        'value',
        'updated_by',
    ];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        try {
            return Cache::remember("security_policy.{$key}", 60, function () use ($key, $default) {
                if (! Schema::hasTable('security_policies')) {
                    return $default;
                }
                $record = static::find($key);

                return $record ? $record->value : $default;
            });
        } catch (\Throwable) {
            return $default;
        }
    }

    public static function setValue(string $key, ?string $value, ?int $updatedBy = null): void
    {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'updated_by' => $updatedBy]
        );
        Cache::forget("security_policy.{$key}");
    }
}
