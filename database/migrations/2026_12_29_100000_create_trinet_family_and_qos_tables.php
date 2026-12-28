<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->string('name', 120);
            $table->string('slug', 64)->unique();
            $table->text('description')->nullable();
            $table->decimal('download_mbps', 6, 2);
            $table->decimal('upload_mbps', 6, 2);
            $table->decimal('burst_download_mbps', 6, 2)->nullable();
            $table->decimal('burst_upload_mbps', 6, 2)->nullable();
            $table->string('recommended_devices', 60)->default('4–6 Perangkat');
            $table->unsignedTinyInteger('default_max_devices')->default(6);
            $table->unsignedBigInteger('monthly_price_idr');
            $table->string('mikrotik_profile_name', 100);
            $table->boolean('is_popular')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('family_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->foreignId('family_package_id')->nullable()->constrained('family_packages')->nullOnDelete();
            $table->string('family_name', 140);
            $table->string('phone_wa', 40)->nullable()->index();
            $table->text('address_note')->nullable();
            $table->string('connection_mode', 32)->default('hotspot_multi_user')->index(); // hotspot_multi_user, pppoe, static_queue
            $table->string('access_code', 64)->unique();
            $table->text('password_encrypted');
            $table->string('pin_hash', 120)->nullable();
            $table->unsignedTinyInteger('max_devices')->default(6);
            $table->boolean('mac_cookie_enabled')->default(true);
            $table->decimal('custom_download_mbps', 6, 2)->nullable();
            $table->decimal('custom_upload_mbps', 6, 2)->nullable();
            $table->unsignedBigInteger('monthly_price_idr');
            $table->unsignedTinyInteger('billing_day')->default(10); // 1-31
            $table->date('next_due_date')->index();
            $table->unsignedTinyInteger('grace_period_days')->default(3);
            $table->string('isolation_mode', 24)->default('soft_throttle'); // soft_throttle, hard_block
            $table->string('status', 24)->default('active')->index(); // active, due_soon, grace_period, isolated, suspended
            $table->string('mikrotik_user_id', 64)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('last_reminder_at')->nullable();
            $table->timestamp('isolated_at')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_simulated')->default(false)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('family_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 64)->unique();
            $table->foreignId('family_member_id')->constrained('family_members')->cascadeOnDelete();
            $table->string('billing_period', 16)->index(); // YYYY-MM
            $table->unsignedBigInteger('amount_idr');
            $table->date('due_date')->index();
            $table->string('status', 24)->default('unpaid')->index(); // unpaid, paid, overdue, cancelled
            $table->string('payment_method', 32)->nullable(); // cash, bank_transfer, qris, duitku, doku
            $table->string('payment_gateway', 32)->nullable();
            $table->string('gateway_reference', 120)->nullable()->index();
            $table->string('payment_url', 500)->nullable();
            $table->text('qris_payload')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['family_member_id', 'billing_period']);
        });

        Schema::table('vouchers', function (Blueprint $table) {
            $table->boolean('is_custom_manual')->default(false)->after('is_simulated');
            $table->unsignedTinyInteger('shared_users')->default(1)->after('is_custom_manual');
            $table->decimal('custom_download_mbps', 6, 2)->nullable()->after('shared_users');
            $table->decimal('custom_upload_mbps', 6, 2)->nullable()->after('custom_download_mbps');
        });
    }

    public function down(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropColumn(['is_custom_manual', 'shared_users', 'custom_download_mbps', 'custom_upload_mbps']);
        });
        Schema::dropIfExists('family_invoices');
        Schema::dropIfExists('family_members');
        Schema::dropIfExists('family_packages');
    }
};
