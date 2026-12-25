<?php

namespace App\Livewire\System;

use App\Models\Role;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Users & Roles (RBAC)')]
class UsersManager extends Component
{
    public bool $showModal = false;

    public ?int $editingUserId = null;

    public string $name = '';

    public string $username = '';

    public string $email = '';

    public string $password = '';

    public int $roleId = 0;

    public bool $isActive = true;

    public function openCreate(): void
    {
        abort_unless(auth()->user()?->hasPermission('users.manage'), 403);
        $this->reset(['editingUserId', 'name', 'username', 'email', 'password']);
        $this->roleId = (int) Role::query()->where('slug', 'viewer')->value('id');
        $this->isActive = true;
        $this->showModal = true;
    }

    public function openEdit(int $userId): void
    {
        abort_unless(auth()->user()?->hasPermission('users.manage'), 403);
        $user = User::query()->with('roles')->findOrFail($userId);
        $this->editingUserId = $user->id;
        $this->name = $user->name;
        $this->username = (string) $user->username;
        $this->email = $user->email;
        $this->password = '';
        $this->roleId = (int) ($user->roles->first()?->id ?? 0);
        $this->isActive = $user->is_active;
        $this->showModal = true;
    }

    public function saveUser(AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('users.manage'), 403);

        $emailUnique = 'unique:users,email'.($this->editingUserId ? ','.$this->editingUserId : '');
        $usernameUnique = 'unique:users,username'.($this->editingUserId ? ','.$this->editingUserId : '');

        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'alpha_dash', 'max:60', $usernameUnique],
            'email' => ['required', 'email', 'max:160', $emailUnique],
            'roleId' => ['required', 'exists:roles,id'],
            'isActive' => ['boolean'],
        ];

        if (! $this->editingUserId || $this->password !== '') {
            $rules['password'] = ['required', Password::min(10)->mixedCase()->numbers()];
        }

        $data = $this->validate($rules);

        if ($this->editingUserId) {
            $user = User::query()->findOrFail($this->editingUserId);
            $payload = [
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'],
                'is_active' => $data['isActive'],
            ];
            if ($this->password !== '') {
                $payload['password'] = Hash::make($this->password);
            }
            $user->update($payload);
            $user->roles()->sync([$data['roleId']]);
            $audit->log('user.updated', 'system', "Updated user [{$user->email}].", $user);
            $msg = "User [{$user->name}] updated.";
        } else {
            $user = User::query()->create([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'],
                'password' => Hash::make($this->password),
                'is_active' => $data['isActive'],
                'timezone' => 'Asia/Jakarta',
            ]);
            $user->roles()->sync([$data['roleId']]);
            $audit->log('user.created', 'system', "Created user [{$user->email}].", $user);
            $msg = "User [{$user->name}] created.";
        }

        $this->showModal = false;
        $this->dispatch('noc-toast', message: $msg, type: 'success');
    }

    public function toggleActive(int $userId, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('users.manage'), 403);
        if ($userId === auth()->id()) {
            $this->dispatch('noc-toast', message: 'You cannot deactivate your own active Super Admin session.', type: 'error');

            return;
        }
        $user = User::query()->findOrFail($userId);
        $user->update(['is_active' => ! $user->is_active]);
        $audit->log('user.status_changed', 'system', "Set user [{$user->email}] active=".($user->is_active ? 'true' : 'false').'.', $user);
        $this->dispatch('noc-toast', message: "Account status updated for [{$user->name}].", type: 'info');
    }

    public function render()
    {
        return view('livewire.system.users-manager', [
            'users' => User::query()->with('roles')->orderBy('name')->get(),
            'roles' => Role::query()->with('permissions')->orderBy('id')->get(),
        ]);
    }
}
