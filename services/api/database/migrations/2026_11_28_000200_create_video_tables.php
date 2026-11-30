<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 48)->unique();
            $table->string('name');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('videos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('university_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('video_categories')->nullOnDelete();
            $table->string('caption', 2200)->nullable();
            $table->string('sound_title')->nullable();
            $table->string('sound_attribution')->nullable();
            $table->string('location_label')->nullable();
            // draft | awaiting_upload | processing | ready | published | failed | removed
            $table->string('status', 20)->default('awaiting_upload')->index();
            $table->string('visibility', 12)->default('public'); // public | followers | private
            // pending | approved | flagged | removed
            $table->string('moderation_status', 12)->default('pending')->index();
            $table->string('comment_permission', 16)->default('everyone');
            $table->boolean('is_sponsored')->default(false);
            $table->boolean('publish_requested')->default(false);
            $table->string('provider', 24);
            $table->string('provider_asset_id')->nullable()->unique();
            $table->string('provider_upload_id')->nullable()->index();
            $table->string('playback_id')->nullable();
            $table->string('playback_url')->nullable();
            $table->string('thumbnail_url')->nullable();
            $table->decimal('duration_seconds', 8, 2)->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamp('scheduled_for')->nullable();
            $table->timestamp('published_at')->nullable()->index();
            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('likes_count')->default(0);
            $table->unsignedInteger('comments_count')->default(0);
            $table->unsignedInteger('shares_count')->default(0);
            $table->unsignedInteger('bookmarks_count')->default(0);
            $table->unsignedBigInteger('watch_ms_total')->default(0);
            $table->unsignedInteger('completions_count')->default(0);
            $table->unsignedInteger('negative_feedback_count')->default(0);
            // Recomputed by the feed:score command; used for stable keyset pagination of For You.
            $table->double('rank_score')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'moderation_status', 'visibility', 'rank_score']);
            $table->index(['user_id', 'published_at']);
            $table->index(['university_id', 'published_at']);
        });

        Schema::create('video_upload_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('video_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 24);
            $table->string('provider_upload_id')->index();
            $table->timestamp('expires_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('hashtags', function (Blueprint $table) {
            $table->id();
            $table->string('tag', 100)->unique(); // lowercase without '#'
            $table->unsignedInteger('videos_count')->default(0);
            $table->timestamps();
        });

        Schema::create('video_hashtags', function (Blueprint $table) {
            $table->foreignUuid('video_id')->constrained()->cascadeOnDelete();
            $table->foreignId('hashtag_id')->constrained()->cascadeOnDelete();
            $table->primary(['video_id', 'hashtag_id']);
            $table->index('hashtag_id');
        });

        Schema::create('video_mentions', function (Blueprint $table) {
            $table->foreignUuid('video_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['video_id', 'user_id']);
        });

        Schema::create('likes', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('video_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['user_id', 'video_id']);
            $table->index(['video_id', 'created_at']);
        });

        Schema::create('bookmarks', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('video_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['user_id', 'video_id']);
        });

        Schema::create('shares', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('video_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 24)->default('link'); // link | whatsapp | instagram | other
            $table->timestamp('created_at')->useCurrent();
            $table->index(['video_id', 'created_at']);
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('video_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('parent_id')->nullable();
            $table->string('body', 1000);
            $table->string('status', 12)->default('visible'); // visible | hidden | removed
            $table->unsignedInteger('replies_count')->default(0);
            $table->unsignedInteger('likes_count')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['video_id', 'parent_id', 'created_at']);
        });
        Schema::table('comments', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('comments')->cascadeOnDelete();
        });

        Schema::create('video_views', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('video_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('viewer_key', 64)->nullable(); // hashed device/session key for anonymous viewers
            $table->unsignedInteger('watch_ms');
            $table->boolean('completed')->default(false);
            $table->unsignedTinyInteger('replays')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['video_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('video_feedback', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('video_id')->constrained()->cascadeOnDelete();
            $table->string('type', 24)->default('not_interested');
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['user_id', 'video_id']);
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 24);
            $table->string('event_id');
            $table->string('type', 64);
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->string('error')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'event_id']);
        });
    }

    public function down(): void
    {
        foreach (['webhook_events', 'video_feedback', 'video_views', 'comments', 'shares', 'bookmarks', 'likes',
            'video_mentions', 'video_hashtags', 'hashtags', 'video_upload_sessions', 'videos', 'video_categories'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
