<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cetak Voucher — {{ $brand['wifi_name'] }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; }
        body { background: #f1f5f9; color: #0f172a; padding: 16px; }
        .toolbar { max-width: 900px; margin: 0 auto 16px; background: #0f172a; color: #fff; padding: 12px 16px; border-radius: 12px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
        .toolbar a, .toolbar button { padding: 7px 12px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.2); background: rgba(255,255,255,0.08); color: #fff; font-size: 12px; font-weight: 600; text-decoration: none; cursor: pointer; }
        .toolbar button.primary { background: #4f46e5; border-color: #4f46e5; }
        .toolbar a.active { background: #0ea5e9; border-color: #0ea5e9; }

        .sheet { margin: 0 auto; }
        .sheet.thermal58 { width: 58mm; }
        .sheet.thermal80 { width: 80mm; }
        .sheet.a4 { width: 210mm; display: grid; grid-template-columns: repeat(3, 1fr); gap: 6mm; }
        .sheet.a5 { width: 148mm; display: grid; grid-template-columns: repeat(2, 1fr); gap: 5mm; }
        .sheet.card { max-width: 340px; display: grid; gap: 12px; }
        .sheet.grid { max-width: 960px; display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 10px; }

        .voucher { background: #fff; border: 1.5px dashed #334155; border-radius: 8px; padding: 10px; page-break-inside: avoid; margin-bottom: 8px; }
        .thermal58 .voucher, .thermal80 .voucher { border-radius: 0; border-left: 0; border-right: 0; border-top: 1px dashed #000; border-bottom: 1px dashed #000; padding: 8px 4px; }
        .v-header { text-align: center; border-bottom: 1px solid #e2e8f0; padding-bottom: 6px; margin-bottom: 6px; }
        .v-header img { max-height: 28px; margin-bottom: 4px; }
        .v-title { font-size: 13px; font-weight: 800; }
        .v-ssid { font-size: 10px; color: #475569; }
        .v-price { display: inline-block; margin-top: 4px; background: #0f172a; color: #fff; font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 99px; }
        .v-creds { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 6px; text-align: center; margin: 6px 0; }
        .v-label { font-size: 9px; text-transform: uppercase; letter-spacing: 0.08em; color: #64748b; }
        .v-code { font-family: 'Courier New', monospace; font-size: 16px; font-weight: 800; letter-spacing: 0.08em; color: #0f172a; }
        .v-meta { font-size: 10px; color: #334155; display: grid; gap: 2px; margin-top: 6px; }
        .v-meta-row { display: flex; justify-content: space-between; }
        .v-qr { text-align: center; margin: 8px 0 4px; }
        .v-qr-box { display: inline-block; padding: 4px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 9px; color: #475569; }
        .v-footer { font-size: 9px; color: #64748b; text-align: center; border-top: 1px dotted #cbd5e1; padding-top: 5px; margin-top: 6px; line-height: 1.35; }

        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            @page { margin: 4mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <strong>Cetak {{ $vouchers->count() }} Voucher</strong>
            <span style="font-size:11px;color:#94a3b8;margin-left:8px;">Format: {{ strtoupper($format) }}</span>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:6px;">
            @foreach (['thermal58' => 'Thermal 58mm', 'thermal80' => 'Thermal 80mm', 'a4' => 'A4', 'a5' => 'A5', 'card' => 'Kartu', 'grid' => 'Grid'] as $fmtKey => $fmtLabel)
                <a href="{{ request()->fullUrlWithQuery(['format' => $fmtKey]) }}" class="{{ $format === $fmtKey ? 'active' : '' }}">{{ $fmtLabel }}</a>
            @endforeach
            <button type="button" class="primary" onclick="window.print()">Print Sekarang</button>
        </div>
    </div>

    <div class="sheet {{ $format }}">
        @forelse ($vouchers as $voucher)
            @php
                $plainPass = $voucher->getPlainPassword();
                $sameCreds = $voucher->username === $plainPass;
                // Safe QR target: defaults to portal login URL without leaking credentials in public URLs
                $qrTarget = $brand['qr_mode'] === 'mikrotik_login_url'
                    ? $brand['login_url'].'?username='.urlencode($voucher->username)
                    : $brand['login_url'];
            @endphp
            <div class="voucher">
                <div class="v-header">
                    @if (! empty($brand['logo_url']))
                        <img src="{{ $brand['logo_url'] }}" alt="Logo">
                    @endif
                    <div class="v-title">{{ $brand['wifi_name'] }}</div>
                    <div class="v-ssid">SSID: {{ $brand['wifi_ssid'] }}</div>
                    <div class="v-price">{{ \App\Support\Formatters::rupiah($voucher->price_idr) }}</div>
                </div>

                <div class="v-creds">
                    <div class="v-label">{{ $sameCreds ? 'Kode Voucher' : 'Username' }}</div>
                    <div class="v-code">{{ $voucher->username }}</div>
                    @if (! $sameCreds)
                        <div class="v-label" style="margin-top:4px;">Password</div>
                        <div class="v-code" style="font-size:14px;">{{ $plainPass }}</div>
                    @endif
                </div>

                <div class="v-meta">
                    <div class="v-meta-row"><span>Paket</span><strong>{{ $voucher->profile?->name ?? '-' }}</strong></div>
                    <div class="v-meta-row"><span>Kecepatan</span><strong>{{ $voucher->profile?->speedLabel() ?? '-' }}</strong></div>
                    <div class="v-meta-row"><span>Masa Aktif</span><strong>{{ \App\Support\Formatters::duration($voucher->validity_seconds ?? $voucher->uptime_limit_seconds) }}</strong></div>
                    @if ($voucher->quota_limit_bytes)
                        <div class="v-meta-row"><span>Kuota</span><strong>{{ round($voucher->quota_limit_bytes / 1073741824, 2) }} GB</strong></div>
                    @endif
                </div>

                <div class="v-qr">
                    <div class="v-qr-box" data-qr-url="{{ $qrTarget }}">
                        <canvas class="qr-canvas" width="76" height="76" style="display:none;"></canvas>
                        <div style="font-family:monospace;font-size:8px;word-break:break-all;max-width:140px;">Login: {{ $brand['login_url'] }}</div>
                    </div>
                </div>

                <div class="v-footer">
                    <div>{{ $brand['instructions'] }}</div>
                    @if (! empty($brand['support_contact']))
                        <div>Bantuan: {{ $brand['support_contact'] }}</div>
                    @endif
                </div>
            </div>
        @empty
            <div style="padding:24px;text-align:center;color:#64748b;">Tidak ada voucher yang dipilih untuk dicetak.</div>
        @endforelse
    </div>
</body>
</html>
