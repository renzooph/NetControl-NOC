<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Network Provider Driver
    |--------------------------------------------------------------------------
    | Supported: "mock", "mikrotik"
    | Always defaults to "mock" until physical MikroTik hardware is connected
    | over WireGuard VPN and validated.
    */
    'driver' => env('NETWORK_DRIVER', 'mock'),

    /*
    |--------------------------------------------------------------------------
    | Display Timezone
    |--------------------------------------------------------------------------
    | Database timestamps are stored in UTC and displayed in Asia/Jakarta.
    */
    'display_timezone' => env('DISPLAY_TIMEZONE', 'Asia/Jakarta'),

    /*
    |--------------------------------------------------------------------------
    | ISP & Global Bandwidth Capacity Defaults (Mbps)
    |--------------------------------------------------------------------------
    | Download is 300 Mbps per ISP plan; upload is null until measured.
    */
    'isp' => [
        'name' => env('ISP_NAME', 'TRINET Fiber Backbone 300 Mbps'),
        'download_mbps' => (float) env('ISP_DOWNLOAD_MBPS', 300),
        'upload_mbps' => env('ISP_UPLOAD_MBPS') !== null && env('ISP_UPLOAD_MBPS') !== '' ? (float) env('ISP_UPLOAD_MBPS') : 300.0,
        'bandwidth_threshold_percent' => (int) env('BANDWIDTH_THRESHOLD_PERCENT', 85),
    ],

    /*
    |--------------------------------------------------------------------------
    | MikroTik RouterOS REST API Connection
    |--------------------------------------------------------------------------
    | Accessed strictly through private WireGuard VPN tunnel.
    | Separate read-only monitoring account and least-privilege control account.
    */
    'mikrotik' => [
        'host' => env('MIKROTIK_HOST', '10.70.0.2'),
        'vpn_ip' => env('MIKROTIK_VPN_IP', '10.70.0.2'),
        'lan_ip' => env('MIKROTIK_LAN_IP', '192.168.88.1'),
        'port' => (int) env('MIKROTIK_REST_PORT', 443),
        'use_https' => (bool) env('MIKROTIK_USE_HTTPS', true),
        'verify_ssl' => (bool) env('MIKROTIK_VERIFY_SSL', false),
        'timeout' => (int) env('MIKROTIK_TIMEOUT', 10),
        'retry_times' => (int) env('MIKROTIK_RETRY_TIMES', 2),
        'monitor_username' => env('MIKROTIK_MONITOR_USERNAME', 'netcontrol-ro'),
        'monitor_password' => env('MIKROTIK_MONITOR_PASSWORD', ''),
        'control_username' => env('MIKROTIK_CONTROL_USERNAME', 'netcontrol-ctrl'),
        'control_password' => env('MIKROTIK_CONTROL_PASSWORD', ''),
        'wan_interface' => env('MIKROTIK_WAN_INTERFACE', 'ether1'),
        'lan_interface' => env('MIKROTIK_LAN_INTERFACE', 'bridge'),
        'wireguard_interface' => env('MIKROTIK_WG_INTERFACE', 'wg-noc'),
    ],

    /*
    |--------------------------------------------------------------------------
    | WireGuard Private Management VPN
    |--------------------------------------------------------------------------
    */
    'wireguard' => [
        'interface' => env('WG_INTERFACE', 'wg0'),
        'subnet' => env('WG_SUBNET', '10.70.0.0/24'),
        'vps_ip' => env('WG_VPS_IP', '10.70.0.1'),
        'mikrotik_ip' => env('WG_MIKROTIK_IP', '10.70.0.2'),
        'listen_port' => (int) env('WG_LISTEN_PORT', 51820),
    ],

    /*
    |--------------------------------------------------------------------------
    | Monitoring Polling Intervals (seconds)
    |--------------------------------------------------------------------------
    */
    'intervals' => [
        'router_heartbeat' => (int) env('MONITOR_INTERVAL_HEARTBEAT', 15),
        'router_metrics' => (int) env('MONITOR_INTERVAL_METRICS', 30),
        'interface_traffic' => (int) env('MONITOR_INTERVAL_TRAFFIC', 10),
        'client_status' => (int) env('MONITOR_INTERVAL_CLIENTS', 30),
        'bandwidth_accounting' => (int) env('MONITOR_INTERVAL_BANDWIDTH', 30),
        'device_health' => (int) env('MONITOR_INTERVAL_DEVICES', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Alerting & Deduplication Defaults
    |--------------------------------------------------------------------------
    */
    'alerts' => [
        'default_cooldown_minutes' => (int) env('ALERT_COOLDOWN_MINUTES', 15),
        'failure_threshold' => (int) env('ALERT_FAILURE_THRESHOLD', 3),
        'cpu_warning_percent' => (int) env('ALERT_CPU_WARNING', 80),
        'ram_warning_percent' => (int) env('ALERT_RAM_WARNING', 85),
    ],

    /*
    |--------------------------------------------------------------------------
    | Telegram Bot Notification Integration
    |--------------------------------------------------------------------------
    */
    'telegram' => [
        'enabled' => (bool) env('TELEGRAM_ENABLED', false),
        'bot_token' => env('TELEGRAM_BOT_TOKEN', ''),
        'chat_id' => env('TELEGRAM_CHAT_ID', ''),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET', ''),
        'admin_chat_ids' => env('TELEGRAM_ADMIN_CHAT_IDS', ''),
        'api_base_url' => env('TELEGRAM_API_BASE_URL', 'https://api.telegram.org'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Prometheus Metrics Scraping Protection
    |--------------------------------------------------------------------------
    */
    'prometheus' => [
        'enabled' => (bool) env('PROMETHEUS_ENABLED', true),
        'bearer_token' => env('PROMETHEUS_BEARER_TOKEN', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Session & Security Policy
    |--------------------------------------------------------------------------
    */
    'security' => [
        'session_timeout_minutes' => (int) env('SESSION_LIFETIME', 60),
        'login_rate_limit_per_minute' => (int) env('LOGIN_RATE_LIMIT', 5),
        'data_retention_days' => (int) env('DATA_RETENTION_DAYS', 90),
        'backup_retention_count' => (int) env('BACKUP_RETENTION_COUNT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Hotspot, Voucher & Self-Service Portal Configuration
    |--------------------------------------------------------------------------
    */
    'hotspot' => [
        'app_domain' => env('APP_DOMAIN', 'trinet.web.id'),
        'noc_subdomain' => env('NOC_SUBDOMAIN', 'noc.trinet.web.id'),
        'login_subdomain' => env('LOGIN_SUBDOMAIN', 'login.trinet.web.id'),
        'public_domain' => env('NOC_PUBLIC_DOMAIN', 'trinet.web.id'),
        'portal_url' => env('HOTSPOT_PORTAL_URL', 'https://trinet.web.id/voucher'),
        'wifi_name' => env('HOTSPOT_WIFI_NAME', 'TRINET Wi-Fi'),
        'wifi_ssid' => env('HOTSPOT_WIFI_SSID', 'TRINET-Hotspot'),
        'support_contact' => env('HOTSPOT_SUPPORT_CONTACT', 'support@trinet.web.id'),
        'support_whatsapp' => env('TRINET_SUPPORT_WA', '6281234567890'),
        'hotspot_login_url' => env('HOTSPOT_LOGIN_URL', 'http://login.trinet.web.id/login'),
        'qr_mode' => env('HOTSPOT_QR_MODE', 'portal_only'), // portal_only (safe default), mikrotik_login_url
        'order_expiry_minutes' => (int) env('QRIS_ORDER_EXPIRY_MINUTES', 15),
        'circuit_breaker_threshold' => (int) env('ROUTER_CIRCUIT_THRESHOLD', 5),
        'circuit_breaker_cooldown_seconds' => (int) env('ROUTER_CIRCUIT_COOLDOWN', 180),
        'active_users_cache_ttl' => (int) env('HOTSPOT_ACTIVE_CACHE_TTL', 45),
    ],

    /*
    |--------------------------------------------------------------------------
    | MeldaPay Automatic QRIS Payment Gateway
    |--------------------------------------------------------------------------
    */
    'meldapay' => [
        'base_url' => env('MELDAPAY_BASE_URL', 'https://meldapay.com'),
        'api_key' => env('MELDAPAY_API_KEY', ''),
        'webhook_secret' => env('MELDAPAY_WEBHOOK_SECRET', ''),
        'timeout' => (int) env('MELDAPAY_TIMEOUT', 10),
        'rate_limit_retry_ms' => (int) env('MELDAPAY_RATE_LIMIT_RETRY_MS', 1100),
        'check_cache_seconds' => (int) env('MELDAPAY_CHECK_CACHE_SECONDS', 5),
        'poll_delay_ms' => (int) env('MELDAPAY_POLL_DELAY_MS', 650),
    ],

    /*
    |--------------------------------------------------------------------------
    | WhatsApp Official API Integration (Optional)
    |--------------------------------------------------------------------------
    */
    'whatsapp' => [
        'enabled' => (bool) env('WHATSAPP_ENABLED', false),
        'provider' => env('WHATSAPP_PROVIDER', 'meta_cloud'),
        'api_url' => env('WHATSAPP_API_URL', ''),
        'api_token' => env('WHATSAPP_API_TOKEN', ''),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID', ''),
    ],
];
