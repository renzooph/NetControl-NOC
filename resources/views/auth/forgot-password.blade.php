<x-layouts.guest title="Forgot Password">
    <div class="mb-5">
        <h1 class="text-base font-semibold text-slate-900 dark:text-white">Reset Administrator Password</h1>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Enter your registered email address to receive a password reset link.</p>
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

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <div>
            <label for="email" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Email Address</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus class="noc-input">
        </div>
        <button type="submit" class="noc-btn-primary w-full py-2.5 text-sm">Send Reset Link</button>
    </form>

    <div class="mt-4 text-center">
        <a href="{{ route('login') }}" class="text-xs text-sky-600 dark:text-sky-400 hover:underline">Back to Sign In</a>
    </div>
</x-layouts.guest>
