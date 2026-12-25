<x-layouts.guest title="Set New Password">
    <div class="mb-5">
        <h1 class="text-base font-semibold text-slate-900 dark:text-white">Set New Password</h1>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Choose a strong password (minimum 10 characters with mixed case and numbers).</p>
    </div>

    @if ($errors->any())
        <div class="mb-4 rounded-md border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs text-rose-700 dark:text-rose-300">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div>
            <label for="email" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Email Address</label>
            <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required class="noc-input">
        </div>

        <div>
            <label for="password" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">New Password</label>
            <input id="password" name="password" type="password" required class="noc-input">
        </div>

        <div>
            <label for="password_confirmation" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Confirm Password</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required class="noc-input">
        </div>

        <button type="submit" class="noc-btn-primary w-full py-2.5 text-sm">Update Password</button>
    </form>
</x-layouts.guest>
