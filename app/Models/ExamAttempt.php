<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $exam_id
 * @property int $student_id
 * @property string $status
 * @property int $attempt_number
 * @property \Illuminate\Support\Carbon|null $started_at
 * @property \Illuminate\Support\Carbon|null $submitted_at
 * @property \Illuminate\Support\Carbon|null $deadline_at
 * @property array|null $metadata
 * @property string|null $grading_status
 * @property float|null $total_score
 * @property float|null $max_total_score
 * @property \Illuminate\Support\Carbon|null $graded_at
 * @property \Illuminate\Support\Carbon|null $last_seen_at
 * @property \Illuminate\Support\Carbon|null $locked_at
 * @property int|null $locked_by
 * @property string|null $lock_reason
 * @property string|null $review_status
 * @property-read bool $is_locked
 * @property-read string $connection_status
 * @property-read int|null $integrity_events_count
 */
class ExamAttempt extends Model
{
    use \Illuminate\Database\Eloquent\Factories\HasFactory;

    protected $fillable = [
        'exam_id',
        'student_id',
        'status',
        'attempt_number',
        'started_at',
        'submitted_at',
        'deadline_at',
        'metadata',
        'grading_status',
        'total_score',
        'max_total_score',
        'graded_at',
        'last_seen_at',
        'locked_at',
        'locked_by',
        'lock_reason',
        'review_status',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'deadline_at' => 'datetime',
            'locked_at' => 'datetime',
            'metadata' => 'json',
            'graded_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'total_score' => 'decimal:2',
            'max_total_score' => 'decimal:2',
        ];
    }

    public function getIsLockedAttribute(): bool
    {
        return $this->locked_at !== null;
    }

    public function exam(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function student(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function questionSnapshots(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AttemptQuestionSnapshot::class)->orderBy('order');
    }

    public function participantAnswers()
    {
        return $this->hasMany(ParticipantAnswer::class);
    }

    public function integrityEvents(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(IntegrityEvent::class);
    }

    public function reviewNotes(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ExamAttemptReviewNote::class);
    }

    public function getConnectionStatusAttribute(): string
    {
        if (!$this->last_seen_at) {
            return 'UNKNOWN';
        }

        // 30 seconds threshold
        if ($this->last_seen_at->lt(now()->subSeconds(30))) {
            return 'OFFLINE';
        }

        return 'ONLINE';
    }
}
