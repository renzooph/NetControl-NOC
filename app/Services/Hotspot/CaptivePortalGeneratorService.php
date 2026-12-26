<?php

namespace App\Services\Hotspot;

use App\Models\VoucherProfile;
use RuntimeException;
use ZipArchive;

class CaptivePortalGeneratorService
{
    public const THEMES = [
        'modern-dark' => 'Modern Dark',
        'modern-light' => 'Modern Light',
        'minimal' => 'Minimal Clean',
        'premium-rtrwnet' => 'Premium RT/RW Net',
    ];

    /**
     * Build all RouterOS Hotspot files as an associative array [filename => content].
     *
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    public function generateFiles(array $config = []): array
    {
        $theme = array_key_exists($config['theme'] ?? '', self::THEMES) ? $config['theme'] : 'modern-dark';
        $networkName = e((string) ($config['network_name'] ?? config('netcontrol.hotspot.wifi_name', '3Bersaudara WiFi')));
        $ssid = e((string) ($config['ssid'] ?? config('netcontrol.hotspot.wifi_ssid', '3Bersaudara-Hotspot')));
        $accentColor = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($config['accent_color'] ?? '')) ? $config['accent_color'] : '#4F46E5';
        $contactInfo = e((string) ($config['contact_info'] ?? config('netcontrol.hotspot.support_contact', 'Hubungi Admin WiFi')));
        $buyUrl = filter_var($config['buy_url'] ?? config('netcontrol.hotspot.portal_url', 'https://noc.3bersaudaraa.web.id/buy'), FILTER_VALIDATE_URL)
            ?: 'https://noc.3bersaudaraa.web.id/buy';
        $logoUrl = isset($config['logo_url']) && filter_var($config['logo_url'], FILTER_VALIDATE_URL) ? $config['logo_url'] : '';

        $packages = VoucherProfile::query()
            ->where('is_active', true)
            ->where('is_archived', false)
            ->where('is_public_qris', true)
            ->orderBy('price_idr')
            ->limit(6)
            ->get();

        $packagesHtml = '';
        foreach ($packages as $pkg) {
            $price = 'Rp'.number_format($pkg->price_idr, 0, ',', '.');
            $speed = e($pkg->speedLabel());
            $name = e($pkg->name);
            $packagesHtml .= "<div class=\"pkg-item\"><div><strong>{$name}</strong><small>{$speed}</small></div><span class=\"pkg-price\">{$price}</span></div>\n";
        }

        return [
            'style.css' => $this->buildCss($theme, $accentColor),
            'md5.js' => $this->buildMd5Js(),
            'login.html' => $this->buildLoginHtml($networkName, $ssid, $buyUrl, $contactInfo, $logoUrl, $packagesHtml),
            'status.html' => $this->buildStatusHtml($networkName, $contactInfo),
            'logout.html' => $this->buildLogoutHtml($networkName, $buyUrl),
            'error.html' => $this->buildErrorHtml($networkName, $contactInfo),
            'redirect.html' => $this->buildRedirectHtml(),
            'README_UPLOAD.txt' => $this->buildReadme($ssid, $buyUrl),
        ];
    }

    /**
     * Generate a downloadable ZIP file containing all RouterOS Hotspot files.
     *
     * @param  array<string, mixed>  $config
     */
    public function createZip(array $config = []): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP zip extension (ZipArchive) is not enabled.');
        }

        $files = $this->generateFiles($config);
        $tempPath = storage_path('app/private/captive-portal-'.uniqid().'.zip');

        if (! is_dir(dirname($tempPath))) {
            mkdir(dirname($tempPath), 0755, true);
        }

        $zip = new ZipArchive;
        if ($zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create captive portal ZIP archive.');
        }

        foreach ($files as $filename => $content) {
            $zip->addFromString($filename, $content);
        }

        $zip->close();

        return $tempPath;
    }

    protected function buildCss(string $theme, string $accent): string
    {
        $isLight = in_array($theme, ['modern-light', 'minimal'], true);
        $bg = match ($theme) {
            'modern-light' => '#f1f5f9',
            'minimal' => '#ffffff',
            'premium-rtrwnet' => 'radial-gradient(circle at top right, #1e1b4b, #090d16 70%)',
            default => '#0b101b',
        };
        $cardBg = $isLight ? '#ffffff' : '#111827';
        $text = $isLight ? '#0f172a' : '#f8fafc';
        $muted = $isLight ? '#64748b' : '#94a3b8';
        $border = $isLight ? 'rgba(15,23,42,0.1)' : 'rgba(255,255,255,0.08)';
        $inputBg = $isLight ? '#f8fafc' : '#1e293b';

        return <<<CSS
*{box-sizing:border-box;margin:0;padding:0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif}
body{min-height:100vh;background:{$bg};color:{$text};display:flex;align-items:center;justify-content:center;padding:16px}
.card{width:100%;max-width:420px;background:{$cardBg};border:1px solid {$border};border-radius:18px;padding:24px;box-shadow:0 20px 50px rgba(0,0,0,0.25)}
.brand{text-align:center;margin-bottom:20px}
.brand img{max-height:48px;margin-bottom:8px}
.brand h1{font-size:20px;font-weight:700;letter-spacing:-0.02em}
.brand p{font-size:12px;color:{$muted};margin-top:4px}
.alert{background:rgba(244,63,94,0.12);border:1px solid rgba(244,63,94,0.35);color:#fb7185;padding:10px 12px;border-radius:10px;font-size:13px;margin-bottom:14px}
label{display:block;font-size:12px;font-weight:600;color:{$muted};margin-bottom:6px}
input[type=text],input[type=password]{width:100%;padding:12px 14px;border-radius:10px;border:1px solid {$border};background:{$inputBg};color:{$text};font-size:15px;margin-bottom:14px;outline:none}
input:focus{border-color:{$accent}}
.btn{width:100%;padding:12px 16px;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer;text-align:center;text-decoration:none;display:inline-block}
.btn-primary{background:{$accent};color:#ffffff}
.btn-secondary{background:transparent;border:1px solid {$accent};color:{$accent};margin-top:10px}
.divider{text-align:center;font-size:12px;color:{$muted};margin:16px 0}
.pkg-list{display:grid;gap:8px;margin-top:12px}
.pkg-item{display:flex;justify-content:space-between;align-items:center;padding:10px 12px;border-radius:10px;border:1px solid {$border};font-size:13px}
.pkg-item small{display:block;color:{$muted};font-size:11px}
.pkg-price{font-weight:700;color:{$accent}}
.stats{display:grid;gap:8px;margin:16px 0}
.stat-row{display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid {$border};font-size:13px}
.stat-row span{color:{$muted}}
.footer{text-align:center;font-size:11px;color:{$muted};margin-top:18px}
CSS;
    }

    protected function buildLoginHtml(string $name, string $ssid, string $buyUrl, string $contact, string $logoUrl, string $packagesHtml): string
    {
        $logoTag = $logoUrl ? '<img src="'.e($logoUrl).'" alt="Logo">' : '';

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="pragma" content="no-cache">
<meta http-equiv="expires" content="-1">
<title>{$name} — Hotspot Login</title>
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
  document.sendin.username.value = document.login.username.value;
  document.sendin.password.value = hexMD5('$(chap-id)' + document.login.password.value + '$(chap-challenge)');
  document.sendin.submit();
  return false;
}
</script>
$(endif)
<div class="card">
  <div class="brand">
    {$logoTag}
    <h1>{$name}</h1>
    <p>SSID: {$ssid}</p>
  </div>
  $(if error)
  <div class="alert">$(error)</div>
  $(endif)
  <form name="login" action="$(link-login-only)" method="post" $(if chap-id)onsubmit="return doLogin()"$(endif)>
    <input type="hidden" name="dst" value="$(link-orig)">
    <input type="hidden" name="popup" value="true">
    <label for="username">Kode Voucher / Username</label>
    <input id="username" name="username" type="text" value="$(username)" placeholder="Masukkan kode voucher" autocomplete="off" required>
    <label for="password">Password (samakan jika voucher 1 kode)</label>
    <input id="password" name="password" type="password" placeholder="Masukkan password">
    <button type="submit" class="btn btn-primary" onclick="if(!document.login.password.value){document.login.password.value=document.login.username.value;}">Login Internet</button>
  </form>
  <a href="{$buyUrl}" class="btn btn-secondary">Beli Voucher via QRIS Otomatis</a>
  <div class="divider">Daftar Paket Voucher</div>
  <div class="pkg-list">
    {$packagesHtml}
  </div>
  <div class="footer">Bantuan: {$contact}</div>
</div>
</body>
</html>
HTML;
    }

    protected function buildStatusHtml(string $name, string $contact): string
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
<div class="card">
  <div class="brand">
    <h1>{$name}</h1>
    <p>Status Koneksi Aktif</p>
  </div>
  <div class="stats">
    <div class="stat-row"><span>Username</span><strong>$(username)</strong></div>
    <div class="stat-row"><span>IP Address</span><strong>$(ip)</strong></div>
    <div class="stat-row"><span>MAC Address</span><strong>$(mac)</strong></div>
    <div class="stat-row"><span>Terhubung</span><strong>$(uptime)</strong></div>
    $(if session-time-left)<div class="stat-row"><span>Sisa Waktu</span><strong>$(session-time-left)</strong></div>$(endif)
    <div class="stat-row"><span>Download / Upload</span><strong>$(bytes-out-nice) / $(bytes-in-nice)</strong></div>
  </div>
  <form action="$(link-logout)" method="post">
    <button type="submit" class="btn btn-primary">Putuskan Koneksi (Logout)</button>
  </form>
  <div class="footer">Bantuan: {$contact}</div>
</div>
</body>
</html>
HTML;
    }

    protected function buildLogoutHtml(string $name, string $buyUrl): string
    {
        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$name} — Logout</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<div class="card">
  <div class="brand">
    <h1>Sesi Berakhir</h1>
    <p>Anda telah keluar dari {$name}</p>
  </div>
  <div class="stats">
    <div class="stat-row"><span>Username</span><strong>$(username)</strong></div>
    <div class="stat-row"><span>Total Uptime</span><strong>$(uptime)</strong></div>
    <div class="stat-row"><span>Pemakaian Data</span><strong>$(bytes-out-nice) / $(bytes-in-nice)</strong></div>
  </div>
  <a href="$(link-login)" class="btn btn-primary">Login Kembali</a>
  <a href="{$buyUrl}" class="btn btn-secondary">Beli Voucher Baru (QRIS)</a>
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
<title>{$name} — Hotspot Error</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<div class="card">
  <div class="brand">
    <h1>{$name}</h1>
    <p>Terjadi Kesalahan Hotspot</p>
  </div>
  <div class="alert">$(error)</div>
  <a href="$(link-login)" class="btn btn-primary">Kembali ke Halaman Login</a>
  <div class="footer">Bantuan: {$contact}</div>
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
<title>Redirecting...</title>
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
        // Standard compact RFC 1321 MD5 implementation compatible with MikroTik Hotspot CHAP
        return <<<'JS'
