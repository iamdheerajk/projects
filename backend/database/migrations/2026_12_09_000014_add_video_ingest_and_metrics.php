<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_assets', function (Blueprint $table): void {
            $table->string('delivery')->default('local');
            $table->string('original_name')->nullable();
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_bytes')->nullable();
            $table->string('source_etag')->nullable();
            $table->timestamp('upload_expires_at')->nullable();
            $table->timestamp('source_purged_at')->nullable();
            $table->string('output_prefix')->nullable();
            $table->json('media_metadata')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->uuid('processing_attempt')->nullable();
            $table->timestamp('processing_until')->nullable();
            $table->string('processing_error')->nullable();
            $table->index(['delivery', 'status', 'id']);
        });
        Schema::create('video_output_cleanup', function (Blueprint $table): void {
            $table->string('prefix', 100)->primary();
            $table->timestamp('eligible_at')->index();
        });
        Schema::create('video_playback_samples', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('video_asset_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('startup_ms')->nullable();
            $table->unsignedInteger('played_ms');
            $table->unsignedInteger('buffering_ms');
            $table->boolean('failed');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_playback_samples');
        Schema::dropIfExists('video_output_cleanup');
        Schema::table('video_assets', function (Blueprint $table): void {
            $table->dropIndex(['delivery', 'status', 'id']);
            $table->dropColumn(['delivery', 'original_name', 'source_type', 'source_bytes', 'source_etag', 'upload_expires_at',
                'source_purged_at', 'output_prefix', 'media_metadata', 'attempts', 'processing_attempt', 'processing_until', 'processing_error']);
        });
    }
};
