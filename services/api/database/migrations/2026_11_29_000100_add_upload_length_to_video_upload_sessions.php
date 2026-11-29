<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_upload_sessions', function (Blueprint $table) {
            $table->unsignedBigInteger('upload_length')->nullable()->after('provider_upload_id');
        });
    }

    public function down(): void
    {
        Schema::table('video_upload_sessions', fn (Blueprint $table) => $table->dropColumn('upload_length'));
    }
};
