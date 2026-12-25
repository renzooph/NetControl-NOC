<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('traffic_samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained('routers')->cascadeOnDelete();
            $table->foreignId('network_interface_id')->nullable()->constrained('network_interfaces')->nullOnDelete();
            $table->string('interface_name', 64)->index();
            $table->unsignedBigInteger('download_bps')->default(0);
            $table->unsignedBigInteger('upload_bps')->default(0);
            $table->unsignedBigInteger('rx_bytes_delta')->default(0);
            $table->unsignedBigInteger('tx_bytes_delta')->default(0);
            $table->decimal('utilization_percent', 5, 2)->default(0);
            $table->boolean('is_simulated')->default(true);
            $table->timestamp('sampled_at')->index();
            $table->timestamps();
            $table->index(['router_id', 'interface_name', 'sampled_at']);
        });

        Schema::create('router_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained('routers')->cascadeOnDelete();
            $table->decimal('cpu_load_percent', 5, 2)->default(0);
            $table->unsignedBigInteger('memory_used_bytes')->default(0);
            $table->unsignedBigInteger('memory_total_bytes')->default(0);
            $table->decimal('memory_used_percent', 5, 2)->default(0);
            $table->unsignedBigInteger('uptime_seconds')->default(0);
            $table->decimal('temperature_c', 5, 2)->nullable();
            $table->unsignedInteger('active_connections')->default(0);
            $table->unsignedInteger('online_clients_count')->default(0);
            $table->unsignedInteger('offline_clients_count')->default(0);
            $table->boolean('is_simulated')->default(true);
            $table->timestamp('sampled_at')->index();
            $table->timestamps();
            $table->index(['router_id', 'sampled_at']);
        });

        Schema::create('device_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_device_id')->constrained('network_devices')->cascadeOnDelete();
            $table->string('status', 32);
            $table->decimal('latency_ms', 8, 2)->nullable();
            $table->decimal('packet_loss_percent', 5, 2)->nullable();
            $table->decimal('cpu_percent', 5, 2)->nullable();
            $table->decimal('memory_percent', 5, 2)->nullable();
            $table->boolean('is_simulated')->default(true);
            $table->timestamp('sampled_at')->index();
            $table->timestamps();
        });

        Schema::create('latency_samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->string('target_host', 120)->index();
            $table->string('target_label', 120);
            $table->decimal('latency_ms', 8, 2)->nullable();
            $table->decimal('packet_loss_percent', 5, 2)->default(0);
            $table->boolean('is_reachable')->default(true);
            $table->boolean('is_simulated')->default(true);
            $table->timestamp('sampled_at')->index();
            $table->timestamps();
        });

        Schema::create('network_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->foreignId('network_device_id')->nullable()->constrained('network_devices')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('event_type', 64)->index();
            $table->string('severity', 32)->default('info')->index(); // info, warning, critical
            $table->string('category', 32)->default('connectivity')->index();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->json('context')->nullable();
            $table->boolean('is_simulated')->default(true);
            $table->timestamp('occurred_at')->index();
            $table->timestamps();
        });

        Schema::create('traffic_aggregates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained('routers')->cascadeOnDelete();
            $table->string('period_type', 16)->index(); // hourly, daily, weekly, monthly
            $table->timestamp('period_start')->index();
            $table->timestamp('period_end');
            $table->unsignedBigInteger('total_download_bytes')->default(0);
            $table->unsignedBigInteger('total_upload_bytes')->default(0);
            $table->unsignedBigInteger('avg_download_bps')->default(0);
            $table->unsignedBigInteger('avg_upload_bps')->default(0);
            $table->unsignedBigInteger('peak_download_bps')->default(0);
            $table->unsignedBigInteger('peak_upload_bps')->default(0);
            $table->decimal('avg_latency_ms', 8, 2)->nullable();
            $table->decimal('avg_packet_loss_percent', 5, 2)->nullable();
            $table->string('accounting_source', 32)->default('simulated');
            $table->boolean('is_simulated')->default(true);
            $table->timestamps();
            $table->unique(['router_id', 'period_type', 'period_start']);
        });

        Schema::create('usage_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained('routers')->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->foreignId('client_device_id')->nullable()->constrained('client_devices')->nullOnDelete();
            $table->date('period_date')->index();
            $table->unsignedBigInteger('total_download_bytes')->default(0);
            $table->unsignedBigInteger('total_upload_bytes')->default(0);
            $table->unsignedBigInteger('avg_download_bps')->default(0);
            $table->unsignedBigInteger('peak_download_bps')->default(0);
            $table->string('accounting_source', 32)->default('simulated');
            $table->boolean('is_simulated')->default(true);
            $table->timestamps();
            $table->index(['period_date', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_summaries');
        Schema::dropIfExists('traffic_aggregates');
        Schema::dropIfExists('network_events');
        Schema::dropIfExists('latency_samples');
        Schema::dropIfExists('device_metrics');
        Schema::dropIfExists('router_metrics');
        Schema::dropIfExists('traffic_samples');
    }
};
