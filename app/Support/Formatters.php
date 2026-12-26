<?php

namespace App\Support;

use Carbon\CarbonInterface;

class Formatters
{
    public static function jakartaTime(?CarbonInterface $dt, string $format = 'd M Y H:i:s'): string
    {
        if (! $dt) {
            return 'Never';
        }

        return $dt->copy()
            ->timezone(config('netcontrol.display_timezone', 'Asia/Jakarta'))
            ->format($format).' WIB';
    }

    /**
     * Format traffic rate strictly in bps/Kbps/Mbps/Gbps (never mixed with volume).
     */
    public static function rate(int|float|null $bps): string
    {
        if ($bps === null) {
            return 'N/A';
        }

        if ($bps >= 1_000_000_000) {
            return number_format($bps / 1_000_000_000, 2).' Gbps';
        }

        if ($bps >= 1_000_000) {
            return number_format($bps / 1_000_000, 2).' Mbps';
        }

        if ($bps >= 1_000) {
            return number_format($bps / 1_000, 1).' Kbps';
        }

        return number_format($bps, 0).' bps';
    }

    public static function bpsToMbps(int|float|null $bps): float
    {
        if ($bps === null) {
            return 0.0;
        }

        return round($bps / 1_000_000, 2);
    }

    /**
     * Format traffic volume strictly in B/KB/MB/GB/TB (never mixed with rate).
     */
    public static function bytes(int|float|null $bytes): string
    {
        if ($bytes === null) {
            return 'N/A';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) max(0, $bytes);
        $index = 0;

        while ($value >= 1024 && $index < count($units) - 1) {
            $value /= 1024;
            $index++;
        }

        return number_format($value, $index >= 2 ? 2 : 0).' '.$units[$index];
    }

    public static function uptime(?int $seconds): string
    {
        if (! $seconds || $seconds <= 0) {
            return '0m';
        }

        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        $parts = [];
        if ($days > 0) {
            $parts[] = "{$days}d";
        }
        if ($hours > 0 || $days > 0) {
            $parts[] = "{$hours}h";
        }
        $parts[] = "{$minutes}m";

        return implode(' ', $parts);
    }

    public static function rupiah(int|float|null $amount): string
    {
        if ($amount === null) {
            return 'Rp 0';
        }

        $neg = $amount < 0 ? '-' : '';

        return $neg.'Rp '.number_format(abs((int) round($amount)), 0, ',', '.');
    }

    public static function duration(?int $seconds): string
    {
        if (! $seconds || $seconds <= 0) {
            return 'Unlimited';
        }

        if ($seconds % 86400 === 0) {
            return ($seconds / 86400).' Hari';
        }
        if ($seconds % 3600 === 0) {
            return ($seconds / 3600).' Jam';
        }
        if ($seconds % 60 === 0) {
            return ($seconds / 60).' Menit';
        }

        return self::uptime($seconds);
    }
}
