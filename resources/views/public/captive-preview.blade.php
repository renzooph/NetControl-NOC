<x-layouts.public title="Preview Captive Portal (login.trinet.web.id)">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 py-10 space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <div class="text-xs font-mono font-semibold uppercase tracking-wider text-sky-600">login.trinet.web.id</div>
                <h1 class="text-2xl font-extrabold text-slate-900">TRINET Captive Portal Live Preview</h1>
                <p class="text-xs text-slate-500 mt-1">Desain ultra-clean untuk halaman login & status MikroTik Hotspot RB750Gr3.</p>
            </div>
            @auth
                <a href="{{ route('hotspot.portal.download-zip', ['theme' => 'trinet-minimal-light']) }}"
                   class="px-4 py-2.5 rounded-xl bg-[#0F172A] hover:bg-slate-800 text-white text-xs font-bold">
                    Download ZIP MikroTik Hotspot &rarr;
                </a>
            @endauth
        </div>

        <div class="grid lg:grid-cols-2 gap-6">
            <div class="rounded-2xl border border-slate-200 bg-white overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-200 bg-slate-50 text-xs font-mono font-semibold text-slate-600">login.html — Halaman Login Voucher & Member</div>
                <iframe class="w-full h-[540px] bg-[#F8FAFC]" srcdoc="{{ str_replace(['<link rel="stylesheet" href="style.css">', '$(if chap-id)', '$(endif)', '$(if error)', '$(error)', '$(username)', '$(link-login-only)', '$(link-orig)'], ['<style>'.$css.'</style>', '<!--', '-->', '<!--', '', '', '#', '#'], $loginHtml) }}"></iframe>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-200 bg-slate-50 text-xs font-mono font-semibold text-slate-600">status.html — Dashboard Status Pelanggan</div>
                <iframe class="w-full h-[540px] bg-[#F8FAFC]" srcdoc="{{ str_replace(['<link rel="stylesheet" href="style.css">', '$(username)', '$(ip)', '$(uptime)', '$(bytes-out-nice)', '$(bytes-in-nice)', '$(if session-time-left)', '$(session-time-left)', '$(else)', '$(endif)', '$(link-logout)', '$(if refresh-timeout)', '<meta http-equiv="refresh" content="$(refresh-timeout-secs)">'], ['<style>'.$css.'</style>', 'KEL-BUDI', '192.168.88.105', '3h 24m', '1.42 GB', '285 MB', '', '28 Hari', '<!--', '-->', '#', '', ''], $statusHtml) }}"></iframe>
            </div>
        </div>
    </div>
</x-layouts.public>
