<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('family_packages')) {
            return;
        }

        // Safely update only default/jargon-containing package descriptions, leaving custom admin edits untouched.
        DB::table('family_packages')
            ->where('slug', 'trinet-home-lite')
            ->where(function ($q) {
                $q->where('description', 'Ideal untuk keluarga kecil, belajar online, browsing, dan streaming HD tanpa buffer.')
                    ->orWhere('description', 'like', '%tanpa buffer%');
            })
            ->update([
                'description' => 'Pas untuk keluarga kecil atau kos. Lancar dipakai belajar online, scrolling, dan nonton video HD.',
                'updated_at' => now(),
            ]);

        DB::table('family_packages')
            ->where('slug', 'trinet-home-family')
            ->where('description', 'Paket favorit rumah tangga: stabil untuk gaming kompetitif, meeting WFH, dan Smart TV bersamaan.')
            ->update([
                'description' => 'Paket favorit di rumah: nyaman untuk mabar, kerja dari rumah, dan nonton Smart TV barengan.',
                'updated_at' => now(),
            ]);

        DB::table('family_packages')
            ->where('slug', 'trinet-home-pro')
            ->where(function ($q) {
                $q->where('description', 'Kecepatan tinggi dengan prioritas CAKE Anti-Lag QoS untuk keluarga besar, kreator, dan usaha rumahan.')
                    ->orWhere('description', 'like', '%CAKE%')
                    ->orWhere('description', 'like', '%QoS%');
            })
            ->update([
                'description' => 'Kecepatan ekstra kencang dan stabil untuk rumah ramai, bikin konten, atau usaha rumahan.',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Intentional no-op: reverting copywriting could overwrite customized production descriptions.
    }
};
