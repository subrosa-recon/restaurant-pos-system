<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\StaffRole;

/**
 * Central role-to-ability matrix used by authorization and staff navigation.
 */
final class RolePermissions
{
    /**
     * @return list<string>
     */
    public static function permissionsFor(StaffRole $role): array
    {
        return match ($role) {
            StaffRole::SUPER_ADMIN => ['*'],
            StaffRole::MANAGER => [
                'orders.view', 'orders.manage', 'orders.tables', 'pos.access', 'pos.void',
                'pos.refund', 'kitchen.view', 'kitchen.update', 'setup.manage',
                'inventory.manage', 'promos.manage', 'reports.view', 'staff.manage', 'audit.view',
            ],
            StaffRole::CASHIER => ['orders.view', 'orders.manage', 'orders.tables', 'pos.access'],
            StaffRole::WAITER => ['orders.view', 'orders.create', 'orders.tables', 'orders.serve'],
            StaffRole::KITCHEN => ['kitchen.view', 'kitchen.update'],
        };
    }

    public static function can(StaffRole $role, string $permission): bool
    {
        $permissions = self::permissionsFor($role);

        return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
    }

    /**
     * @return list<array{label: string, route: string, permission: string, icon: string}>
     */
    public static function navigationFor(StaffRole $role): array
    {
        $navigation = [
            ['label' => 'Live Orders', 'route' => 'orders.index', 'permission' => 'orders.view', 'icon' => 'receipt'],
            ['label' => 'Table Floor', 'route' => 'orders.tables', 'permission' => 'orders.tables', 'icon' => 'tables'],
            ['label' => 'POS Terminal', 'route' => 'pos.terminal', 'permission' => 'pos.access', 'icon' => 'register'],
            ['label' => 'Kitchen KDS', 'route' => 'kitchen.kds', 'permission' => 'kitchen.view', 'icon' => 'flame'],
            ['label' => 'Menu & Setup', 'route' => 'setup.index', 'permission' => 'setup.manage', 'icon' => 'sliders'],
            ['label' => 'Sales Reports', 'route' => 'reports.index', 'permission' => 'reports.view', 'icon' => 'chart'],
            ['label' => 'Staff & Roles', 'route' => 'staff.users', 'permission' => 'staff.manage', 'icon' => 'users'],
        ];

        return array_values(array_filter(
            $navigation,
            static fn (array $item): bool => self::can($role, $item['permission']),
        ));
    }

    /**
     * @return list<string>
     */
    public static function allPermissions(): array
    {
        $permissions = [];

        foreach (StaffRole::cases() as $role) {
            $permissions = [...$permissions, ...self::permissionsFor($role)];
        }

        return array_values(array_unique(array_filter($permissions, static fn (string $permission): bool => $permission !== '*')));
    }
}
