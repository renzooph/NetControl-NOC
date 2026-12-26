<x-layouts.guest title="Sign In">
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

    <form method="POST" action="{{ route('login.store') }}" class="space-y-4" x-data="{ showPassword: false }">
        @csrf

        {{-- Invisible Anti-Bot Honeypot & Signed Timing Token --}}
        <div class="hidden" aria-hidden="true">
            <label for="website">Website</label>
            <input id="website" name="website" type="text" tabindex="-1" autocomplete="off" value="">
        </div>
        @if (! empty($formToken))
            <input type="hidden" name="_form_token" value="{{ $formToken }}">
        @endif

        <div>
            <label for="email" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Email Address</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="noc-input" placeholder="you@domain.com">
        </div>

        <div>
            <div class="flex items-center justify-between mb-1.5">
                <label for="password" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Password</label>
                <a href="{{ route('password.request') }}" class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Forgot password?</a>
            </div>
            <div class="relative">
                <input
                    id="password"
                    name="password"
                    :type="showPassword ? 'text' : 'password'"
                    required
                    autocomplete="current-password"
                    class="noc-input pr-10"
                    placeholder="••••••••••••"
                >
                <button
                    type="button"
                    @click="showPassword = !showPassword"
                    :aria-label="showPassword ? 'Hide password' : 'Show password'"
                    class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 transition cursor-pointer"
                >
                    <i data-lucide="eye" x-show="!showPassword" class="w-4 h-4"></i>
                    <i data-lucide="eye-off" x-show="showPassword" class="w-4 h-4" style="display: none;"></i>
                </button>
            </div>
        </div>

        <div class="flex items-center justify-between pt-0.5">
            <label class="inline-flex items-center gap-2 text-xs text-slate-600 dark:text-slate-400 cursor-pointer">
                <input type="checkbox" name="remember" value="1" class="rounded-md border-slate-300 dark:border-slate-700 text-indigo-600 focus:ring-indigo-500">
                <span>Keep me signed in</span>
            </label>
        </div>

        <button type="submit" class="noc-btn-primary w-full py-3 text-[13px]">
            <span>Sign In</span>
        </button>
    </form>
</x-layouts.guest>
