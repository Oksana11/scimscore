<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SCIM IV: item 10 checklist (patient type + 9 activity marks) and examiner, both encrypted.
 * Drafts live in their own table, so saved assessments stay immutable and every row of
 * `assessments` remains a completed screening (lists, statistics and exports need no filter).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessments', function (Blueprint $table) {
            $table->text('examiner')->nullable()->after('ams');   // encrypted
            $table->text('transfer')->nullable()->after('answers'); // encrypted JSON {type, marks[9]}
        });

        Schema::create('assessment_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('scim_version', 3);
            $table->text('payload'); // encrypted JSON of the form fields
            $table->timestamps();

            $table->unique(['user_id', 'patient_id']);
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_drafts');
        Schema::table('assessments', function (Blueprint $table) {
            $table->dropColumn(['examiner', 'transfer']);
        });
    }
};
