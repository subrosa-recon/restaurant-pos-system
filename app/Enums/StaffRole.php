<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Canonical staff roles.
 *
 * The raw values are stored in MSSQL as NVARCHAR(50). Never change a case
 * value once seeded — downstream permissions and audit records depend on it.
 */
enum StaffRole: string
{
    case SUPER_ADMIN = 'super_admin';
    case MANAGER = 'manager';
    case CASHIER = 'cashier';
    case WAITER = 'waiter';
    case KITCHEN = 'kitchen';

    /**
     * Human-readable role title for the UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::SUPER_ADMIN => 'Super Admin / Owner',
            self::MANAGER => 'Restaurant Manager',
            self::CASHIER => 'Cashier / POS Operator',
            self::WAITER => 'Waiter / Server',
            self::KITCHEN => 'Kitchen Staff / Chef',
        };
    }

    /**
     * Named route the role lands on after authentication.
     *
     * Routes are registered in Stage 3; the names are part of the role
     * contract now so redirects never drift from the permission matrix.
     */
    public function defaultRoute(): string
    {
        return match ($this) {
            self::SUPER_ADMIN, self::MANAGER => 'orders.index',
            self::CASHIER => 'pos.terminal',
            self::WAITER => 'orders.tables',
            self::KITCHEN => 'kitchen.kds',
        };
    }

    /**
     * Raw values for validation rules and database comparisons.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Value/label pairs for select inputs.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * Roles that may access back-office administration screens.
     *
     * @return list<self>
     */
    public static function backOfficeRoles(): array
    {
        return [self::SUPER_ADMIN, self::MANAGER];
    }
}
