<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resellers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('business_name', 140);
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->string('model_type', 24)->default('prepaid'); // prepaid, stock_distribution, hybrid
            $table->decimal('commission_percent', 5, 2)->default(0);
            $table->unsignedBigInteger('credit_limit_idr')->default(0);
            $table->unsignedBigInteger('low_balance_threshold_idr')->default(50000);
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('reseller_wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reseller_id')->unique()->constrained('resellers')->cascadeOnDelete();
            $table->bigInteger('balance_idr')->default(0);
            $table->unsignedBigInteger('total_deposited_idr')->default(0);
            $table->unsignedBigInteger('total_spent_idr')->default(0);
            $table->unsignedBigInteger('total_commission_idr')->default(0);
            $table->timestamps();
        });

        Schema::create('reseller_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reseller_wallet_id')->constrained('reseller_wallets')->cascadeOnDelete();
            $table->foreignId('reseller_id')->constrained('resellers')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->string('type', 32)->index(); // deposit, topup, voucher_purchase, refund, commission, adjustment, withdrawal
            $table->bigInteger('amount_idr'); // positive credit, negative debit
            $table->bigInteger('balance_before_idr');
            $table->bigInteger('balance_after_idr');
            $table->string('reference_type', 80)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('description');
            $table->boolean('is_simulated')->default(false)->index();
            $table->timestamp('transacted_at')->index();
            $table->timestamps();
            $table->index(['reseller_id', 'transacted_at']);
        });

        Schema::create('reseller_inventory', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reseller_id')->constrained('resellers')->cascadeOnDelete();
            $table->foreignId('voucher_id')->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('assigned_price_idr');
            $table->string('status', 24)->default('in_stock')->index(); // in_stock, sold, returned
            $table->timestamp('assigned_at');
            $table->timestamp('sold_at')->nullable();
            $table->timestamps();
            $table->index(['reseller_id', 'status']);
        });

        Schema::create('cashier_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('opening_cash_idr')->default(0);
            $table->unsignedBigInteger('expected_cash_idr')->default(0);
            $table->unsignedBigInteger('closing_cash_idr')->nullable();
            $table->string('status', 16)->default('open')->index(); // open, closed
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('voucher_sales', function (Blueprint $table) {
            $table->id();
            $table->string('sale_number', 64)->unique();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->foreignId('voucher_profile_id')->constrained('voucher_profiles')->cascadeOnDelete();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->string('channel', 24)->index(); // admin, cashier, reseller, qris
            $table->string('payment_method', 32)->index(); // cash, bank_transfer, qris_manual, qris_auto, reseller_wallet
            $table->foreignId('sold_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reseller_id')->nullable()->constrained('resellers')->nullOnDelete();
            $table->foreignId('cashier_session_id')->nullable()->constrained('cashier_sessions')->nullOnDelete();
            $table->unsignedBigInteger('voucher_order_id')->nullable()->index();
            $table->string('customer_name', 120)->nullable();
            $table->string('customer_phone', 40)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('unit_price_idr');
            $table->unsignedBigInteger('gross_amount_idr');
            $table->unsignedBigInteger('cost_amount_idr')->default(0);
            $table->unsignedBigInteger('gateway_fee_idr')->default(0);
            $table->unsignedBigInteger('discount_idr')->default(0);
            $table->unsignedBigInteger('commission_idr')->default(0);
            $table->bigInteger('net_profit_idr')->default(0);
            $table->string('status', 24)->default('completed')->index(); // completed, refunded, cancelled
            $table->timestamp('refunded_at')->nullable();
            $table->string('refund_reason', 255)->nullable();
            $table->boolean('is_simulated')->default(false)->index();
            $table->timestamp('sold_at')->index();
            $table->timestamps();
            $table->index(['sold_at', 'channel', 'status']);
        });

        Schema::create('voucher_sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_sale_id')->constrained('voucher_sales')->cascadeOnDelete();
            $table->foreignId('voucher_id')->constrained('vouchers')->cascadeOnDelete();
            $table->unsignedBigInteger('unit_price_idr');
            $table->unsignedBigInteger('cost_price_idr')->default(0);
            $table->timestamps();
            $table->unique(['voucher_sale_id', 'voucher_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_sale_items');
        Schema::dropIfExists('voucher_sales');
        Schema::dropIfExists('cashier_sessions');
        Schema::dropIfExists('reseller_inventory');
        Schema::dropIfExists('reseller_transactions');
        Schema::dropIfExists('reseller_wallets');
        Schema::dropIfExists('resellers');
    }
};
