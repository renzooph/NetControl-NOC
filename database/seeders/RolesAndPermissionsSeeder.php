<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            // Dashboard & Monitoring
            ['name' => 'View NOC Dashboard', 'slug' => 'dashboard.view', 'module' => 'dashboard'],
            ['name' => 'View Live Traffic', 'slug' => 'monitoring.view', 'module' => 'monitoring'],
            ['name' => 'Trigger Manual Poll', 'slug' => 'monitoring.poll', 'module' => 'monitoring'],
            ['name' => 'View Analytics', 'slug' => 'analytics.view', 'module' => 'analytics'],
            ['name' => 'View Topology & Devices', 'slug' => 'devices.view', 'module' => 'devices'],
            ['name' => 'Manage Network Devices', 'slug' => 'devices.manage', 'module' => 'devices'],

            // Clients & Client Devices
            ['name' => 'View Clients', 'slug' => 'clients.view', 'module' => 'clients'],
            ['name' => 'Manage Clients', 'slug' => 'clients.manage', 'module' => 'clients'],
            ['name' => 'Suspend & Restore Clients', 'slug' => 'clients.suspend', 'module' => 'clients'],

            // Bandwidth
            ['name' => 'View Bandwidth Policies', 'slug' => 'bandwidth.view', 'module' => 'bandwidth'],
            ['name' => 'Manage Bandwidth Policies', 'slug' => 'bandwidth.manage', 'module' => 'bandwidth'],

            // Router & Remote Actions
            ['name' => 'View Router Management', 'slug' => 'router.view', 'module' => 'router'],
            ['name' => 'Configure Router Connection', 'slug' => 'router.configure', 'module' => 'router'],
            ['name' => 'Execute Remote Actions', 'slug' => 'remote.execute', 'module' => 'router'],
            ['name' => 'Reboot Router', 'slug' => 'router.reboot', 'module' => 'router'],

            // Backups
            ['name' => 'View Backups', 'slug' => 'backups.view', 'module' => 'backups'],
            ['name' => 'Create Backups', 'slug' => 'backups.create', 'module' => 'backups'],
            ['name' => 'Restore Backups', 'slug' => 'backups.restore', 'module' => 'backups'],

            // Alerts & Notifications
            ['name' => 'View Alerts', 'slug' => 'alerts.view', 'module' => 'alerts'],
            ['name' => 'Acknowledge Alerts', 'slug' => 'alerts.acknowledge', 'module' => 'alerts'],
            ['name' => 'Manage Alert Rules & Telegram', 'slug' => 'alerts.manage', 'module' => 'alerts'],

            // System & Security
            ['name' => 'View Audit Logs', 'slug' => 'audit.view', 'module' => 'system'],
            ['name' => 'Manage Users & Roles', 'slug' => 'users.manage', 'module' => 'system'],
            ['name' => 'Manage System Settings', 'slug' => 'settings.manage', 'module' => 'system'],
        ];

        $permissionModels = [];
        foreach ($permissions as $perm) {
            $permissionModels[$perm['slug']] = Permission::query()->updateOrCreate(
                ['slug' => $perm['slug']],
                $perm
            );
        }

        $superAdminRole = Role::query()->updateOrCreate(
            ['slug' => 'super_admin'],
            [
                'name' => 'Super Admin',
                'description' => 'Full system access including user management, system configuration, remote reboot, and backup restore.',
                'is_system' => true,
            ]
        );

        $networkAdminRole = Role::query()->updateOrCreate(
            ['slug' => 'network_admin'],
            [
                'name' => 'Network Administrator',
                'description' => 'Monitors network health, manages clients, devices, bandwidth policies, backups, and allowed remote actions.',
                'is_system' => true,
            ]
        );

        $viewerRole = Role::query()->updateOrCreate(
            ['slug' => 'viewer'],
            [
                'name' => 'Viewer',
                'description' => 'Read-only access to dashboards, monitoring, analytics, events, and reports.',
                'is_system' => true,
            ]
        );

        $superAdminRole->permissions()->sync(collect($permissionModels)->pluck('id'));

        $networkAdminSlugs = [
            'dashboard.view', 'monitoring.view', 'monitoring.poll', 'analytics.view',
            'devices.view', 'devices.manage',
            'clients.view', 'clients.manage', 'clients.suspend',
            'bandwidth.view', 'bandwidth.manage',
            'router.view', 'remote.execute', 'router.reboot',
            'backups.view', 'backups.create',
            'alerts.view', 'alerts.acknowledge',
            'audit.view',
        ];
        $networkAdminRole->permissions()->sync(
            collect($networkAdminSlugs)->map(fn ($s) => $permissionModels[$s]->id)
        );

        $viewerSlugs = [
            'dashboard.view', 'monitoring.view', 'analytics.view',
            'devices.view', 'clients.view', 'bandwidth.view',
            'router.view', 'backups.view', 'alerts.view',
        ];
        $viewerRole->permissions()->sync(
            collect($viewerSlugs)->map(fn ($s) => $permissionModels[$s]->id)
        );

        // Never seed hardcoded dev passwords in production and never overwrite existing rotated passwords
        if (app()->environment('production')) {
            $prodEmail = (string) env('SEED_SUPERADMIN_EMAIL', '');
            $prodPassword = (string) env('SEED_SUPERADMIN_PASSWORD', '');

            if ($prodEmail !== '' && strlen($prodPassword) >= 12) {
                $superAdmin = User::query()->firstOrCreate(
                    ['email' => $prodEmail],
                    [
                        'name' => 'NOC Super Admin',
                        'username' => 'superadmin',
                        'password' => Hash::make($prodPassword),
                        'is_active' => true,
                        'timezone' => 'Asia/Jakarta',
                        'email_verified_at' => now(),
                    ]
                );
                $superAdmin->roles()->syncWithoutDetaching([$superAdminRole->id]);
            } else {
                $this->command?->warn('Production mode: skipping default dev accounts. Set SEED_SUPERADMIN_EMAIL and SEED_SUPERADMIN_PASSWORD (>=12 chars) to provision initial Super Admin.');
            }

            return;
        }

        // Local/testing accounts only (firstOrCreate ensures rotated passwords are never overwritten)
        $superAdmin = User::query()->firstOrCreate(
            ['email' => 'superadmin@netcontrol.local'],
            [
                'name' => 'NOC Super Admin',
                'username' => 'superadmin',
                'password' => Hash::make('NetControl#2026!'),
                'is_active' => true,
                'timezone' => 'Asia/Jakarta',
                'email_verified_at' => now(),
            ]
        );
        $superAdmin->roles()->syncWithoutDetaching([$superAdminRole->id]);

        $netAdmin = User::query()->firstOrCreate(
            ['email' => 'netadmin@netcontrol.local'],
            [
                'name' => 'Network Administrator',
                'username' => 'netadmin',
                'password' => Hash::make('NetAdmin#2026!'),
                'is_active' => true,
                'timezone' => 'Asia/Jakarta',
                'email_verified_at' => now(),
            ]
        );
        $netAdmin->roles()->syncWithoutDetaching([$networkAdminRole->id]);

        $viewer = User::query()->firstOrCreate(
            ['email' => 'viewer@netcontrol.local'],
            [
                'name' => 'NOC Viewer',
                'username' => 'viewer',
                'password' => Hash::make('NetViewer#2026!'),
                'is_active' => true,
                'timezone' => 'Asia/Jakarta',
                'email_verified_at' => now(),
            ]
        );
        $viewer->roles()->syncWithoutDetaching([$viewerRole->id]);
    }
}
