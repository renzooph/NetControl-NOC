<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voucher_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->string('name', 120);
            $table->string('code', 64)->unique();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('price_idr');
            $table->unsignedBigInteger('reseller_price_idr');
            $table->unsignedBigInteger('cost_price_idr')->default(0);
            $table->unsignedInteger('rate_limit_download_kbps')->default(5000);
            $table->unsignedInteger('rate_limit_upload_kbps')->default(2000);
            $table->unsignedInteger('burst_download_kbps')->nullable();
            $table->unsignedInteger('burst_upload_kbps')->nullable();
            $table->unsignedBigInteger('uptime_limit_seconds')->nullable();
            $table->unsignedBigInteger('validity_seconds')->nullable();
            $table->unsignedBigInteger('quota_limit_bytes')->nullable();
            $table->unsignedTinyInteger('shared_users')->default(1);
            $table->boolean('mac_binding')->default(false);
            $table->string('expiration_type', 24)->default('validity')->index(); // uptime, validity, hybrid, quota, combined
            $table->string('mikrotik_profile_name', 100)->index();
            $table->string('mikrotik_profile_id', 64)->nullable();
            $table->string('address_pool', 64)->nullable();
            $table->string('session_timeout', 32)->nullable();
            $table->string('keepalive_timeout', 32)->default('2m');
            $table->string('mac_cookie_timeout', 32)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('is_public_qris')->default(true)->index();
            $table->string('color_hex', 16)->default('#4F46E5');
            $table->boolean('is_archived')->default(false)->index();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('voucher_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_profile_id')->constrained('voucher_profiles')->cascadeOnDelete();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('batch_code', 64)->unique();
            $table->string('name', 140);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('generated_count')->default(0);
            $table->unsignedInteger('synced_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->string('prefix', 16)->default('');
            $table->unsignedTinyInteger('code_length')->default(8);
            $table->string('charset_type', 24)->default('alphanumeric'); // numeric, lowercase, alphanumeric
            $table->string('password_mode', 24)->default('same_as_username'); // same_as_username, random
            $table->string('comment', 200)->nullable();
            $table->string('status', 24)->default('completed')->index(); // queued, processing, completed, partial_failed, failed
            $table->boolean('is_simulated')->default(false)->index();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_profile_id')->constrained('voucher_profiles')->cascadeOnDelete();
            $table->foreignId('voucher_batch_id')->nullable()->constrained('voucher_batches')->nullOnDelete();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->foreignId('reseller_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('username', 64)->unique();
            $table->text('password_encrypted');
            $table->string('mikrotik_user_id', 64)->nullable()->index();

            // Strictly separated lifecycle states to avoid conflicts
            $table->string('stock_status', 24)->default('available')->index(); // available, reserved, sold, revoked
            $table->string('sync_status', 24)->default('generated')->index(); // generated, pending_sync, synced, sync_failed
            $table->string('auth_status', 24)->default('unused')->index(); // unused, active, expired, disabled

            $table->unsignedBigInteger('price_idr');
            $table->unsignedBigInteger('reseller_price_idr');
            $table->unsignedBigInteger('cost_price_idr')->default(0);
            $table->string('expiration_type', 24)->default('validity');
            $table->unsignedBigInteger('uptime_limit_seconds')->nullable();
            $table->unsignedBigInteger('validity_seconds')->nullable();
            $table->unsignedBigInteger('quota_limit_bytes')->nullable();
            $table->boolean('mac_binding')->default(false);
            $table->string('bound_mac_address', 32)->nullable();
            $table->timestamp('first_login_at')->nullable()->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->unsignedBigInteger('uptime_used_seconds')->default(0);
            $table->unsignedBigInteger('bytes_in')->default(0);
            $table->unsignedBigInteger('bytes_out')->default(0);
            $table->timestamp('sold_at')->nullable()->index();
            $table->string('comment', 200)->nullable();
            $table->boolean('is_simulated')->default(false)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['router_id', 'stock_status']);
            $table->index(['router_id', 'sync_status']);
            $table->index(['auth_status', 'expires_at']);
            $table->index(['reseller_user_id', 'stock_status']);
        });

        Schema::create('voucher_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->constrained('vouchers')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 64)->index();
            $table->text('description');
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->timestamps();
        });

        Schema::create('voucher_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('filename', 180);
            $table->string('source_format', 32)->default('mikhmon_csv');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->json('error_report')->nullable();
            $table->string('status', 24)->default('completed');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_imports');
        Schema::dropIfExists('voucher_activity_logs');
        Schema::dropIfExists('vouchers');
        Schema::dropIfExists('voucher_batches');
        Schema::dropIfExists('voucher_profiles');
    }
};