function hexMD5(s){function L(k,d){return(k<<d)|(k>>>(32-d))}function K(G,k){var I,d,F,H,x;F=(G&2147483648);H=(k&2147483648);I=(G&1073741824);d=(k&1073741824);x=(G&1073741823)+(k&1073741823);if(I&d){return(x^2147483648^F^H)}if(I|d){if(x&1073741824){return(x^3221225472^F^H)}else{return(x^1073741824^F^H)}}else{return(x^F^H)}}function r(d,F,k){return(d&F)|((~d)&k)}function q(d,F,k){return(d&k)|(F&(~k))}function p(d,F,k){return(d^F^k)}function n(d,F,k){return(F^(d|(~k)))}function u(G,F,aa,Z,k,H,I){G=K(G,K(K(r(F,aa,Z),k),I));return K(L(G,H),F)}function f(G,F,aa,Z,k,H,I){G=K(G,K(K(q(F,aa,Z),k),I));return K(L(G,H),F)}function D(G,F,aa,Z,k,H,I){G=K(G,K(K(p(F,aa,Z),k),I));return K(L(G,H),F)}function t(G,F,aa,Z,k,H,I){G=K(G,K(K(n(F,aa,Z),k),I));return K(L(G,H),F)}function e(G){var Z;var F=G.length;var x=F+8;var k=(x-(x%64))/64;var I=(k+1)*16;var aa=Array(I-1);var d=0;var H=0;while(H<F){Z=(H-(H%4))/4;d=(H%4)*8;aa[Z]=(aa[Z]|(G.charCodeAt(H)<<d));H++}Z=(H-(H%4))/4;d=(H%4)*8;aa[Z]=aa[Z]|(128<<d);aa[I-2]=F<<3;aa[I-1]=F>>>29;return aa}function B(x){var k="",F="",G,d;for(d=0;d<=3;d++){G=(x>>>(d*8))&255;F="0"+G.toString(16);k=k+F.substr(F.length-2,2)}return k}var C=[],P,h,E,v,g,Y,X,W,V,S11=7,S12=12,S13=17,S14=22,S21=5,S22=9,S23=14,S24=20,S31=4,S32=11,S33=16,S34=23,S41=6,S42=10,S43=15,S44=21;C=e(s);Y=1732584193;X=4023233417;W=2562383102;V=271733878;for(P=0;P<C.length;P+=16){h=Y;E=X;v=W;g=V;Y=u(Y,X,W,V,C[P+0],S11,3614090360);V=u(V,Y,X,W,C[P+1],S12,3905402710);W=u(W,V,Y,X,C[P+2],S13,606105819);X=u(X,W,V,Y,C[P+3],S14,3250441966);Y=u(Y,X,W,V,C[P+4],S11,4118548399);V=u(V,Y,X,W,C[P+5],S12,1200080426);W=u(W,V,Y,X,C[P+6],S13,2821735955);X=u(X,W,V,Y,C[P+7],S14,4249261313);Y=u(Y,X,W,V,C[P+8],S11,1770035416);V=u(V,Y,X,W,C[P+9],S12,2336552879);W=u(W,V,Y,X,C[P+10],S13,4294925233);X=u(X,W,V,Y,C[P+11],S14,2304563134);Y=u(Y,X,W,V,C[P+12],S11,1804603682);V=u(V,Y,X,W,C[P+13],S12,4254626195);W=u(W,V,Y,X,C[P+14],S13,2792965006);X=u(X,W,V,Y,C[P+15],S14,1236535329);Y=f(Y,X,W,V,C[P+1],S21,4129170786);V=f(V,Y,X,W,C[P+6],S22,3225465664);W=f(W,V,Y,X,C[P+11],S23,643717713);X=f(X,W,V,Y,C[P+0],S24,3921069994);Y=f(Y,X,W,V,C[P+5],S21,3593408605);V=f(V,Y,X,W,C[P+10],S22,38016083);W=f(W,V,Y,X,C[P+15],S23,3634488961);X=f(X,W,V,Y,C[P+4],S24,3889429448);Y=f(Y,X,W,V,C[P+9],S21,568446438);V=f(V,Y,X,W,C[P+14],S22,3275163606);W=f(W,V,Y,X,C[P+3],S23,4107603335);X=f(X,W,V,Y,C[P+8],S24,1163531501);Y=f(Y,X,W,V,C[P+13],S21,2850285829);V=f(V,Y,X,W,C[P+2],S22,4243563512);W=f(W,V,Y,X,C[P+7],S23,1735328473);X=f(X,W,V,Y,C[P+12],S24,2368359562);Y=D(Y,X,W,V,C[P+5],S31,4294588738);V=D(V,Y,X,W,C[P+8],S32,2272392833);W=D(W,V,Y,X,C[P+11],S33,1839030562);X=D(X,W,V,Y,C[P+14],S34,4259657740);Y=D(Y,X,W,V,C[P+1],S31,2763975236);V=D(V,Y,X,W,C[P+4],S32,1272893353);W=D(W,V,Y,X,C[P+7],S33,4139469664);X=D(X,W,V,Y,C[P+10],S34,3200236656);Y=D(Y,X,W,V,C[P+13],S31,681279174);V=D(V,Y,X,W,C[P+0],S32,3936430074);W=D(W,V,Y,X,C[P+3],S33,3572445317);X=D(X,W,V,Y,C[P+6],S34,76029189);Y=D(Y,X,W,V,C[P+9],S31,3654602809);V=D(V,Y,X,W,C[P+12],S32,3873151461);W=D(W,V,Y,X,C[P+15],S33,530742520);X=D(X,W,V,Y,C[P+2],S34,3299628645);Y=t(Y,X,W,V,C[P+0],S41,4096336452);V=t(V,Y,X,W,C[P+7],S42,1126891415);W=t(W,V,Y,X,C[P+14],S43,2878612391);X=t(X,W,V,Y,C[P+5],S44,4237533241);Y=t(Y,X,W,V,C[P+12],S41,1700485571);V=t(V,Y,X,W,C[P+3],S42,2399980690);W=t(W,V,Y,X,C[P+10],S43,4293915773);X=t(X,W,V,Y,C[P+1],S44,2240044497);Y=t(Y,X,W,V,C[P+8],S41,1873313359);V=t(V,Y,X,W,C[P+15],S42,4264355552);W=t(W,V,Y,X,C[P+6],S43,2734768916);X=t(X,W,V,Y,C[P+13],S44,1309151649);Y=t(Y,X,W,V,C[P+4],S41,4149444226);V=t(V,Y,X,W,C[P+11],S42,3174756917);W=t(W,V,Y,X,C[P+2],S43,718787259);X=t(X,W,V,Y,C[P+9],S44,3951481745);Y=K(Y,h);X=K(X,E);W=K(W,v);V=K(V,g)}return(B(Y)+B(X)+B(W)+B(V)).toLowerCase()}
JS;
    }

    protected function buildReadme(string $ssid, string $buyUrl): string
    {
        return <<<TXT
NetControl NOC — MikroTik Hotspot Captive Portal Upload Guide
==============================================================
SSID: {$ssid}
Self-Service Buy Portal: {$buyUrl}

1. Upload all files (login.html, status.html, logout.html, error.html, redirect.html, style.css, md5.js)
   into your MikroTik router's /hotspot (or /flash/hotspot) directory via WinBox Files or SFTP.
2. Ensure Hotspot Server Profile uses:
   /ip hotspot profile set [find] html-directory=hotspot login-by=http-chap,http-pap,mac-cookie
3. Run "Auto Configure Walled Garden" in NetControl NOC -> Hotspot Settings so unauthenticated clients
   can reach {$buyUrl} and active payment gateway domains.
4. Ensure DNS forwarding and valid HTTPS certificates are working on your router/VPS.
TXT;
    }
}
