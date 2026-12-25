@props(['icon' => 'inbox', 'title' => 'No records found', 'message' => 'There are no items matching the current filters.'])
<div class="py-12 px-4 text-center">
    <div class="mx-auto h-12 w-12 rounded-2xl bg-indigo-500/10 dark:bg-indigo-500/15 ring-1 ring-indigo-500/20 flex items-center justify-center text-indigo-500 dark:text-indigo-400 mb-3.5">
        <i data-lucide="{{ $icon }}" class="w-5 h-5"></i>
    </div>
    <div class="text-sm font-bold text-slate-900 dark:text-white">{{ $title }}</div>
    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-md mx-auto leading-relaxed">{{ $message }}</p>
</div>
