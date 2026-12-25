<?php

namespace App\Services\Monitoring;

use App\Models\Alert;
use App\Models\ClientDevice;
use App\Models\LatencySample;
use App\Models\NetworkInterface;
use App\Models\Router;
use App\Models\RouterMetric;
use App\Models\VpnConnection;

class PrometheusMetricsService
{
    public function render(): string
    {
        $lines = [];
        $routers = Router::query()->get();

        $lines[] = '# HELP netcontrol_router_up Router reachability (1=reachable, 0=unreachable).';
        $lines[] = '# TYPE netcontrol_router_up gauge';
        $lines[] = '# HELP netcontrol_router_simulated Whether router metrics are simulated (1=mock, 0=hardware).';
        $lines[] = '# TYPE netcontrol_router_simulated gauge';
        $lines[] = '# HELP netcontrol_router_cpu_load_percent Router CPU utilization percentage.';
        $lines[] = '# TYPE netcontrol_router_cpu_load_percent gauge';
        $lines[] = '# HELP netcontrol_router_memory_used_percent Router RAM utilization percentage.';
        $lines[] = '# TYPE netcontrol_router_memory_used_percent gauge';
        $lines[] = '# HELP netcontrol_router_uptime_seconds Router uptime in seconds.';
        $lines[] = '# TYPE netcontrol_router_uptime_seconds counter';
        $lines[] = '# HELP netcontrol_interface_rx_bps Interface download traffic rate in bits per second.';
        $lines[] = '# TYPE netcontrol_interface_rx_bps gauge';
        $lines[] = '# HELP netcontrol_interface_tx_bps Interface upload traffic rate in bits per second.';
        $lines[] = '# TYPE netcontrol_interface_tx_bps gauge';
        $lines[] = '# HELP netcontrol_clients_online Online network devices count.';
        $lines[] = '# TYPE netcontrol_clients_online gauge';
        $lines[] = '# HELP netcontrol_internet_latency_ms Internet probe latency in milliseconds.';
        $lines[] = '# TYPE netcontrol_internet_latency_ms gauge';
        $lines[] = '# HELP netcontrol_internet_packet_loss_percent Internet probe packet loss percentage.';
        $lines[] = '# TYPE netcontrol_internet_packet_loss_percent gauge';
        $lines[] = '# HELP netcontrol_alerts_active Active alerts count by severity.';
        $lines[] = '# TYPE netcontrol_alerts_active gauge';
        $lines[] = '# HELP netcontrol_vpn_peer_up WireGuard peer connection status (1=connected/simulated, 0=disconnected).';
        $lines[] = '# TYPE netcontrol_vpn_peer_up gauge';

        foreach ($routers as $router) {
            $labels = sprintf(
                'router="%s",driver="%s",simulated="%s"',
                $this->escape($router->name),
                $this->escape($router->driver),
                $router->isMockMode() ? 'true' : 'false'
            );

            $isUp = in_array($router->status, ['connected', 'simulated'], true) ? 1 : 0;
            $lines[] = "netcontrol_router_up{{$labels}} {$isUp}";
            $lines[] = "netcontrol_router_simulated{{$labels}} ".($router->isMockMode() ? 1 : 0);
            $lines[] = "netcontrol_router_uptime_seconds{{$labels}} ".(int) $router->uptime_seconds;

            $latestMetric = RouterMetric::query()->where('router_id', $router->id)->latest('sampled_at')->first();
            if ($latestMetric) {
                $lines[] = "netcontrol_router_cpu_load_percent{{$labels}} {$latestMetric->cpu_load_percent}";
                $lines[] = "netcontrol_router_memory_used_percent{{$labels}} {$latestMetric->memory_used_percent}";
            }

            $online = ClientDevice::query()->where('router_id', $router->id)->where('is_online', true)->count();
            $lines[] = "netcontrol_clients_online{{$labels}} {$online}";

            $interfaces = NetworkInterface::query()->where('router_id', $router->id)->get();
            foreach ($interfaces as $iface) {
                $iLabels = $labels.sprintf(',interface="%s",role="%s"', $this->escape($iface->name), $this->escape($iface->role));
                $lines[] = "netcontrol_interface_rx_bps{{$iLabels}} ".(int) $iface->rx_bps;
                $lines[] = "netcontrol_interface_tx_bps{{$iLabels}} ".(int) $iface->tx_bps;
            }

            $latency = LatencySample::query()->where('router_id', $router->id)->latest('sampled_at')->first();
            if ($latency) {
                $tLabels = $labels.sprintf(',target="%s"', $this->escape($latency->target_host));
                if ($latency->latency_ms !== null) {
                    $lines[] = "netcontrol_internet_latency_ms{{$tLabels}} {$latency->latency_ms}";
                }
                $lines[] = "netcontrol_internet_packet_loss_percent{{$tLabels}} {$latency->packet_loss_percent}";
            }
        }

        foreach (['info', 'warning', 'critical'] as $sev) {
            $count = Alert::query()->where('status', 'active')->where('severity', $sev)->count();
            $lines[] = "netcontrol_alerts_active{severity=\"{$sev}\"} {$count}";
        }

        foreach (VpnConnection::query()->get() as $peer) {
            $up = in_array($peer->status, ['connected', 'simulated'], true) ? 1 : 0;
            $pLabels = sprintf(
                'peer="%s",role="%s",vpn_ip="%s",simulated="%s"',
                $this->escape($peer->name),
                $this->escape($peer->peer_role),
                $this->escape($peer->vpn_ip),
                $peer->is_simulated ? 'true' : 'false'
            );
            $lines[] = "netcontrol_vpn_peer_up{{$pLabels}} {$up}";
        }

        return implode("\n", $lines)."\n";
    }

    protected function escape(string $value): string
    {
        return str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], $value);
    }
}
