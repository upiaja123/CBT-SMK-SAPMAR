<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class QuestionBank extends Model
{
    use HasFactory, SoftDeletes;

    const DELETED_AT = 'archived_at';

    public const EXAM_TYPES = [
        'ASAS' => 'ASAS (Asesmen Sumatif Akhir Semester)',
        'ASTS' => 'ASTS (Asesmen Sumatif Tengah Semester)',
    ];

    protected $fillable = [
        'subject_id',
        'exam_type',
        'grade',
        'name',
        'description',
        'teacher_id',
    ];

    public static function normalizeExamType(?string $examType, ?string $fallbackName = null): string
    {
        $val = strtoupper(trim((string) $examType));
        if (in_array($val, ['ASAS', 'UAS', 'PAS', 'PAT', 'SAS'], true)) {
            return 'ASAS';
        }
        if (in_array($val, ['ASTS', 'UTS', 'PTS', 'STS'], true)) {
            return 'ASTS';
        }

        if ($fallbackName) {
            $upperName = strtoupper($fallbackName);
            if (preg_match('/\b(ASAS|UAS|PAS|PAT)\b/', $upperName)) {
                return 'ASAS';
            }
            if (preg_match('/\b(ASTS|UTS|PTS|STS)\b/', $upperName)) {
                return 'ASTS';
            }
        }

        return $val !== '' ? $val : 'UMUM';
    }

    public function getExamTypeLabelAttribute(): string
    {
        return self::normalizeExamType($this->exam_type, $this->name);
    }

    public function subject(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function teacher(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function questions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Question::class);
    }
}
