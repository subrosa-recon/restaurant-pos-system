<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How an order reaches the kitchen.
 */
enum OrderType: string
{
    case DINE_IN = 'dine_in';
    case TAKEAWAY = 'takeaway';
    case ONLINE_PICKUP = 'online_pickup';

    /**
     * Human-readable order type for tickets, receipts and filters.
     */
    public function label(): string
    {
        return match ($this) {
            self::DINE_IN => 'Dine-In',
            self::TAKEAWAY => 'Takeaway',
            self::ONLINE_PICKUP => 'Online Pickup',
        };
    }

    /**
     * Whether the order requires a physical table assignment.
     */
    public function requiresTable(): bool
    {
        return $this === self::DINE_IN;
    }

    /**
     * Whether the order is eligible for service charge under config/restaurant.php.
     */
    public function isEligibleForServiceCharge(): bool
    {
        return in_array($this->value, config('restaurant.tax.service_charge_applies_to', []), true);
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
}
