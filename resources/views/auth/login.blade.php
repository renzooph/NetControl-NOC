<x-layouts.guest title="Sign In">
    <div class="mb-6">
        <h1 class="text-base font-semibold text-slate-900 dark:text-white">Administrator Sign In</h1>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Authenticate to access the NetControl Network Operations Center.</p>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-xs text-emerald-700 dark:text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4 rounded-md border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs text-rose-700 dark:text-rose-300">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="space-y-4">
        @csrf
        <div>
            <label for="email" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Email Address</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="noc-input" placeholder="superadmin@netcontrol.local">
        </div>

        <div>
            <div class="flex items-center justify-between mb-1">
                <label for="password" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Password</label>
                <a href="{{ route('password.request') }}" class="text-[11px] text-sky-600 dark:text-sky-400 hover:underline">Forgot password?</a>
            </div>
            <input id="password" name="password" type="password" required autocomplete="current-password" class="noc-input" placeholder="••••••••••••">
        </div>

        <div class="flex items-center justify-between pt-1">
            <label class="inline-flex items-center gap-2 text-xs text-slate-600 dark:text-slate-400 cursor-pointer">
                <input type="checkbox" name="remember" value="1" class="rounded border-slate-300 dark:border-slate-700 text-sky-600 focus:ring-sky-500">
                <span>Keep session active</span>
            </label>
        </div>

        <button type="submit" class="noc-btn-primary w-full py-2.5 text-sm">
            <i data-lucide="shield-check" class="w-4 h-4"></i>
            Sign In to NOC
        </button>
    </form>

    @if (app()->environment('local'))
        <div class="mt-6 pt-4 border-t border-slate-200 dark:border-slate-800">
            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-2">Local Dev Accounts (Seeded)</div>
            <div class="space-y-1 text-[11px] font-mono text-slate-600 dark:text-slate-400">
                <div>Super Admin: <span class="text-slate-900 dark:text-slate-200">superadmin@netcontrol.local</span> / NetControl#2026!</div>
                <div>Net Admin: <span class="text-slate-900 dark:text-slate-200">netadmin@netcontrol.local</span> / NetAdmin#2026!</div>
                <div>Viewer: <span class="text-slate-900 dark:text-slate-200">viewer@netcontrol.local</span> / NetViewer#2026!</div>
            </div>
        </div>
    @endif
</x-layouts.guest>
