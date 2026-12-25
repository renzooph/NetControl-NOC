<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 120)->unique();
            $table->string('email', 160)->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 32)->default('active')->index(); // active, suspended
            $table->string('priority', 32)->default('normal'); // high, normal, low
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspended_reason')->nullable();
            $table->boolean('is_simulated')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('client_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->string('name', 120);
            $table->string('hostname', 120)->nullable();
            $table->string('mac_address', 32)->unique();
            $table->string('ip_address', 45)->nullable()->index();
            $table->string('device_type', 32)->default('other'); // smartphone, laptop, tablet, desktop, tv, iot, other
            $table->string('connection_type', 32)->default('wifi'); // wifi, ethernet, unknown
            $table->boolean('is_known')->default(true)->index();
            $table->boolean('is_online')->default(false)->index();
            $table->string('online_source', 32)->default('none'); // arp_and_traffic, arp_only, dhcp_only, simulated, none
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamp('last_traffic_at')->nullable();
            $table->unsignedBigInteger('download_bps')->default(0);
            $table->unsignedBigInteger('upload_bps')->default(0);
            $table->unsignedBigInteger('total_download_bytes')->default(0);
            $table->unsignedBigInteger('total_upload_bytes')->default(0);
            $table->boolean('is_simulated')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ip_leases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained('routers')->cascadeOnDelete();
            $table->foreignId('client_device_id')->nullable()->constrained('client_devices')->nullOnDelete();
            $table->string('mac_address', 32)->index();
            $table->string('ip_address', 45)->index();
            $table->string('hostname', 120)->nullable();
            $table->string('server_name', 64)->nullable();
            $table->string('status', 32)->default('bound'); // bound, waiting, expired, offered
            $table->boolean('is_dynamic')->default(true);
            $table->string('expires_after', 64)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->boolean('is_simulated')->default(true);
            $table->timestamps();
            $table->unique(['router_id', 'mac_address', 'ip_address']);
        });

        Schema::create('device_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_device_id')->constrained('client_devices')->cascadeOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->string('connection_type', 32)->default('wifi');
            $table->timestamp('connected_at')->index();
            $table->timestamp('disconnected_at')->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->unsignedBigInteger('rx_bytes')->default(0);
            $table->unsignedBigInteger('tx_bytes')->default(0);
            $table->boolean('is_simulated')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_connections');
        Schema::dropIfExists('ip_leases');
        Schema::dropIfExists('client_devices');
        Schema::dropIfExists('clients');
    }
};
