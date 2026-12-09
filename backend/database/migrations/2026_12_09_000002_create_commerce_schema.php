<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('discount_type');
            $table->decimal('amount', 14, 2);
            $table->char('currency', 3)->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('status');
            $table->char('currency', 3);
            $table->decimal('total', 14, 2);
            $table->index(['user_id', 'created_at'], 'i_orders_e6ce4f04');
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('course_id')->constrained('courses')->restrictOnDelete();
            $table->decimal('unit_price', 14, 2);
            $table->unsignedInteger('quantity');
            $table->unique(['order_id', 'course_id'], 'u_order_items_1d704361');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('provider');
            $table->string('external_id');
            $table->decimal('amount', 14, 2);
            $table->string('status');
            $table->unique(['provider', 'external_id'], 'u_payments_7c73ee14');
            $table->timestamps();
        });

        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->string('external_id');
            $table->decimal('amount', 14, 2);
            $table->string('status');
            $table->unique(['payment_id', 'external_id'], 'u_refunds_efc80e4e');
            $table->timestamps();
        });

        Schema::create('coupon_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->restrictOnDelete();
            $table->foreignId('order_id')->unique()->constrained('orders')->restrictOnDelete();
            $table->dateTime('redeemed_at');
            $table->timestamps();
        });

        Schema::create('payment_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider');
            $table->string('external_id');
            $table->string('event_type');
            $table->string('status');
            $table->dateTime('processed_at')->nullable();
            $table->unique(['provider', 'external_id'], 'u_payment_webhook_events_7c73ee14');
            $table->index(['status', 'created_at'], 'i_payment_webhook_events_f72dcfac');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('coupons');
    }
};
