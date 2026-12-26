<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routers', function (Blueprint $table) {
            $table->timestamp('last_successful_sync_at')->nullable()->after('last_seen_at');
            $table->timestamp('circuit_open_until')->nullable()->after('consecutive_failures');
            $table->string('tls_ca_cert_path', 255)->nullable()->after('verify_ssl');
            $table->string('hotspot_dns_name', 120)->nullable()->after('wg_interface');
            $table->string('wifi_ssid', 80)->nullable()->after('hotspot_dns_name');
        });

        Schema::create('router_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained('routers')->cascadeOnDelete();
            $table->string('operation', 64)->index();
            $table->string('entity_type', 64)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('status', 24)->default('pending')->index(); // pending, running, succeeded, failed, retrying
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(3);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->json('request_summary')->nullable();
            $table->json('response_summary')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('next_retry_at')->nullable()->index();
            $table->timestamp('completed_at')->nullable();
            $table->boolean('is_simulated')->default(false);
            $table->timestamps();
            $table->index(['entity_type', 'entity_id']);
        });

        Schema::create('walled_garden_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained('routers')->cascadeOnDelete();
            $table->string('domain', 180);
            $table->string('category', 32)->default('noc'); // noc, portal, payment_gateway, supporting
            $table->string('action', 16)->default('allow'); // allow, deny
            $table->string('mikrotik_id', 64)->nullable();
            $table->string('sync_status', 24)->default('pending')->index(); // pending, synced, failed, simulated
            $table->timestamp('last_verified_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['router_id', 'domain']);
        });

        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 64)->unique();
            $table->string('channel', 24)->default('telegram'); // telegram, whatsapp, both
            $table->string('name', 120);
            $table->text('body_template');
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('customer_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 24)->index(); // telegram, whatsapp
            $table->string('recipient', 120);
            $table->string('event_key', 64)->index();
            $table->text('body');
            $table->string('status', 24)->default('queued')->index(); // queued, sent, failed, unconfigured
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        // RT/RW Net Monthly Subscriptions & Billing (integrated with existing clients table)
        Schema::create('service_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->string('name', 120);
            $table->string('code', 64)->unique();
            $table->string('service_type', 24)->default('pppoe')->index(); // pppoe, static_ip, hotspot
            $table->unsignedBigInteger('price_idr');
            $table->unsignedSmallInteger('billing_cycle_days')->default(30);
            $table->unsignedInteger('download_kbps')->default(10000);
            $table->unsignedInteger('upload_kbps')->default(5000);
            $table->string('mikrotik_profile', 100)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('customer_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('service_plan_id')->constrained('service_plans')->restrictOnDelete();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->string('service_type', 24)->default('pppoe')->index(); // pppoe, static_ip, hotspot
            $table->string('username', 80)->nullable()->index();
            $table->text('password_encrypted')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('mac_address', 32)->nullable();
            $table->text('address')->nullable();
            $table->date('installation_date')->nullable();
            $table->unsignedTinyInteger('due_day')->default(10);
            $table->date('next_due_date')->nullable()->index();
            $table->string('status', 24)->default('active')->index(); // active, isolated, suspended, terminated
            $table->timestamp('isolated_at')->nullable();
            $table->text('technician_notes')->nullable();
            $table->string('mikrotik_secret_id', 64)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('billing_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 64)->unique();
            $table->foreignId('customer_subscription_id')->constrained('customer_subscriptions')->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('service_plan_id')->constrained('service_plans')->restrictOnDelete();
            $table->string('billing_period', 16)->index(); // e.g., 2026-12
            $table->unsignedBigInteger('amount_idr');
            $table->unsignedBigInteger('discount_idr')->default(0);
            $table->unsignedBigInteger('total_idr');
            $table->unsignedBigInteger('paid_amount_idr')->default(0);
            $table->date('due_date')->index();
            $table->string('status', 24)->default('unpaid')->index(); // unpaid, partial, paid, overdue, cancelled
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_method', 32)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['customer_subscription_id', 'billing_period']);
        });

        Schema::create('billing_plan_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_subscription_id')->constrained('customer_subscriptions')->cascadeOnDelete();
            $table->foreignId('from_plan_id')->nullable()->constrained('service_plans')->nullOnDelete();
            $table->foreignId('to_plan_id')->constrained('service_plans')->restrictOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 200)->nullable();
            $table->timestamp('changed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_plan_histories');
        Schema::dropIfExists('billing_invoices');
        Schema::dropIfExists('customer_subscriptions');
        Schema::dropIfExists('service_plans');
        Schema::dropIfExists('customer_notifications');
        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('walled_garden_entries');
        Schema::dropIfExists('router_sync_logs');

        Schema::table('routers', function (Blueprint $table) {
            $table->dropColumn(['last_successful_sync_at', 'circuit_open_until', 'tls_ca_cert_path', 'hotspot_dns_name', 'wifi_ssid']);
        });
    }
};
