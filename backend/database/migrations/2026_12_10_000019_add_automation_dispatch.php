<?php

use App\Services\Automation\Scenarios;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automation_scenarios', function (Blueprint $table): void {
            $table->string('key', 32)->primary();
            $table->boolean('enabled')->default(false);
            $table->string('segment', 24)->default('students');
            $table->json('channels');
            $table->string('subject', 150);
            $table->text('body');
            $table->string('whatsapp_template', 80)->nullable();
            $table->timestamps();
        });
        foreach (Scenarios::DEFINITIONS as $key => [, $subject, $body]) {
            DB::table('automation_scenarios')->insert([
                'key' => $key, 'subject' => $subject, 'body' => $body,
                'segment' => $key === 'project_opportunity' ? 'project_skills' : 'students',
                'enabled' => $key === 'inactivity', 'channels' => '["in_app"]',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Schema::create('automation_controls', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->boolean('enabled');
        });
        DB::table('automation_controls')->insert(['id' => 1, 'enabled' => true]);
        Schema::table('automation_events', function (Blueprint $table): void {
            $table->uuid('public_id')->nullable()->unique();
            $table->unsignedBigInteger('recipient_cursor')->default(0);
        });
        Schema::table('delivery_logs', function (Blueprint $table): void {
            $table->foreignId('automation_event_id')->nullable()->constrained()->restrictOnDelete();
            $table->uuid('public_id')->nullable()->unique();
            $table->string('scenario', 32)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->dateTime('available_at')->nullable();
            $table->dateTime('claimed_at')->nullable();
            $table->string('failure', 40)->nullable();
            $table->unique(['automation_event_id', 'scenario', 'user_id', 'channel'], 'automation_delivery_recipient');
            $table->index(['status', 'available_at', 'id'], 'automation_delivery_ready');
        });
        Schema::create('automation_student_states', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('inactive');
            $table->unsignedInteger('sequence');
        });
        Schema::create('automation_contact_settings', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('quiet_start')->default(21);
            $table->unsignedTinyInteger('quiet_end')->default(8);
        });
        Schema::create('automation_contacts', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 16);
            $table->text('value');
            $table->primary(['user_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_contacts');
        Schema::dropIfExists('automation_contact_settings');
        Schema::dropIfExists('automation_student_states');
        Schema::table('delivery_logs', function (Blueprint $table): void {
            $table->dropForeign(['automation_event_id']);
            $table->dropUnique('automation_delivery_recipient');
            $table->dropIndex('automation_delivery_ready');
            $table->dropUnique(['public_id']);
            $table->dropColumn(['automation_event_id', 'public_id', 'scenario', 'attempts', 'available_at', 'claimed_at', 'failure']);
        });
        Schema::table('automation_events', function (Blueprint $table): void {
            $table->dropUnique(['public_id']);
            $table->dropColumn(['public_id', 'recipient_cursor']);
        });
        Schema::dropIfExists('automation_controls');
        Schema::dropIfExists('automation_scenarios');
    }
};
