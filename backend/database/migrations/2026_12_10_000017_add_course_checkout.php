<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('gateway_mode', 8)->nullable();
            $table->string('gateway_order_id', 80)->nullable()->unique();
            $table->string('receipt_ref', 40)->nullable()->unique();
            $table->timestamp('creation_started_at')->nullable();
            $table->timestamp('reconciled_at')->nullable()->index();
            $table->decimal('subtotal', 14, 2)->nullable();
            $table->decimal('discount', 14, 2)->default(0);
            $table->string('coupon_code', 40)->nullable();
        });
        Schema::table('order_items', function (Blueprint $table): void {
            $table->string('course_title')->nullable();
            $table->unsignedInteger('access_days')->nullable();
        });
        Schema::table('coupon_redemptions', fn (Blueprint $table) => $table->string('status', 20)->default('redeemed'));
        Schema::table('coupons', fn (Blueprint $table) => $table->boolean('active')->default(true));
        Schema::table('payment_webhook_events', fn (Blueprint $table) => $table->char('body_hash', 64)->nullable());
        Schema::create('checkout_requests', function (Blueprint $table): void {
            $table->uuid('request_key');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->char('fingerprint', 64);
            $table->primary(['request_key', 'user_id']);
        });
        Schema::create('course_access_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->string('source', 24);
            $table->string('reference', 80);
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['source', 'reference', 'user_id', 'course_id'], 'course_access_source_unique');
            $table->index(['user_id', 'course_id', 'revoked_at'], 'course_access_sources_active');
        });
        Schema::create('commerce_refund_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->uuid('request_key');
            $table->string('receipt_ref', 40)->unique();
            $table->string('gateway_refund_id', 80)->nullable()->unique();
            $table->string('status', 20);
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->text('reason');
            $table->text('decision')->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['request_key', 'order_id'], 'commerce_refund_request_unique');
            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_refund_requests');
        Schema::dropIfExists('course_access_sources');
        Schema::dropIfExists('checkout_requests');
        Schema::table('payment_webhook_events', fn (Blueprint $table) => $table->dropColumn('body_hash'));
        Schema::table('coupons', fn (Blueprint $table) => $table->dropColumn('active'));
        Schema::table('coupon_redemptions', fn (Blueprint $table) => $table->dropColumn('status'));
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn(['course_title', 'access_days']));
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique(['gateway_order_id']);
            $table->dropUnique(['receipt_ref']);
            $table->dropIndex(['reconciled_at']);
            $table->dropColumn(['gateway_mode', 'gateway_order_id', 'receipt_ref', 'creation_started_at', 'reconciled_at', 'subtotal', 'discount', 'coupon_code']);
        });
    }
};
