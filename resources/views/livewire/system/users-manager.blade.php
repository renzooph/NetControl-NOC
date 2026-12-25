@php
    use App\Support\Formatters;
    $palette = ['from-indigo-500 to-blue-600', 'from-emerald-500 to-teal-500', 'from-violet-500 to-purple-600', 'from-sky-500 to-cyan-500'];
@endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Users &amp; Role-Based Access Control</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Least-privilege access across Super Admin, Network Administrator, and Viewer roles.</p>
        </div>
        <button wire:click="openCreate" class="noc-btn-primary">
            <i data-lucide="user-plus" class="w-3.5 h-3.5"></i>
            <span>Add User</span>
        </button>
    </div>

    <div class="noc-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr>
                        <th class="noc-table-th">Administrator</th>
                        <th class="noc-table-th">Role</th>
                        <th class="noc-table-th">Status</th>
                        <th class="noc-table-th">Last Login (WIB)</th>
                        <th class="noc-table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $idx => $u)
                        @php $ini = collect(explode(' ', trim($u->name)))->filter()->map(fn ($p) => strtoupper(substr($p, 0, 1)))->take(2)->implode(''); @endphp
                        <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                            <td class="noc-table-td">
                                <div class="flex items-center gap-3">
                                    <div class="h-9 w-9 rounded-full bg-gradient-to-br {{ $palette[$idx % count($palette)] }} text-white text-xs font-bold flex items-center justify-center shrink-0">
                                        {{ $ini }}
                                    </div>
                                    <div>
                                        <div class="font-bold text-slate-900 dark:text-white">{{ $u->name }}</div>
                                        <div class="text-[11px] font-mono text-slate-500">{{ $u->email }} · {{ $u->username }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="noc-table-td"><span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-500/10 text-indigo-700 dark:text-indigo-300">{{ $u->primaryRoleName() }}</span></td>
                            <td class="noc-table-td"><x-noc.status-badge :status="$u->is_active ? 'active' : 'suspended'" :label="$u->is_active ? 'ACTIVE' : 'DISABLED'" /></td>
                            <td class="noc-table-td num-mono text-[11px] text-slate-500">{{ Formatters::jakartaTime($u->last_login_at, 'd M H:i') }} {{ $u->last_login_ip ? '· '.$u->last_login_ip : '' }}</td>
                            <td class="noc-table-td text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    <button wire:click="openEdit({{ $u->id }})" title="Edit User" class="noc-icon-btn">
                                        <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                    </button>
                                    <button wire:click="toggleActive({{ $u->id }})" title="{{ $u->is_active ? 'Disable Account' : 'Enable Account' }}" class="noc-icon-btn-danger">
                                        <i data-lucide="{{ $u->is_active ? 'user-x' : 'user-check' }}" class="w-3.5 h-3.5"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Roles & Permissions Matrix --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        @foreach ($roles as $role)
            <div class="noc-card p-5 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="text-sm font-bold text-slate-900 dark:text-white">{{ $role->name }}</span>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-semibold bg-violet-500/10 text-violet-700 dark:text-violet-300">{{ $role->permissions->count() }} perms</span>
                </div>
                <p class="text-xs text-slate-500 leading-relaxed">{{ $role->description }}</p>
                <div class="flex flex-wrap gap-1.5 pt-1">
                    @foreach ($role->permissions->take(8) as $p)
                        <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-white/[0.06] text-[10px] font-mono text-slate-600 dark:text-slate-300">{{ $p->slug }}</span>
                    @endforeach
                    @if ($role->permissions->count() > 8)
                        <span class="text-[10px] font-medium text-indigo-500">+{{ $role->permissions->count() - 8 }} more</span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    @if ($showModal)
        <div class="noc-modal-backdrop">
            <div class="noc-card w-full max-w-md p-6 space-y-5">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ $editingUserId ? 'Edit User' : 'Create User Account' }}</h3>
                    <button wire:click="$set('showModal', false)" class="noc-icon-btn"><i data-lucide="x" class="w-4 h-4"></i></button>
                </div>
                <form wire:submit="saveUser" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Full Name</label>
                        <input type="text" wire:model="name" class="noc-input" required>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">Username</label>
                            <input type="text" wire:model="username" class="noc-input font-mono" required>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold mb-1.5">Role</label>
                            <select wire:model="roleId" class="noc-input" required>
                                @foreach ($roles as $r)
                                    <option value="{{ $r->id }}">{{ $r->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Email</label>
                        <input type="email" wire:model="email" class="noc-input" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1.5">Password {{ $editingUserId ? '(blank to keep)' : '(min 10 chars, mixed case + num)' }}</label>
                        <input type="password" wire:model="password" class="noc-input" @required(! $editingUserId)>
                        @error('password') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                    </div>
                    <label class="inline-flex items-center gap-2 text-xs font-medium cursor-pointer">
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
