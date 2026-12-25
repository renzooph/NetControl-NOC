<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 120)->unique();
            $table->string('event_type', 64)->index();
            $table->string('metric', 64)->nullable();
            $table->string('operator', 16)->default('gte');
            $table->decimal('threshold_value', 10, 2)->nullable();
            $table->string('severity', 32)->default('warning'); // info, warning, critical
            $table->unsignedInteger('cooldown_minutes')->default(15);
            $table->unsignedInteger('failure_threshold')->default(3);
            $table->boolean('notify_on_recovery')->default(true);
            $table->boolean('is_enabled')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_rule_id')->nullable()->constrained('alert_rules')->nullOnDelete();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('dedup_key', 160)->index();
            $table->string('event_type', 64)->index();
            $table->string('severity', 32)->default('warning')->index();
            $table->string('status', 32)->default('active')->index(); // active, acknowledged, resolved
            $table->string('title', 180);
            $table->text('message');
            $table->json('context')->nullable();
            $table->unsignedInteger('occurrence_count')->default(1);
            $table->boolean('is_simulated')->default(true);
            $table->timestamp('triggered_at')->index();
            $table->timestamp('last_notified_at')->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notification_channels', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('type', 32)->index(); // telegram, email, webhook
            $table->text('config_encrypted')->nullable();
            $table->boolean('is_enabled')->default(false);
            $table->string('min_severity', 32)->default('warning');
            $table->boolean('notify_on_recovery')->default(true);
            $table->timestamp('last_tested_at')->nullable();
            $table->string('last_test_status', 32)->nullable();
            $table->timestamps();
        });

        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notification_channel_id')->constrained('notification_channels')->cascadeOnDelete();
            $table->foreignId('alert_id')->nullable()->constrained('alerts')->nullOnDelete();
            $table->string('event_type', 64);
            $table->string('recipient', 160)->nullable();
            $table->text('payload');
            $table->string('status', 32)->default('sent')->index(); // sent, failed, suppressed, simulated
            $table->text('response_body')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('remote_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained('routers')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action_type', 64)->index(); // reboot, backup, restore, apply_queue, remove_queue, suspend_client, restore_client, test_connection, sync_state
            $table->string('status', 32)->default('pending')->index(); // pending, running, verifying, succeeded, failed, simulated, blocked
            $table->boolean('requires_confirmation')->default(false);
            $table->timestamp('confirmed_at')->nullable();
            $table->json('parameters')->nullable();
            $table->text('preview_payload')->nullable();
            $table->string('verification_status', 32)->default('pending'); // pending, verified, failed, not_applicable
            $table->text('verification_notes')->nullable();
            $table->boolean('is_simulated')->default(true);
            $table->timestamp('executed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('remote_action_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('remote_action_id')->constrained('remote_actions')->cascadeOnDelete();
            $table->string('step', 80);
            $table->string('level', 16)->default('info'); // info, warning, error
            $table->text('message');
            $table->json('details')->nullable();
            $table->timestamp('logged_at');
            $table->timestamps();
        });

        Schema::create('router_backups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained('routers')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('backup_type', 32)->default('manual'); // manual, scheduled, pre_restore
            $table->string('format', 32)->default('rsc_sanitized'); // rsc_sanitized, binary, mock_snapshot
            $table->string('filename', 180);
            $table->string('storage_path', 255);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('checksum_sha256', 64)->nullable();
            $table->string('status', 32)->default('completed')->index(); // completed, failed, simulated
            $table->boolean('contains_secrets')->default(false);
            $table->boolean('is_simulated')->default(true);
            $table->text('notes')->nullable();
            $table->timestamp('backed_up_at')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('configuration_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('change_type', 64)->index();
            $table->string('summary', 200);
            $table->json('before_state')->nullable();
            $table->json('after_state')->nullable();
            $table->string('applied_via', 32)->default('dashboard'); // dashboard, api, simulation
            $table->string('status', 32)->default('applied'); // applied, simulated, reverted, failed
            $table->timestamp('applied_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('configuration_changes');
        Schema::dropIfExists('router_backups');
        Schema::dropIfExists('remote_action_logs');
        Schema::dropIfExists('remote_actions');
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('notification_channels');
        Schema::dropIfExists('alerts');
        Schema::dropIfExists('alert_rules');
    }
};
