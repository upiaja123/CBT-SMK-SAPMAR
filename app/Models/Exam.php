<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $title
 * @property string $code
 * @property int $subject_id
 * @property string|null $description
 * @property string|null $exam_type
 * @property string|null $grade
 * @property int $duration
 * @property \Illuminate\Support\Carbon|null $start_at
 * @property \Illuminate\Support\Carbon|null $end_at
 * @property string|null $token
 * @property string $status
 * @property bool $random_question
 * @property bool $random_option
 * @property bool $review_summary
 * @property int $created_by
 * @property \Illuminate\Support\Carbon|null $results_published_at
 * @property-read string $dynamic_status
 * @property-read string $exam_type_label
 * @property-read bool $is_past_exam
 */
class Exam extends Model
{
    use \Illuminate\Database\Eloquent\Factories\HasFactory;

    public const EXAM_TYPES = [
        'ASAS' => 'ASAS (Asesmen Sumatif Akhir Semester)',
        'ASTS' => 'ASTS (Asesmen Sumatif Tengah Semester)',
    ];

    protected $fillable = [
        'title',
        'code',
        'subject_id',
        'description',
        'exam_type',
        'grade',
        'duration',
        'start_at',
        'end_at',
        'token',
        'status',
        'random_question',
        'random_option',
        'review_summary',
        'created_by',
        'results_published_at',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'results_published_at' => 'datetime',
            'random_question' => 'boolean',
            'random_option' => 'boolean',
            'review_summary' => 'boolean',
        ];
    }

    public function subject(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function creator(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the dynamic status of the exam based on real-time.
     */
    public function getDynamicStatusAttribute(): string
    {
        if ($this->status !== 'PUBLISHED') {
            return $this->status;
        }

        $now = now();

        if ($this->start_at && $now->lt($this->start_at)) {
            return 'SCHEDULED';
        }

        if ($this->start_at && $this->end_at && $now->between($this->start_at, $this->end_at)) {
            return 'ONGOING';
        }

        if ($this->end_at && $now->gt($this->end_at)) {
            return 'ENDED';
        }

        return $this->status;
    }

    public function getExamTypeLabelAttribute(): string
    {
        return QuestionBank::normalizeExamType($this->exam_type, $this->title . ' ' . $this->code);
    }

    public function getIsPastExamAttribute(): bool
    {
        return in_array($this->dynamic_status, ['ENDED', 'ARCHIVED', 'GRADED'], true);
    }

    public function participants(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ExamParticipant::class);
    }

    /**
     * Get all students eligible for this exam (combining classes and specific student assignments).
     */
    public function getEligibleStudentsAttribute()
    {
        $participantClassIds = $this->participants()->whereNotNull('school_class_id')->pluck('school_class_id');
        $participantStudentIds = $this->participants()->whereNotNull('student_id')->pluck('student_id');

        return Student::with(['user', 'schoolClass'])
            ->where(function ($query) use ($participantClassIds, $participantStudentIds) {
                if ($participantClassIds->isNotEmpty()) {
                    $query->whereIn('school_class_id', $participantClassIds);
                }
                if ($participantStudentIds->isNotEmpty()) {
                    $query->orWhereIn('id', $participantStudentIds);
                }
                // If both are empty, this will just return no students, which is correct
                if ($participantClassIds->isEmpty() && $participantStudentIds->isEmpty()) {
                    $query->whereRaw('1 = 0');
                }
            })
            ->get()
            ->sortBy(function ($student) {
                return ($student->schoolClass->name ?? '') . '-' . ($student->user->name ?? '');
            })
            ->values();
    }

    public function examQuestions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ExamQuestion::class);
    }

    public function attempts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ExamAttempt::class);
    }
}
