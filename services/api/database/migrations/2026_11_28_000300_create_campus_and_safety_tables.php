<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campus_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('university_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('organizer_id')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('category', 32)->default('other'); // concert | sports | talent_show | celebration | organization | announcement | competition | other
            $table->string('venue')->nullable();
            $table->timestamp('starts_at')->index();
            $table->timestamp('ends_at')->nullable();
            $table->string('cover_url')->nullable();
            $table->string('ticket_url')->nullable();
            $table->string('status', 16)->default('pending')->index(); // pending | approved | rejected | cancelled
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('campus_challenges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('description');
            $table->text('rules')->nullable();
            $table->string('type', 24); // comedy | dance | fashion | talent | educational | sports | photography | inter_university
            $table->string('hashtag', 100);
            $table->json('eligible_university_ids')->nullable(); // null = all universities
            $table->boolean('students_only')->default(true);
            $table->string('sponsor_name')->nullable();
            $table->string('prize_description')->nullable();
            $table->string('winner_selection', 24)->default('jury'); // jury | weighted_score
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 16)->default('draft')->index(); // draft | active | judging | completed | cancelled
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('challenge_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('campus_challenge_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('video_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('university_id')->nullable()->constrained()->nullOnDelete();
            $table->double('score')->nullable();
            $table->unsignedSmallInteger('final_rank')->nullable();
            $table->string('status', 16)->default('active'); // active | disqualified | winner
            $table->timestamps();
            $table->unique(['campus_challenge_id', 'video_id']);
            $table->index(['campus_challenge_id', 'user_id']);
        });

        Schema::create('content_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuidMorphs('reportable'); // video | comment | user
            // harassment | bullying | non_consensual_recording | private_information | impersonation | copyright | spam
            // | hate | violence | sexual_content | misinformation | defamation | self_harm | other
            $table->string('reason', 32)->index();
            $table->string('details', 1000)->nullable();
            $table->string('status', 16)->default('open')->index(); // open | actioned | dismissed
            $table->string('priority', 8)->default('normal'); // normal | high
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution_note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('moderation_actions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('moderator_id')->nullable()->constrained('users')->nullOnDelete(); // null = automated
            $table->uuidMorphs('target');
            $table->foreignUuid('content_report_id')->nullable()->constrained()->nullOnDelete();
            // approve | flag | remove | restore | hide_comment | warn_user | restrict_user | suspend_user | restore_user
            $table->string('action', 24);
            $table->string('reason', 500)->nullable();
            $table->string('policy', 48)->nullable();
            $table->timestamps();
        });

        Schema::create('content_appeals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('moderation_action_id')->constrained()->cascadeOnDelete();
            $table->string('message', 1000);
            $table->string('status', 16)->default('open'); // open | upheld | overturned
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'moderation_action_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 64)->index();
            $table->nullableUuidMorphs('subject');
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->uuidMorphs('notifiable');
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 12); // android | ios | web
            $table->string('token', 512)->unique();
            $table->timestamps();
        });

        Schema::create('feature_flags', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->boolean('enabled')->default(false);
            $table->string('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['feature_flags', 'push_subscriptions', 'notifications', 'audit_logs', 'content_appeals', 'moderation_actions',
            'content_reports', 'challenge_entries', 'campus_challenges', 'campus_events'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
