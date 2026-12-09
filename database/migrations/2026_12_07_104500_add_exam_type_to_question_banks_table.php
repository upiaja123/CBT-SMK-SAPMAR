<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('question_banks', 'exam_type')) {
            Schema::table('question_banks', function (Blueprint $table) {
                $table->string('exam_type', 30)->nullable()->after('subject_id');
                $table->index(['subject_id', 'exam_type'], 'question_banks_subject_exam_type_idx');
            });
        }

        Schema::table('exams', function (Blueprint $table) {
            $table->index(['exam_type', 'start_at'], 'exams_exam_type_start_at_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropIndex('exams_exam_type_start_at_idx');
        });

        if (Schema::hasColumn('question_banks', 'exam_type')) {
            Schema::table('question_banks', function (Blueprint $table) {
                $table->dropIndex('question_banks_subject_exam_type_idx');
                $table->dropColumn('exam_type');
            });
        }
    }
};
