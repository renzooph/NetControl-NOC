<x-layouts.guest title="Two-Factor Verification">
    <div class="mb-5">
        <h1 class="text-sm font-bold text-slate-900 dark:text-white">Two-Factor Authentication</h1>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Enter the 6-digit code from your authenticator app or a one-time recovery code.</p>
    </div>

    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3.5 py-2.5 text-xs font-medium text-rose-700 dark:text-rose-300">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('two-factor.verify') }}" class="space-y-4">
        @csrf
        <div>
            <label for="code" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Verification Code</label>
            <input id="code" name="code" type="text" required autofocus autocomplete="one-time-code" class="noc-input font-mono text-center tracking-[0.25em] text-base" placeholder="000000">
        </div>

        <button type="submit" class="noc-btn-primary w-full py-3 text-[13px]">
            <span>Verify &amp; Sign In</span>
        </button>
    </form>

    <div class="mt-4 text-center">
        <a href="{{ route('login') }}" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">&larr; Back to Sign In</a>
    </div>
</x-layouts.guest>
