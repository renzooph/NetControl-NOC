<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('telegram_users')) {
            Schema::create('telegram_users', function (Blueprint $table) {
                $table->id();
                $table->string('telegram_chat_id', 64)->unique();
                $table->string('telegram_username', 120)->nullable()->index();
                $table->string('full_name', 160)->nullable();
                $table->string('role', 24)->default('customer')->index(); // customer, admin
                $table->foreignId('family_member_id')->nullable()->constrained('family_members')->nullOnDelete();
                $table->string('phone_wa', 40)->nullable();
                $table->string('state', 64)->nullable()->index();
                $table->jsonb('state_payload')->nullable();
                $table->boolean('notifications_enabled')->default(true);
                $table->timestamp('last_interaction_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('telegram_logs')) {
            Schema::create('telegram_logs', function (Blueprint $table) {
                $table->id();
                $table->string('direction', 16)->index(); // inbound, outbound
                $table->string('telegram_chat_id', 64)->nullable()->index();
                $table->string('event_type', 64)->index();
                $table->string('command_or_action', 120)->nullable();
                $table->jsonb('payload_summary')->nullable();
                $table->string('status', 16)->default('ok')->index(); // ok, failed
                $table->text('error_message')->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_logs');
        Schema::dropIfExists('telegram_users');
    }
};
