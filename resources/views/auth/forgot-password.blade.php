<x-layouts.guest title="Forgot Password">
    <div class="mb-6">
        <h1 class="text-lg font-bold tracking-tight text-slate-900 dark:text-white">Reset Password</h1>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Enter your registered administrator email to receive a reset link.</p>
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

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <div>
            <label for="email" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Email Address</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus class="noc-input" placeholder="admin@netcontrol.local">
        </div>
        <button type="submit" class="noc-btn-primary w-full py-3 text-[13px]">Send Reset Link</button>
    </form>

    <div class="mt-5 text-center">
        <a href="{{ route('login') }}" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">&larr; Back to Sign In</a>
    </div>
</x-layouts.guest>
