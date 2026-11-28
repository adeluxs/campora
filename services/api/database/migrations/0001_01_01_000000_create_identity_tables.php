<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('universities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('short_name', 32);
            $table->string('slug')->unique();
            $table->string('type', 32)->default('university'); // university, polytechnic, college_of_education
            $table->char('country_code', 2)->default('NG')->index();
            $table->string('state')->nullable();
            $table->string('city')->nullable();
            $table->json('email_domains')->nullable(); // institutional email domains used for verification
            $table->string('logo_url')->nullable();
            $table->string('cover_url')->nullable();
            $table->string('hashtag')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('username', 30)->unique();
            $table->string('email')->nullable()->unique();
            $table->string('phone', 20)->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->string('password')->nullable();
            $table->string('google_id')->nullable()->unique();
            $table->date('date_of_birth')->nullable();
            // viewer | creator | business. Student status is derived from an approved verification, never from this column.
            $table->string('account_type', 16)->default('viewer')->index();
            $table->string('status', 16)->default('active')->index(); // active | restricted | suspended
            $table->timestamp('restricted_until')->nullable();
            $table->foreignUuid('university_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('student_verified_until')->nullable()->index();
            $table->boolean('is_creator_verified')->default(false);
            $table->unsignedInteger('followers_count')->default(0);
            $table->unsignedInteger('following_count')->default(0);
            $table->unsignedBigInteger('likes_received_count')->default(0);
            $table->unsignedInteger('videos_count')->default(0);
            $table->timestamp('last_seen_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('user_profiles', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('bio', 300)->nullable();
            $table->string('avatar_url')->nullable();
            $table->string('website')->nullable();
            $table->json('interests')->nullable(); // category slugs
            $table->string('department')->nullable();
            $table->unsignedSmallInteger('graduation_year')->nullable();
            $table->timestamps();
        });

        Schema::create('user_settings', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('is_private')->default(false);
            $table->string('comment_permission', 16)->default('everyone'); // everyone | followers | nobody
            $table->string('message_permission', 16)->default('followers');
            $table->boolean('show_in_campus_directory')->default(false);
            $table->boolean('low_data_mode')->default(false);
            $table->string('theme', 8)->default('system');
            $table->json('notification_preferences')->nullable();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64)->unique();
            $table->string('label');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64)->unique();
            $table->string('label');
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            // Optional scope, e.g. a campus ambassador who moderates one university.
            $table->foreignUuid('university_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'role_id', 'university_id']);
        });

        Schema::create('one_time_codes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 32); // email_verification | phone_verification | password_reset | institutional_email
            $table->string('destination');
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'purpose']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignUuid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->uuidMorphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('blocks', function (Blueprint $table) {
            $table->foreignUuid('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['blocker_id', 'blocked_id']);
            $table->index('blocked_id');
        });

        Schema::create('mutes', function (Blueprint $table) {
            $table->foreignUuid('muter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('muted_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['muter_id', 'muted_id']);
        });

        Schema::create('follows', function (Blueprint $table) {
            $table->foreignUuid('follower_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('followee_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['follower_id', 'followee_id']);
            $table->index(['followee_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['follows', 'mutes', 'blocks', 'personal_access_tokens', 'sessions', 'password_reset_tokens', 'one_time_codes',
            'user_roles', 'permission_role', 'permissions', 'roles', 'user_settings', 'user_profiles', 'users', 'universities'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
