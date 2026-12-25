@php use App\Support\Formatters; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Users &amp; Role-Based Access Control (RBAC)</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Least-privilege access across Super Admin, Network Administrator, and Viewer roles.</p>
        </div>
        <button wire:click="openCreate" class="noc-btn-primary">
            <i data-lucide="user-plus" class="w-3.5 h-3.5"></i> Add User
        </button>
    </div>

    <div class="noc-card overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr>
                    <th class="noc-table-th">User</th>
                    <th class="noc-table-th">Role</th>
                    <th class="noc-table-th">Status</th>
                    <th class="noc-table-th">Last Login (WIB)</th>
                    <th class="noc-table-th text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($users as $u)
                    <tr>
                        <td class="noc-table-td">
                            <div class="font-semibold text-slate-900 dark:text-white">{{ $u->name }}</div>
                            <div class="text-[11px] font-mono text-slate-500">{{ $u->email }} ({{ $u->username }})</div>
                        </td>
                        <td class="noc-table-td font-mono">{{ $u->primaryRoleName() }}</td>
                        <td class="noc-table-td"><x-noc.status-badge :status="$u->is_active ? 'active' : 'suspended'" :label="$u->is_active ? 'ACTIVE' : 'DISABLED'" /></td>
                        <td class="noc-table-td font-mono text-[11px]">{{ Formatters::jakartaTime($u->last_login_at, 'd M H:i') }} {{ $u->last_login_ip ? '· '.$u->last_login_ip : '' }}</td>
                        <td class="noc-table-td text-right space-x-2">
                            <button wire:click="openEdit({{ $u->id }})" class="text-[11px] text-sky-600 dark:text-sky-400 hover:underline cursor-pointer">Edit</button>
                            <button wire:click="toggleActive({{ $u->id }})" class="text-[11px] text-amber-600 dark:text-amber-400 hover:underline cursor-pointer">{{ $u->is_active ? 'Disable' : 'Enable' }}</button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Roles & Permissions Summary --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        @foreach ($roles as $role)
            <div class="noc-card p-4 space-y-2.5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-900 dark:text-white">{{ $role->name }}</span>
                    <span class="text-[10px] font-mono text-slate-400">{{ $role->permissions->count() }} perms</span>
                </div>
                <p class="text-[11px] text-slate-500">{{ $role->description }}</p>
                <div class="flex flex-wrap gap-1 pt-1">
                    @foreach ($role->permissions->take(8) as $p)
                        <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[10px] font-mono text-slate-600 dark:text-slate-300">{{ $p->slug }}</span>
                    @endforeach
                    @if ($role->permissions->count() > 8)
                        <span class="text-[10px] text-slate-400">+{{ $role->permissions->count() - 8 }} more</span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    @if ($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4">
            <div class="noc-card w-full max-w-md p-5 space-y-4">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ $editingUserId ? 'Edit User' : 'Create User Account' }}</h3>
                <form wire:submit="saveUser" class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium mb-1">Full Name</label>
                        <input type="text" wire:model="name" class="noc-input" required>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium mb-1">Username</label>
                            <input type="text" wire:model="username" class="noc-input font-mono" required>
                        </div>
                        <div>
                            <label class="block text-xs font-medium mb-1">Role</label>
                            <select wire:model="roleId" class="noc-input" required>
                                @foreach ($roles as $r)
                                    <option value="{{ $r->id }}">{{ $r->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">Email</label>
                        <input type="email" wire:model="email" class="noc-input" required>
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">Password {{ $editingUserId ? '(blank to keep unchanged)' : '(min 10 chars, mixed case + number)' }}</label>
                        <input type="password" wire:model="password" class="noc-input" @required(! $editingUserId)>
                        @error('password') <span class="text-[11px] text-rose-500">{{ $message }}</span> @enderror
                    </div>
                    <label class="inline-flex items-center gap-2 text-xs">
                        <input type="checkbox" wire:model="isActive" class="rounded"> Account active
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showModal', false)" class="noc-btn-secondary">Cancel</button>
                        <button type="submit" class="noc-btn-primary">Save User</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
