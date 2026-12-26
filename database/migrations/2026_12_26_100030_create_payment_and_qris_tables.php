<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateways', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40)->unique(); // midtrans, tripay, pixpayz, digitalpedia, generic_qris, manual_qris, sandbox
            $table->string('display_name', 100);
            $table->string('environment', 20)->default('sandbox'); // sandbox, production
            $table->string('merchant_id', 120)->nullable();
            $table->text('credentials_encrypted')->nullable();
            $table->string('callback_url', 255)->nullable();
            $table->unsignedBigInteger('min_amount_idr')->default(1000);
            $table->unsignedBigInteger('max_amount_idr')->default(5000000);
            $table->unsignedBigInteger('fee_flat_idr')->default(0);
            $table->decimal('fee_percent', 5, 2)->default(0);
            $table->boolean('is_active')->default(false)->index();
            $table->boolean('is_default')->default(false)->index();
            $table->boolean('is_configured')->default(false);
            $table->text('config_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('voucher_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_code', 64)->unique();
            $table->string('lookup_token_hash', 64);
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->foreignId('voucher_profile_id')->constrained('voucher_profiles')->cascadeOnDelete();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->foreignId('payment_gateway_id')->nullable()->constrained('payment_gateways')->nullOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->string('customer_whatsapp', 40)->nullable()->index();
            $table->unsignedBigInteger('amount_idr');
            $table->unsignedBigInteger('gateway_fee_idr')->default(0);
            $table->string('currency', 8)->default('IDR');
            $table->string('payment_status', 24)->default('pending')->index(); // pending, paid, expired, failed, cancelled, refunded
            $table->string('fulfillment_status', 24)->default('pending')->index(); // pending, processing, fulfilled, failed
            $table->unsignedTinyInteger('fulfillment_attempts')->default(0);
            $table->text('fulfillment_error')->nullable();
            $table->text('qris_payload')->nullable();
            $table->string('qris_image_url', 500)->nullable();
            $table->string('gateway_reference', 120)->nullable()->index();
            $table->timestamp('expires_at')->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('fulfilled_at')->nullable();
            $table->boolean('is_simulated')->default(false)->index();
            $table->timestamps();
            $table->index(['payment_status', 'fulfillment_status']);
        });

        Schema::create('voucher_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_order_id')->constrained('voucher_orders')->cascadeOnDelete();
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignId('voucher_profile_id')->constrained('voucher_profiles')->cascadeOnDelete();
            $table->unsignedBigInteger('unit_price_idr');
            $table->timestamps();
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_order_id')->constrained('voucher_orders')->cascadeOnDelete();
            $table->foreignId('payment_gateway_id')->nullable()->constrained('payment_gateways')->nullOnDelete();
            $table->string('gateway_provider', 40)->index();
            $table->string('external_id', 120)->nullable()->index();
            $table->unsignedBigInteger('amount_idr');
            $table->string('currency', 8)->default('IDR');
            $table->string('status', 32)->index();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->boolean('is_simulated')->default(false);
            $table->timestamps();
        });

        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_gateway_id')->nullable()->constrained('payment_gateways')->nullOnDelete();
            $table->string('provider', 40)->index();
            $table->string('event_key', 128)->unique();
            $table->string('order_code', 64)->nullable()->index();
            $table->boolean('signature_valid')->default(false);
            $table->string('status', 24)->default('received')->index(); // received, processed, duplicate, rejected, failed
            $table->text('error_message')->nullable();
            $table->longText('raw_payload');
            $table->json('headers')->nullable();
            $table->timestamp('received_at')->index();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('payment_transactions');
        Schema::dropIfExists('voucher_order_items');
        Schema::dropIfExists('voucher_orders');
        Schema::dropIfExists('payment_gateways');
    }
};
