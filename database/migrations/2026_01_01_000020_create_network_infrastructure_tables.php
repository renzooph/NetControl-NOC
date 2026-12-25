<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('routers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('model', 120)->default('MikroTik hEX Refresh E50UG');
            $table->string('identity', 120)->nullable();
            $table->string('driver', 32)->default('mock')->index();
            $table->string('host', 255)->default('10.70.0.2');
            $table->string('vpn_ip', 45)->default('10.70.0.2');
            $table->string('lan_ip', 45)->default('192.168.88.1');
            $table->unsignedInteger('rest_port')->default(443);
            $table->boolean('use_https')->default(true);
            $table->boolean('verify_ssl')->default(false);
            $table->unsignedInteger('timeout_seconds')->default(10);
            $table->string('monitor_username', 100)->nullable();
            $table->text('monitor_password_encrypted')->nullable();
            $table->string('control_username', 100)->nullable();
            $table->text('control_password_encrypted')->nullable();
            $table->string('wan_interface', 64)->default('ether1');
            $table->string('lan_interface', 64)->default('bridge');
            $table->string('wg_interface', 64)->default('wg-noc');
            $table->string('status', 32)->default('not_connected')->index();
            $table->boolean('is_simulated')->default(true);
            $table->boolean('is_primary')->default(true);
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_failure_at')->nullable();
            $table->text('last_error')->nullable();
            $table->string('ros_version', 64)->nullable();
            $table->string('board_name', 120)->nullable();
            $table->string('architecture', 64)->nullable();
            $table->unsignedBigInteger('uptime_seconds')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('network_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->string('name', 120);
            $table->string('device_type', 32)->index(); // ont, router, ap, switch, other
            $table->string('vendor', 80)->nullable();
            $table->string('model', 120)->nullable();
            $table->string('ip_address', 45)->nullable()->index();
            $table->string('mac_address', 32)->nullable();
            $table->string('monitoring_method', 32)->default('icmp'); // api, icmp, snmp, http, none
            $table->string('monitoring_capability', 32)->default('limited'); // full, limited, unsupported
            $table->string('status', 32)->default('unknown')->index();
            $table->boolean('is_simulated')->default(true);
            $table->decimal('latency_ms', 8, 2)->nullable();
            $table->decimal('packet_loss_percent', 5, 2)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('network_interfaces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained('routers')->cascadeOnDelete();
            $table->string('name', 64);
            $table->string('type', 32)->default('ether');
            $table->string('role', 32)->default('other')->index(); // wan, lan, vpn, bridge, other
            $table->string('mac_address', 32)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('status', 32)->default('down');
            $table->boolean('running')->default(false);
            $table->string('link_speed', 32)->nullable();
            $table->unsignedBigInteger('rx_bps')->default(0);
            $table->unsignedBigInteger('tx_bps')->default(0);
            $table->unsignedBigInteger('rx_bytes_total')->default(0);
            $table->unsignedBigInteger('tx_bytes_total')->default(0);
            $table->unsignedBigInteger('rx_packets')->default(0);
            $table->unsignedBigInteger('tx_packets')->default(0);
            $table->unsignedBigInteger('rx_errors')->default(0);
            $table->unsignedBigInteger('tx_errors')->default(0);
            $table->boolean('is_simulated')->default(true);
            $table->timestamp('last_polled_at')->nullable();
            $table->timestamps();
            $table->unique(['router_id', 'name']);
        });

        Schema::create('vpn_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->string('name', 120);
            $table->string('interface_name', 64)->default('wg0');
            $table->string('peer_role', 32)->index(); // vps, mikrotik, admin_laptop, admin_smartphone, other
            $table->string('vpn_ip', 45)->unique();
            $table->string('endpoint', 120)->nullable();
            $table->string('public_key', 128)->nullable();
            $table->string('allowed_ips', 255)->nullable();
            $table->string('status', 32)->default('disconnected')->index();
            $table->boolean('is_simulated')->default(true);
            $table->timestamp('last_handshake_at')->nullable();
            $table->unsignedBigInteger('rx_bytes')->default(0);
            $table->unsignedBigInteger('tx_bytes')->default(0);
            $table->unsignedInteger('keepalive_seconds')->default(25);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vpn_connections');
        Schema::dropIfExists('network_interfaces');
        Schema::dropIfExists('network_devices');
        Schema::dropIfExists('routers');
    }
};
