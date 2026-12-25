@props(['icon' => 'inbox', 'title' => 'No records found', 'message' => 'There are no items matching the current filters.'])
<div class="py-12 px-4 text-center">
    <div class="mx-auto h-10 w-10 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-400 mb-3">
        <i data-lucide="{{ $icon }}" class="w-5 h-5"></i>
    </div>
    <div class="text-sm font-semibold text-slate-900 dark:text-white">{{ $title }}</div>
    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-md mx-auto">{{ $message }}</p>
</div>
