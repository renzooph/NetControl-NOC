<?php

namespace App\Support;

use Carbon\CarbonInterface;

class Formatters
{
    public static function jakartaTime(?CarbonInterface $dt, string $format = 'd M Y H:i:s'): string
    {
        if (! $dt) {
            return 'Belum pernah';
        }

        return $dt->copy()
            ->timezone(config('netcontrol.display_timezone', 'Asia/Jakarta'))
            ->format($format).' WIB';
    }

    /**
     * Strict TRINET Mbps standardization: ALWAYS format throughput/speeds in Mbps.
     * Never returns raw Kbps, bps, or 5120k formats.
     */
    public static function formatSpeedMbps(int|float|null $bps, int $decimals = 2): string
    {
        if ($bps === null) {
            return '0.00 Mbps';
        }

        $mbps = max(0.0, ((float) $bps) / 1_000_000.0);

        return number_format($mbps, $decimals, '.', ',').' Mbps';
    }

    /**
     * Alias used across NOC cards, tables, and live widgets — strictly Mbps.
     */
    public static function rate(int|float|null $bps): string
    {
        return self::formatSpeedMbps($bps, 2);
    }

    public static function bpsToMbps(int|float|null $bps): float
    {
        if ($bps === null) {
            return 0.0;
        }

        return round(max(0.0, ((float) $bps) / 1_000_000.0), 2);
    }

    public static function kbpsToMbpsLabel(int|float|null $kbps): string
    {
        if ($kbps === null || $kbps <= 0) {
            return '0 Mbps';
        }

        $mbps = ((float) $kbps) / 1000.0;

        return self::mbpsNumber($mbps).' Mbps';
    }

    public static function mbpsNumber(float $mbps): string
    {
        $rounded = round($mbps, 2);
        if (abs($rounded - round($rounded)) < 0.001) {
            return (string) (int) round($rounded);
        }

        return rtrim(rtrim(number_format($rounded, 2, '.', ''), '0'), '.');
    }

    /**
     * Format traffic volume strictly in B/KB/MB/GB/TB (never mixed with rate).
     */
    public static function bytes(int|float|null $bytes): string
    {
        if ($bytes === null) {
            return '0 B';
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
