<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('type');
            $table->string('title');
            $table->text('body');
            $table->dateTime('read_at')->nullable();
            $table->index(['user_id', 'read_at', 'created_at'], 'i_notifications_bac96939');
            $table->timestamps();
        });

        Schema::create('announcements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->text('body');
            $table->dateTime('published_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('automation_events', function (Blueprint $table): void {
            $table->id();
            $table->string('event_type');
            $table->string('operation_key')->unique();
            $table->json('payload');
            $table->dateTime('processed_at')->nullable();
            $table->index(['processed_at', 'created_at'], 'i_automation_events_fec9a515');
            $table->timestamps();
        });

        Schema::create('webhook_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('automation_event_id')->constrained('automation_events')->restrictOnDelete();
            $table->string('destination_key');
            $table->unsignedInteger('attempt');
            $table->string('status');
            $table->dateTime('next_attempt_at')->nullable();
            $table->unique(['automation_event_id', 'destination_key', 'attempt'], 'u_webhook_deliveries_939a9df5');
            $table->timestamps();
        });

        Schema::create('campaigns', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->string('channel');
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('communication_consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('channel');
            $table->string('purpose');
            $table->boolean('granted');
            $table->dateTime('recorded_at');
            $table->index(['user_id', 'channel', 'purpose', 'recorded_at'], 'i_communication_consents_8536908b');
            $table->timestamps();
        });

        Schema::create('delivery_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->nullable()->constrained('campaigns')->restrictOnDelete();
            $table->foreignId('notification_id')->nullable()->constrained('notifications')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('channel');
            $table->string('status');
            $table->dateTime('delivered_at')->nullable();
            $table->index(['status', 'created_at'], 'i_delivery_logs_f72dcfac');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_logs');
        Schema::dropIfExists('communication_consents');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('automation_events');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('notifications');
    }
};
