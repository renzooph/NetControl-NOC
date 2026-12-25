<x-layouts.guest title="Sign In">
    <div class="mb-6">
        <h1 class="text-lg font-bold tracking-tight text-slate-900 dark:text-white">Welcome back</h1>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Sign in to manage your gateway, bandwidth policies, and telemetry.</p>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3.5 py-2.5 text-xs font-medium text-emerald-700 dark:text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3.5 py-2.5 text-xs font-medium text-rose-700 dark:text-rose-300">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="space-y-4">
        @csrf
        <div>
            <label for="email" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Email Address</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="noc-input" placeholder="admin@netcontrol.local">
        </div>

        <div>
            <div class="flex items-center justify-between mb-1.5">
                <label for="password" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Password</label>
                <a href="{{ route('password.request') }}" class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Forgot password?</a>
            </div>
            <input id="password" name="password" type="password" required autocomplete="current-password" class="noc-input" placeholder="••••••••••••">
        </div>

        <div class="flex items-center justify-between pt-0.5">
            <label class="inline-flex items-center gap-2 text-xs text-slate-600 dark:text-slate-400 cursor-pointer">
                <input type="checkbox" name="remember" value="1" class="rounded-md border-slate-300 dark:border-slate-700 text-indigo-600 focus:ring-indigo-500">
                <span>Keep me signed in</span>
            </label>
        </div>

        <button type="submit" class="noc-btn-primary w-full py-3 text-[13px]">
            <i data-lucide="shield-check" class="w-4 h-4"></i>
            <span>Sign In to NOC</span>
        </button>
    </form>

    @if (app()->environment('local'))
        <div class="mt-6 pt-4 border-t border-slate-200/70 dark:border-white/[0.07]">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2">Local Dev Accounts</div>
            <div class="space-y-1.5 text-[11px] font-mono text-slate-600 dark:text-slate-400">
                <div class="flex justify-between gap-2"><span>superadmin@netcontrol.local</span><span class="text-slate-900 dark:text-slate-200">NetControl#2026!</span></div>
                <div class="flex justify-between gap-2"><span>netadmin@netcontrol.local</span><span class="text-slate-900 dark:text-slate-200">NetAdmin#2026!</span></div>
                <div class="flex justify-between gap-2"><span>viewer@netcontrol.local</span><span class="text-slate-900 dark:text-slate-200">NetViewer#2026!</span></div>
            </div>
        </div>
    @endif
</x-layouts.guest>
