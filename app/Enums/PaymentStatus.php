<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Settlement state of an order.
 */
enum PaymentStatus: string
{
    case UNPAID = 'unpaid';
    case PAID = 'paid';
    case PARTIALLY_PAID = 'partially_paid';
    case REFUNDED = 'refunded';
    case VOIDED = 'voided';

    /**
     * Human-readable payment status for badges and receipts.
     */
    public function label(): string
    {
        return match ($this) {
            self::UNPAID => 'Unpaid',
            self::PAID => 'Paid',
            self::PARTIALLY_PAID => 'Partially Paid',
            self::REFUNDED => 'Refunded',
            self::VOIDED => 'Voided',
        };
    }

    /**
     * Tailwind semantic colour token used by payment badges.
     */
    public function badgeColor(): string
    {
        return match ($this) {
            self::UNPAID => 'rose',
            self::PAID => 'emerald',
            self::PARTIALLY_PAID => 'amber',
            self::REFUNDED => 'violet',
            self::VOIDED => 'slate',
        };
    }

    /**
     * Whether the order still owes money.
     */
    public function hasOutstandingBalance(): bool
    {
        return in_array($this, [self::UNPAID, self::PARTIALLY_PAID], true);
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
