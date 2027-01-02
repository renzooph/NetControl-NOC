<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('voucher_orders')) {
            Schema::table('voucher_orders', function (Blueprint $table) {
                if (! Schema::hasColumn('voucher_orders', 'gateway_provider')) {
                    $table->string('gateway_provider', 40)->nullable()->index()->after('payment_gateway_id');
                }
                if (! Schema::hasColumn('voucher_orders', 'total_paid_idr')) {
                    $table->unsignedBigInteger('total_paid_idr')->nullable()->after('gateway_fee_idr');
                }
                if (! Schema::hasColumn('voucher_orders', 'net_amount_idr')) {
                    $table->unsignedBigInteger('net_amount_idr')->nullable()->after('total_paid_idr');
                }
                if (! Schema::hasColumn('voucher_orders', 'payment_link')) {
                    $table->string('payment_link', 500)->nullable()->after('qris_image_url');
                }
            });
        }

        if (Schema::hasTable('family_invoices')) {
            Schema::table('family_invoices', function (Blueprint $table) {
                if (! Schema::hasColumn('family_invoices', 'fee_idr')) {
                    $table->unsignedBigInteger('fee_idr')->default(0)->after('amount_idr');
                }
                if (! Schema::hasColumn('family_invoices', 'total_paid_idr')) {
                    $table->unsignedBigInteger('total_paid_idr')->nullable()->after('fee_idr');
                }
                if (! Schema::hasColumn('family_invoices', 'net_amount_idr')) {
                    $table->unsignedBigInteger('net_amount_idr')->nullable()->after('total_paid_idr');
                }
                if (! Schema::hasColumn('family_invoices', 'qris_image_url')) {
                    $table->string('qris_image_url', 500)->nullable()->after('qris_payload');
                }
                if (! Schema::hasColumn('family_invoices', 'payment_link')) {
                    $table->string('payment_link', 500)->nullable()->after('payment_url');
                }
                if (! Schema::hasColumn('family_invoices', 'payment_expires_at')) {
                    $table->timestamp('payment_expires_at')->nullable()->after('payment_link');
                }
            });
        }

        if (Schema::hasTable('payment_gateways')) {
            $exists = DB::table('payment_gateways')->where('provider', 'meldapay')->exists();
            if (! $exists) {
                $appUrl = rtrim((string) config('app.url', 'https://trinet.web.id'), '/');
                DB::table('payment_gateways')->insert([
                    'provider' => 'meldapay',
                    'display_name' => 'MeldaPay (QRIS Otomatis)',
                    'environment' => 'production',
                    'merchant_id' => null,
                    'credentials_encrypted' => null,
                    'callback_url' => "{$appUrl}/api/webhooks/meldapay",
                    'min_amount_idr' => 1000,
                    'max_amount_idr' => 10000000,
                    'fee_flat_idr' => 0,
                    'fee_percent' => 0,
                    'is_active' => false,
                    'is_default' => false,
                    'is_configured' => false,
                    'config_notes' => 'QRIS otomatis via MeldaPay (https://meldapay.com). Mendukung API Key production & sandbox (SBX_).',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('voucher_orders')) {
            $dropVoucherCols = array_values(array_filter(
                ['gateway_provider', 'total_paid_idr', 'net_amount_idr', 'payment_link'],
                fn (string $col) => Schema::hasColumn('voucher_orders', $col)
            ));
            if (! empty($dropVoucherCols)) {
                Schema::table('voucher_orders', function (Blueprint $table) use ($dropVoucherCols) {
                    $table->dropColumn($dropVoucherCols);
                });
            }
        }

        if (Schema::hasTable('family_invoices')) {
            $dropFamilyCols = array_values(array_filter(
                ['fee_idr', 'total_paid_idr', 'net_amount_idr', 'qris_image_url', 'payment_link', 'payment_expires_at'],
                fn (string $col) => Schema::hasColumn('family_invoices', $col)
            ));
            if (! empty($dropFamilyCols)) {
                Schema::table('family_invoices', function (Blueprint $table) use ($dropFamilyCols) {
                    $table->dropColumn($dropFamilyCols);
                });
            }
        }
    }
};
