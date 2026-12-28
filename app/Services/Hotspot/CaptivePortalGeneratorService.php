<?php

namespace App\Services\Hotspot;

use App\Models\SystemSetting;
use App\Models\VoucherProfile;
use App\Support\Formatters;
use RuntimeException;
use ZipArchive;

class CaptivePortalGeneratorService
{
    public const THEMES = [
        'trinet-minimal-light' => 'TRINET Minimal Light (Recommended)',
        'modern-light' => 'Clean White Corporate',
        'modern-dark' => 'Slate Dark',
        'minimal' => 'Ultra-Minimal Monochrome',
    ];

    /**
     * Build all RouterOS Hotspot files as an associative array [filename => content].
     * Tailored for login.trinet.web.id with ultra-clean Linear/Stripe/UniFi light aesthetic.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    public function generateFiles(array $config = []): array
    {
        $theme = array_key_exists($config['theme'] ?? '', self::THEMES) ? $config['theme'] : 'trinet-minimal-light';
        $networkName = e((string) ($config['network_name'] ?? SystemSetting::getValue('brand.name', 'TRINET')));
        $ssid = e((string) ($config['ssid'] ?? SystemSetting::getValue('hotspot.wifi_ssid', 'TRINET-Hotspot')));
        $accentColor = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($config['accent_color'] ?? '')) ? $config['accent_color'] : '#0284C7';
        $contactInfo = e((string) ($config['contact_info'] ?? SystemSetting::getValue('brand.support_email', 'support@trinet.web.id')));
        $supportWa = preg_replace('/\D+/', '', (string) ($config['support_wa'] ?? SystemSetting::getValue('brand.support_whatsapp', '6281234567890')));
        $buyUrl = filter_var($config['buy_url'] ?? 'https://trinet.web.id/voucher', FILTER_VALIDATE_URL) ?: 'https://trinet.web.id/voucher';
        $memberUrl = filter_var($config['member_url'] ?? 'https://trinet.web.id/member', FILTER_VALIDATE_URL) ?: 'https://trinet.web.id/member';

        $packages = VoucherProfile::query()
            ->where('is_active', true)
            ->where('is_archived', false)
            ->where('is_public_qris', true)
            ->orderBy('price_idr')
            ->limit(4)
            ->get();

        $packagesHtml = '';
        foreach ($packages as $pkg) {
            $price = Formatters::rupiah($pkg->price_idr);
            $speed = e($pkg->speedLabel());
            $dur = e(Formatters::duration($pkg->validity_seconds ?? $pkg->uptime_limit_seconds));
            $name = e($pkg->name);
            $packagesHtml .= "<div class=\"pkg-row\"><div><strong>{$name}</strong><span>{$speed} · {$dur}</span></div><span class=\"pkg-price\">{$price}</span></div>\n";
        }

        return [
            'style.css' => $this->buildCss($theme, $accentColor),
            'md5.js' => $this->buildMd5Js(),
            'login.html' => $this->buildLoginHtml($networkName, $ssid, $buyUrl, $memberUrl, $contactInfo, $packagesHtml),
            'status.html' => $this->buildStatusHtml($networkName, $buyUrl, $memberUrl, $supportWa, $contactInfo),
            'logout.html' => $this->buildLogoutHtml($networkName, $buyUrl, $memberUrl),
            'error.html' => $this->buildErrorHtml($networkName, $contactInfo),
            'redirect.html' => $this->buildRedirectHtml(),
            'README_UPLOAD.txt' => $this->buildReadme($ssid, $buyUrl, $memberUrl),
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function createZip(array $config = []): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP zip extension (ZipArchive) is not enabled.');
        }

        $files = $this->generateFiles($config);
        $tempPath = storage_path('app/private/trinet-captive-portal-'.uniqid().'.zip');

        if (! is_dir(dirname($tempPath))) {
            mkdir(dirname($tempPath), 0755, true);
        }

        $zip = new ZipArchive;
        if ($zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create TRINET captive portal ZIP archive.');
        }

        foreach ($files as $filename => $content) {
            $zip->addFromString($filename, $content);
        }

        $zip->close();

        return $tempPath;
    }

    protected function buildCss(string $theme, string $accent): string
    {
        $isDark = $theme === 'modern-dark';
        $bg = $isDark ? '#0B1120' : '#F8FAFC';
        $cardBg = $isDark ? '#111827' : '#FFFFFF';
        $text = $isDark ? '#F8FAFC' : '#0F172A';
        $muted = $isDark ? '#94A3B8' : '#64748B';
        $border = $isDark ? 'rgba(255,255,255,0.08)' : '#E2E8F0';
        $inputBg = $isDark ? '#0F172A' : '#F8FAFC';
        $pillBg = $isDark ? '#1E293B' : '#F1F5F9';

        return <<<CSS
*{box-sizing:border-box;margin:0;padding:0;font-family:'Plus Jakarta Sans',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif}
body{min-height:100vh;background:{$bg};color:{$text};display:flex;align-items:center;justify-content:center;padding:20px}
.shell{width:100%;max-width:410px}
.card{background:{$cardBg};border:1px solid {$border};border-radius:20px;overflow:hidden;box-shadow:0 1px 2px rgba(15,23,42,0.04),0 18px 40px -12px rgba(15,23,42,0.08)}
.hairline{height:3px;background:linear-gradient(90deg,{$accent},#10B981)}
.card-body{padding:26px 24px 22px}
.brand{text-align:center;margin-bottom:20px}
.brand-badge{display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;border-radius:13px;background:#0F172A;color:#FFF;font-weight:800;font-size:17px;letter-spacing:-0.04em;margin-bottom:10px}
.brand h1{font-size:20px;font-weight:800;letter-spacing:-0.03em;color:{$text}}
.brand p{font-size:12px;color:{$muted};margin-top:3px}
.tabs{display:grid;grid-template-columns:repeat(3,1fr);gap:4px;background:{$pillBg};padding:4px;border-radius:12px;margin-bottom:18px}
.tab-btn{border:none;background:transparent;color:{$muted};font-size:12px;font-weight:600;padding:8px 6px;border-radius:9px;cursor:pointer;text-align:center;text-decoration:none;transition:all .15s}
.tab-btn.active{background:{$cardBg};color:{$text};box-shadow:0 1px 3px rgba(15,23,42,0.08)}
.alert{background:#FFF1F2;border:1px solid #FECDD3;color:#BE123C;padding:10px 12px;border-radius:10px;font-size:12px;margin-bottom:14px;font-weight:500}
label{display:block;font-size:12px;font-weight:600;color:{$muted};margin-bottom:6px}
input[type=text],input[type=password]{width:100%;padding:13px 14px;border-radius:12px;border:1px solid {$border};background:{$inputBg};color:{$text};font-size:15px;font-family:'JetBrains Mono',monospace;margin-bottom:12px;outline:none;transition:border-color .15s}
input:focus{border-color:{$accent};box-shadow:0 0 0 3px rgba(2,132,199,0.12)}
.btn{width:100%;padding:13px 16px;border:none;border-radius:999px;font-size:14px;font-weight:700;cursor:pointer;text-align:center;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:6px;transition:transform .12s,opacity .15s}
.btn:active{transform:scale(0.99)}
.btn-navy{background:#0F172A;color:#FFFFFF}
.btn-navy:hover{opacity:0.93}
.btn-soft{background:{$pillBg};color:{$text};border:1px solid {$border};margin-top:8px}
.pkg-list{display:grid;gap:8px;margin:14px 0}
.pkg-row{display:flex;justify-content:space-between;align-items:center;padding:10px 12px;border-radius:12px;border:1px solid {$border};background:{$inputBg}}
.pkg-row strong{display:block;font-size:13px}
.pkg-row span{font-size:11px;color:{$muted}}
.pkg-price{font-family:'JetBrains Mono',monospace;font-size:13px;font-weight:700;color:{$accent}!important}
.stat-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:8px;margin:16px 0}
.stat-box{padding:11px 12px;border-radius:12px;border:1px solid {$border};background:{$inputBg}}
.stat-box small{display:block;font-size:10px;text-transform:uppercase;letter-spacing:0.06em;color:{$muted};margin-bottom:3px}
.stat-box strong{font-family:'JetBrains Mono',monospace;font-size:13px;color:{$text}}
.shortcuts{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:12px 0 16px}
.shortcut{padding:10px 6px;border-radius:12px;border:1px solid {$border};background:{$inputBg};text-align:center;text-decoration:none;color:{$text};font-size:11px;font-weight:600}
.trust{text-align:center;font-size:10px;font-family:'JetBrains Mono',monospace;letter-spacing:0.1em;color:{$muted};padding:14px 20px;border-top:1px solid {$border};background:{$inputBg}}
.hint{font-size:11px;color:{$muted};margin-bottom:14px;line-height:1.45}
CSS;
    }

    protected function buildLoginHtml(string $name, string $ssid, string $buyUrl, string $memberUrl, string $contact, string $packagesHtml): string
    {
        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="pragma" content="no-cache">
<meta http-equiv="expires" content="-1">
<title>{$name} — Login Hotspot</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
$(if chap-id)
<form name="sendin" action="$(link-login-only)" method="post" style="display:none">
  <input type="hidden" name="username">
  <input type="hidden" name="password">
  <input type="hidden" name="dst" value="$(link-orig)">
  <input type="hidden" name="popup" value="true">
</form>
<script src="md5.js"></script>
<script>
function doLogin() {
  var u = document.login.username.value.trim();
  var p = document.login.password.value || u;
  document.sendin.username.value = u;
  document.sendin.password.value = hexMD5('$(chap-id)' + p + '$(chap-challenge)');
  document.sendin.submit();
  return false;
}
</script>
$(endif)
<div class="shell">
  <div class="card">
    <div class="hairline"></div>
    <div class="card-body">
      <div class="brand">
        <div class="brand-badge">T</div>
        <h1>{$name}</h1>
        <p>Wi-Fi {$ssid} · Akses Cepat & Stabil</p>
      </div>

      <div class="tabs">
        <button type="button" id="tab-voucher" class="tab-btn active" onclick="switchMode('voucher')">Voucher</button>
        <button type="button" id="tab-member" class="tab-btn" onclick="switchMode('member')">Member Keluarga</button>
        <button type="button" id="tab-buy" class="tab-btn" onclick="switchMode('buy')">Beli Voucher</button>
      </div>

      $(if error)
      <div class="alert">$(error)</div>
      $(endif)

      <form id="panel-login" name="login" action="$(link-login-only)" method="post" $(if chap-id)onsubmit="return doLogin()"$(endif)>
        <input type="hidden" name="dst" value="$(link-orig)">
        <input type="hidden" name="popup" value="true">
        <label id="code-label" for="username">Kode Voucher / Kode Keluarga</label>
        <input id="username" name="username" type="text" value="$(username)" placeholder="Contoh: KEL-BUDI atau TRN-8821" autocomplete="off" required>
        <div id="pass-wrap" style="display:none">
          <label for="password">Password (kosongkan jika sama dengan kode)</label>
          <input id="password" name="password" type="password" placeholder="Opsional">
        </div>
        <p class="hint" id="mode-hint">Masukkan kode voucher Anda lalu klik Masuk Jaringan.</p>
        <button type="submit" class="btn btn-navy" onclick="if(!document.login.password.value){document.login.password.value=document.login.username.value;}">
          Masuk Jaringan &rarr;
        </button>
        <a href="{$memberUrl}" class="btn btn-soft" id="member-portal-link" style="display:none">Cek Tagihan & Status Member</a>
      </form>

      <div id="panel-buy" style="display:none">
        <p class="hint">Beli voucher Wi-Fi instan lewat QRIS otomatis — aktif langsung setelah pembayaran terverifikasi.</p>
        <div class="pkg-list">{$packagesHtml}</div>
        <a href="{$buyUrl}" class="btn btn-navy">Beli Voucher via QRIS &rarr;</a>
      </div>
    </div>
    <div class="trust">SECURE &middot; ANTI-LAG QOS &middot; {$name}</div>
  </div>
</div>
<script>
function switchMode(mode) {
  ['voucher','member','buy'].forEach(function(m){
    document.getElementById('tab-' + m).classList.toggle('active', m === mode);
  });
  var isBuy = mode === 'buy';
  document.getElementById('panel-login').style.display = isBuy ? 'none' : 'block';
  document.getElementById('panel-buy').style.display = isBuy ? 'block' : 'none';
  if (mode === 'member') {
    document.getElementById('code-label').textContent = 'Kode Akses Member Keluarga';
    document.getElementById('username').placeholder = 'Contoh: KEL-BUDI';
    document.getElementById('mode-hint').textContent = 'Login sekali dengan MAC Cookie aktif untuk seluruh perangkat keluarga.';
    document.getElementById('member-portal-link').style.display = 'inline-flex';
  } else if (mode === 'voucher') {
    document.getElementById('code-label').textContent = 'Kode Voucher Wi-Fi';
    document.getElementById('username').placeholder = 'Contoh: TRN-8821';
    document.getElementById('mode-hint').textContent = 'Masukkan kode voucher Anda lalu klik Masuk Jaringan.';
    document.getElementById('member-portal-link').style.display = 'none';
  }
}
</script>
</body>
</html>
HTML;
    }

    protected function buildStatusHtml(string $name, string $buyUrl, string $memberUrl, string $supportWa, string $contact): string
    {
        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
$(if refresh-timeout)<meta http-equiv="refresh" content="$(refresh-timeout-secs)">$(endif)
<title>{$name} — Status Koneksi</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<div class="shell">
  <div class="card">
    <div class="hairline"></div>
    <div class="card-body">
      <div class="brand">
        <div class="brand-badge">T</div>
        <h1>Selamat Datang, $(username)</h1>
        <p style="color:#10B981;font-weight:700">&#9679; Terhubung ke Jaringan {$name}</p>
      </div>

      <div class="stat-grid">
        <div class="stat-box"><small>IP Address</small><strong>$(ip)</strong></div>
        <div class="stat-box"><small>Terhubung</small><strong>$(uptime)</strong></div>
        <div class="stat-box"><small>Pemakaian Data</small><strong>$(bytes-out-nice) / $(bytes-in-nice)</strong></div>
        <div class="stat-box"><small>Sisa Waktu</small><strong>$(if session-time-left)$(session-time-left)$(else)Bulanan / Aktif$(endif)</strong></div>
      </div>

      <div class="shortcuts">
        <a href="{$buyUrl}" class="shortcut">Beli Voucher</a>
        <a href="{$memberUrl}" class="shortcut">Cek Tagihan</a>
        <a href="https://wa.me/{$supportWa}" class="shortcut">Hubungi Admin</a>
      </div>

      <form action="$(link-logout)" method="post">
        <button type="submit" class="btn btn-navy">Putuskan Koneksi (Logout)</button>
      </form>
    </div>
    <div class="trust">SECURE &middot; ANTI-LAG QOS &middot; {$name} &middot; {$contact}</div>
  </div>
</div>
</body>
</html>
HTML;
    }

    protected function buildLogoutHtml(string $name, string $buyUrl, string $memberUrl): string
    {
        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$name} — Sesi Berakhir</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<div class="shell">
  <div class="card">
    <div class="hairline"></div>
    <div class="card-body">
      <div class="brand">
        <div class="brand-badge">T</div>
        <h1>Sesi Berakhir</h1>
        <p>Anda telah keluar dari jaringan {$name}</p>
      </div>
      <div class="stat-grid">
        <div class="stat-box"><small>Kode Akses</small><strong>$(username)</strong></div>
        <div class="stat-box"><small>Durasi Sesi</small><strong>$(uptime)</strong></div>
        <div class="stat-box"><small>Download</small><strong>$(bytes-out-nice)</strong></div>
        <div class="stat-box"><small>Upload</small><strong>$(bytes-in-nice)</strong></div>
      </div>
      <a href="$(link-login)" class="btn btn-navy">Login Kembali &rarr;</a>
      <a href="{$buyUrl}" class="btn btn-soft">Beli Voucher Baru (QRIS)</a>
      <a href="{$memberUrl}" class="btn btn-soft">Buka Portal Member Keluarga</a>
    </div>
    <div class="trust">SECURE &middot; ANTI-LAG QOS &middot; {$name}</div>
  </div>
</div>
</body>
</html>
HTML;
    }

    protected function buildErrorHtml(string $name, string $contact): string
    {
        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$name} — Kesalahan Login</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<div class="shell">
  <div class="card">
    <div class="hairline"></div>
    <div class="card-body">
      <div class="brand">
        <div class="brand-badge">T</div>
        <h1>{$name}</h1>
        <p>Tidak dapat memproses login</p>
      </div>
      <div class="alert">$(error)</div>
      <a href="$(link-login)" class="btn btn-navy">Kembali ke Login &rarr;</a>
    </div>
    <div class="trust">BANTUAN: {$contact}</div>
  </div>
</div>
</body>
</html>
HTML;
    }

    protected function buildRedirectHtml(): string
    {
        return <<<'HTML'
$(if http-status == 302)Hotspot redirect$(endif)
$(if http-header == "Location")$(link-redirect)$(endif)
<html>
<head>
<title>Redirecting — TRINET</title>
<meta http-equiv="refresh" content="0; url=$(link-redirect)">
<meta http-equiv="pragma" content="no-cache">
<meta http-equiv="expires" content="-1">
</head>
<body></body>
</html>
HTML;
    }

    protected function buildMd5Js(): string
    {
        return <<<'JS'
function hexMD5(s){function L(k,d){return(k<<d)|(k>>>(32-d))}function K(G,k){var I,d,F,H,x;F=(G&2147483648);H=(k&2147483648);I=(G&1073741824);d=(k&1073741824);x=(G&1073741823)+(k&1073741823);if(I&d){return(x^2147483648^F^H)}if(I|d){if(x&1073741824){return(x^3221225472^F^H)}else{return(x^1073741824^F^H)}}else{return(x^F^H)}}function r(d,F,k){return(d&F)|((~d)&k)}function q(d,F,k){return(d&k)|(F&(~k))}function p(d,F,k){return(d^F^k)}function n(d,F,k){return(F^(d|(~k)))}function u(G,F,aa,Z,k,H,I){G=K(G,K(K(r(F,aa,Z),k),I));return K(L(G,H),F)}function f(G,F,aa,Z,k,H,I){G=K(G,K(K(q(F,aa,Z),k),I));return K(L(G,H),F)}function D(G,F,aa,Z,k,H,I){G=K(G,K(K(p(F,aa,Z),k),I));return K(L(G,H),F)}function t(G,F,aa,Z,k,H,I){G=K(G,K(K(n(F,aa,Z),k),I));return K(L(G,H),F)}function e(G){var Z;var F=G.length;var x=F+8;var k=(x-(x%64))/64;var I=(k+1)*16;var aa=Array(I-1);var d=0;var H=0;while(H<F){Z=(H-(H%4))/4;d=(H%4)*8;aa[Z]=(aa[Z]|(G.charCodeAt(H)<<d));H++}Z=(H-(H%4))/4;d=(H%4)*8;aa[Z]=aa[Z]|(128<<d);aa[I-2]=F<<3;aa[I-1]=F>>>29;return aa}function B(x){var k="",F="",G,d;for(d=0;d<=3;d++){G=(x>>>(d*8))&255;F="0"+G.toString(16);k=k+F.substr(F.length-2,2)}return k}var C=[],P,h,E,v,g,Y,X,W,V,S11=7,S12=12,S13=17,S14=22,S21=5,S22=9,S23=14,S24=20,S31=4,S32=11,S33=16,S34=23,S41=6,S42=10,S43=15,S44=21;C=e(s);Y=1732584193;X=4023233417;W=2562383102;V=271733878;for(P=0;P<C.length;P+=16){h=Y;E=X;v=W;g=V;Y=u(Y,X,W,V,C[P+0],S11,3614090360);V=u(V,Y,X,W,C[P+1],S12,3905402710);W=u(W,V,Y,X,C[P+2],S13,606105819);X=u(X,W,V,Y,C[P+3],S14,3250441966);Y=u(Y,X,W,V,C[P+4],S11,4118548399);V=u(V,Y,X,W,C[P+5],S12,1200080426);W=u(W,V,Y,X,C[P+6],S13,2821735955);X=u(X,W,V,Y,C[P+7],S14,4249261313);Y=u(Y,X,W,V,C[P+8],S11,1770035416);V=u(V,Y,X,W,C[P+9],S12,2336552879);W=u(W,V,Y,X,C[P+10],S13,4294925233);X=u(X,W,V,Y,C[P+11],S14,2304563134);Y=u(Y,X,W,V,C[P+12],S11,1804603682);V=u(V,Y,X,W,C[P+13],S12,4254626195);W=u(W,V,Y,X,C[P+14],S13,2792965006);X=u(X,W,V,Y,C[P+15],S14,1236535329);Y=f(Y,X,W,V,C[P+1],S21,4129170786);V=f(V,Y,X,W,C[P+6],S22,3225465664);W=f(W,V,Y,X,C[P+11],S23,643717713);X=f(X,W,V,Y,C[P+0],S24,3921069994);Y=f(Y,X,W,V,C[P+5],S21,3593408605);V=f(V,Y,X,W,C[P+10],S22,38016083);W=f(W,V,Y,X,C[P+15],S23,3634488961);X=f(X,W,V,Y,C[P+4],S24,3889429448);Y=f(Y,X,W,V,C[P+9],S21,568446438);V=f(V,Y,X,W,C[P+14],S22,3275163606);W=f(W,V,Y,X,C[P+3],S23,4107603335);X=f(X,W,V,Y,C[P+8],S24,1163531501);Y=f(Y,X,W,V,C[P+13],S21,2850285829);V=f(V,Y,X,W,C[P+2],S22,4243563512);W=f(W,V,Y,X,C[P+7],S23,1735328473);X=f(X,W,V,Y,C[P+12],S24,2368359562);Y=D(Y,X,W,V,C[P+5],S31,4294588738);V=D(V,Y,X,W,C[P+8],S32,2272392833);W=D(W,V,Y,X,C[P+11],S33,1839030562);X=D(X,W,V,Y,C[P+14],S34,4259657740);Y=D(Y,X,W,V,C[P+1],S31,2763975236);V=D(V,Y,X,W,C[P+4],S32,1272893353);W=D(W,V,Y,X,C[P+7],S33,4139469664);X=D(X,W,V,Y,C[P+10],S34,3200236656);Y=D(Y,X,W,V,C[P+13],S31,681279174);V=D(V,Y,X,W,C[P+0],S32,3936430074);W=D(W,V,Y,X,C[P+3],S33,3572445317);X=D(X,W,V,Y,C[P+6],S34,76029189);Y=D(Y,X,W,V,C[P+9],S31,3654602809);V=D(V,Y,X,W,C[P+12],S32,3873151461);W=D(W,V,Y,X,C[P+15],S33,530742520);X=D(X,W,V,Y,C[P+2],S34,3299628645);Y=t(Y,X,W,V,C[P+0],S41,4096336452);V=t(V,Y,X,W,C[P+7],S42,1126891415);W=t(W,V,Y,X,C[P+14],S43,2878612391);X=t(X,W,V,Y,C[P+5],S44,4237533241);Y=t(Y,X,W,V,C[P+12],S41,1700485571);V=t(V,Y,X,W,C[P+3],S42,2399980690);W=t(W,V,Y,X,C[P+10],S43,4293915773);X=t(X,W,V,Y,C[P+1],S44,2240044497);Y=t(Y,X,W,V,C[P+8],S41,1873313359);V=t(V,Y,X,W,C[P+15],S42,4264355552);W=t(W,V,Y,X,C[P+6],S43,2734768916);X=t(X,W,V,Y,C[P+13],S44,1309151649);Y=t(Y,X,W,V,C[P+4],S41,4149444226);V=t(V,Y,X,W,C[P+11],S42,3174756917);W=t(W,V,Y,X,C[P+2],S43,718787259);X=t(X,W,V,Y,C[P+9],S44,3951481745);Y=K(Y,h);X=K(X,E);W=K(W,v);V=K(V,g)}return(B(Y)+B(X)+B(W)+B(V)).toLowerCase()}
JS;
    }

    protected function buildReadme(string $ssid, string $buyUrl, string $memberUrl): string
    {
        return <<<TXT
TRINET — MikroTik Hotspot Captive Portal Upload Guide (login.trinet.web.id)
===========================================================================
SSID          : {$ssid}
Voucher Store : {$buyUrl}
Member Portal : {$memberUrl}

1. Upload seluruh file (login.html, status.html, logout.html, error.html, redirect.html, style.css, md5.js)
   ke direktori /hotspot (atau /flash/hotspot) di MikroTik RB750Gr3 via WinBox Files atau SFTP.
2. Atur Hotspot Server Profile dengan DNS name login.trinet.web.id:
   /ip hotspot profile set [find] dns-name=login.trinet.web.id html-directory=hotspot login-by=http-chap,http-pap,mac-cookie
3. Jalankan "Auto Configure Walled Garden" di TRINET NOC agar trinet.web.id dan domain payment gateway
   (Duitku/DOKU/Midtrans) dapat diakses sebelum login.
TXT;
    }
}
