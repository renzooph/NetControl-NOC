<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bandwidth_policies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 120)->unique();
            $table->string('scope', 32)->index(); // global, per_user, per_device
            $table->string('policy_type', 32)->default('fair_usage'); // fair_usage, max_bandwidth, guaranteed, priority, scheduled, boost
            $table->unsignedInteger('download_limit_kbps');
            $table->unsignedInteger('upload_limit_kbps');
            $table->unsignedInteger('min_download_kbps')->nullable();
            $table->unsignedInteger('min_upload_kbps')->nullable();
            $table->unsignedInteger('burst_download_kbps')->nullable();
            $table->unsignedInteger('burst_upload_kbps')->nullable();
            $table->unsignedTinyInteger('priority')->default(5); // RouterOS 1 (highest) to 8 (lowest)
            $table->string('queue_strategy', 32)->default('parent_child_queue'); // simple_queue, queue_tree_pcq, parent_child_queue
            $table->boolean('schedule_enabled')->default(false);
            $table->json('schedule_days')->nullable();
            $table->string('schedule_start_time', 10)->nullable();
            $table->string('schedule_end_time', 10)->nullable();
            $table->timestamp('boost_expires_at')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('bandwidth_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bandwidth_policy_id')->constrained('bandwidth_policies')->cascadeOnDelete();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->cascadeOnDelete();
            $table->foreignId('client_device_id')->nullable()->constrained('client_devices')->cascadeOnDelete();
            $table->json('target_addresses')->nullable();
            $table->string('router_queue_id', 64)->nullable();
            $table->string('router_queue_name', 120)->nullable()->index();
            $table->string('sync_status', 32)->default('pending')->index(); // pending, applied, simulated, failed, out_of_sync
            $table->text('preview_config')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('applied_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('bandwidth_samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained('routers')->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->foreignId('client_device_id')->nullable()->constrained('client_devices')->nullOnDelete();
            $table->string('accounting_source', 32)->default('simulated'); // queue_counter, flow, simulated
            $table->unsignedBigInteger('download_bps')->default(0);
            $table->unsignedBigInteger('upload_bps')->default(0);
            $table->unsignedBigInteger('download_bytes_delta')->default(0);
            $table->unsignedBigInteger('upload_bytes_delta')->default(0);
            $table->boolean('is_simulated')->default(true);
            $table->timestamp('sampled_at')->index();
            $table->timestamps();
            $table->index(['client_id', 'sampled_at']);
            $table->index(['client_device_id', 'sampled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bandwidth_samples');
        Schema::dropIfExists('bandwidth_assignments');
        Schema::dropIfExists('bandwidth_policies');
    }
};
