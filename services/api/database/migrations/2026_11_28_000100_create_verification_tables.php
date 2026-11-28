<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_verifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('university_id')->constrained()->restrictOnDelete();
            // institutional_email | id_card | institutional | manual
            $table->string('method', 24);
            // awaiting_email_code | pending_review | approved | rejected | needs_resubmission | expired | cancelled
            $table->string('status', 24)->index();
            $table->string('student_status', 24)->default('undergraduate'); // undergraduate | postgraduate | diploma | other
            $table->string('institutional_email')->nullable();
            $table->string('matric_number_hash')->nullable(); // HMAC, never stored in clear
            $table->unsignedSmallInteger('expected_graduation_year')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision_reason', 500)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('verification_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('student_verification_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 24)->default('student_id_card'); // student_id_card | admission_letter | other
            $table->string('disk', 32);
            $table->string('path');
            $table->string('mime_type', 64);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->timestamp('purge_after')->nullable()->index(); // retention: evidence deleted after decision + N days
            $table->timestamps();
        });

        Schema::create('verification_history', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('student_verification_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_history');
        Schema::dropIfExists('verification_documents');
        Schema::dropIfExists('student_verifications');
    }
};
