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
            ['name' => 'Manage Multi-Router', 'slug' => 'router.manage', 'module' => 'router'],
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

            // Hotspot & Voucher System (Bagian 13)
            ['name' => 'View Vouchers & Packages', 'slug' => 'voucher.view', 'module' => 'voucher'],
            ['name' => 'Create Voucher Packages', 'slug' => 'voucher.create', 'module' => 'voucher'],
            ['name' => 'Edit Voucher Packages', 'slug' => 'voucher.edit', 'module' => 'voucher'],
            ['name' => 'Delete Voucher Packages', 'slug' => 'voucher.delete', 'module' => 'voucher'],
            ['name' => 'Generate Voucher Batches', 'slug' => 'voucher.generate', 'module' => 'voucher'],
            ['name' => 'Sell Vouchers (POS)', 'slug' => 'voucher.sell', 'module' => 'voucher'],
            ['name' => 'Print Vouchers', 'slug' => 'voucher.print', 'module' => 'voucher'],
            ['name' => 'Sync Vouchers to MikroTik', 'slug' => 'voucher.sync', 'module' => 'voucher'],
            ['name' => 'Revoke / Disable Vouchers', 'slug' => 'voucher.revoke', 'module' => 'voucher'],

            // Hotspot Live & Walled Garden
            ['name' => 'View Hotspot Active Users & Hosts', 'slug' => 'hotspot.view', 'module' => 'hotspot'],
            ['name' => 'Kick / Block Hotspot Users', 'slug' => 'hotspot.kick', 'module' => 'hotspot'],

            // Reseller Management
            ['name' => 'Manage Resellers & Stock', 'slug' => 'reseller.manage', 'module' => 'reseller'],
            ['name' => 'Reseller Wallet Deposit', 'slug' => 'reseller.deposit', 'module' => 'reseller'],
            ['name' => 'Reseller Wallet Withdraw', 'slug' => 'reseller.withdraw', 'module' => 'reseller'],
            ['name' => 'Access Own Reseller Portal', 'slug' => 'reseller.portal', 'module' => 'reseller'],

            // Payment, Billing & Financial Reports
            ['name' => 'View Payments & QRIS Orders', 'slug' => 'payment.view', 'module' => 'payment'],
            ['name' => 'Configure Payment Gateways', 'slug' => 'payment.configure', 'module' => 'payment'],
            ['name' => 'Refund Payments & Sales', 'slug' => 'payment.refund', 'module' => 'payment'],
            ['name' => 'Manage Monthly Billing & PPPoE', 'slug' => 'billing.manage', 'module' => 'billing'],
            ['name' => 'View Financial & Sales Reports', 'slug' => 'reports.view', 'module' => 'reports'],
            ['name' => 'Export Financial Reports', 'slug' => 'reports.export', 'module' => 'reports'],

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

        $rolesSpec = [
            'super_admin' => [
                'name' => 'Super Admin',
                'description' => 'Full system access including user management, payment secrets, router credentials, remote reboot, and restore.',
                'perms' => array_keys($permissionModels),
            ],
            'admin' => [
                'name' => 'Admin',
                'description' => 'Manages RT/RW Net customers, vouchers, routers, cashiers, resellers, billing, and financial reports.',
                'perms' => [
                    'dashboard.view', 'monitoring.view', 'monitoring.poll', 'analytics.view',
                    'devices.view', 'devices.manage', 'clients.view', 'clients.manage', 'clients.suspend',
                    'bandwidth.view', 'bandwidth.manage', 'router.view', 'router.manage', 'remote.execute',
                    'backups.view', 'backups.create', 'alerts.view', 'alerts.acknowledge',
                    'voucher.view', 'voucher.create', 'voucher.edit', 'voucher.delete', 'voucher.generate',
                    'voucher.sell', 'voucher.print', 'voucher.sync', 'voucher.revoke',
                    'hotspot.view', 'hotspot.kick',
                    'reseller.manage', 'reseller.deposit', 'reseller.withdraw',
                    'payment.view', 'payment.refund', 'billing.manage',
                    'reports.view', 'reports.export', 'audit.view',
                ],
            ],
            'network_admin' => [
                'name' => 'Network Administrator',
                'description' => 'Monitors network health, manages clients, devices, bandwidth, hotspot sync, backups, and allowed remote actions.',
                'perms' => [
                    'dashboard.view', 'monitoring.view', 'monitoring.poll', 'analytics.view',
                    'devices.view', 'devices.manage', 'clients.view', 'clients.manage', 'clients.suspend',
                    'bandwidth.view', 'bandwidth.manage', 'router.view', 'router.manage', 'remote.execute', 'router.reboot',
                    'backups.view', 'backups.create', 'alerts.view', 'alerts.acknowledge',
                    'voucher.view', 'voucher.create', 'voucher.edit', 'voucher.generate', 'voucher.sell',
                    'voucher.print', 'voucher.sync', 'voucher.revoke',
                    'hotspot.view', 'hotspot.kick', 'billing.manage', 'reports.view', 'audit.view',
                ],
            ],
            'cashier' => [
                'name' => 'Cashier',
                'description' => 'POS voucher sales, thermal printing, and own sales history (zero access to router/payment/system settings).',
                'perms' => [
                    'voucher.view', 'voucher.sell', 'voucher.print', 'payment.view',
                ],
            ],
            'reseller' => [
                'name' => 'Reseller',
                'description' => 'Accesses own wallet balance, assigned voucher stock, voucher selling, commissions, and own reports.',
                'perms' => [
                    'reseller.portal', 'voucher.sell', 'voucher.print',
                ],
            ],
            'technician' => [
                'name' => 'Technician',
                'description' => 'Router monitoring, hotspot active users, device health, and client troubleshooting.',
                'perms' => [
                    'dashboard.view', 'monitoring.view', 'monitoring.poll', 'devices.view',
                    'clients.view', 'router.view', 'hotspot.view', 'hotspot.kick', 'alerts.view',
                ],
            ],
            'viewer' => [
                'name' => 'Viewer',
                'description' => 'Read-only access to dashboards, monitoring, analytics, events, and reports.',
                'perms' => [
                    'dashboard.view', 'monitoring.view', 'analytics.view',
                    'devices.view', 'clients.view', 'bandwidth.view',
                    'router.view', 'backups.view', 'alerts.view', 'voucher.view', 'hotspot.view', 'reports.view',
                ],
            ],
            'customer' => [
                'name' => 'Customer',
                'description' => 'Customer self-service account for personal subscription and order tracking.',
                'perms' => [],
            ],
        ];

        $roleModels = [];
        foreach ($rolesSpec as $slug => $cfg) {
            $role = Role::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $cfg['name'],
                    'description' => $cfg['description'],
                    'is_system' => true,
                ]
            );
            $role->permissions()->sync(
                collect($cfg['perms'])->map(fn ($s) => $permissionModels[$s]->id)
            );
            $roleModels[$slug] = $role;
        }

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
                $superAdmin->roles()->syncWithoutDetaching([$roleModels['super_admin']->id]);
            } else {
                $this->command?->warn('Production mode: skipping default dev accounts. Set SEED_SUPERADMIN_EMAIL and SEED_SUPERADMIN_PASSWORD (>=12 chars) to provision initial Super Admin.');
            }

            return;
        }

        // Local/testing accounts only (firstOrCreate ensures rotated passwords are never overwritten)
        $devAccounts = [
            ['email' => 'superadmin@netcontrol.local', 'name' => 'NOC Super Admin', 'username' => 'superadmin', 'password' => 'NetControl#2026!', 'role' => 'super_admin'],
            ['email' => 'netadmin@netcontrol.local', 'name' => 'Network Administrator', 'username' => 'netadmin', 'password' => 'NetAdmin#2026!', 'role' => 'network_admin'],
            ['email' => 'viewer@netcontrol.local', 'name' => 'NOC Viewer', 'username' => 'viewer', 'password' => 'NetViewer#2026!', 'role' => 'viewer'],
            ['email' => 'cashier@netcontrol.local', 'name' => 'POS Cashier', 'username' => 'cashier', 'password' => 'NetCashier#2026!', 'role' => 'cashier'],
            ['email' => 'reseller@netcontrol.local', 'name' => 'Agen Reseller 01', 'username' => 'reseller01', 'password' => 'NetReseller#2026!', 'role' => 'reseller'],
        ];

        foreach ($devAccounts as $acc) {
            $u = User::query()->firstOrCreate(
                ['email' => $acc['email']],
                [
                    'name' => $acc['name'],
                    'username' => $acc['username'],
                    'password' => Hash::make($acc['password']),
                    'is_active' => true,
                    'timezone' => 'Asia/Jakarta',
                    'email_verified_at' => now(),
                ]
            );
            $u->roles()->syncWithoutDetaching([$roleModels[$acc['role']]->id]);
        }
    }
}
