<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE exams MODIFY COLUMN status ENUM('DRAFT', 'REVIEW', 'SCHEDULED', 'OPEN', 'ENDED', 'GRADED', 'ARCHIVED', 'PUBLISHED', 'PAUSED') DEFAULT 'DRAFT'");
        } else {
            \Illuminate\Support\Facades\Schema::table('exams', function (\Illuminate\Database\Schema\Blueprint $table) {
                $table->string('status', 30)->default('DRAFT')->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("ALTER TABLE exams MODIFY COLUMN status ENUM('DRAFT', 'REVIEW', 'SCHEDULED', 'OPEN', 'ENDED', 'GRADED', 'ARCHIVED', 'PUBLISHED') DEFAULT 'DRAFT'");
    }
};
