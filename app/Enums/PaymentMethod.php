<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Accepted tender types at the POS and customer checkout.
 */
enum PaymentMethod: string
{
    case CASH = 'cash';
    case QR_DUITNOW = 'qr_duitnow';
    case CARD = 'card';
    case E_WALLET = 'e_wallet';

    /**
     * Human-readable tender label for the payment modal and receipts.
     */
    public function label(): string
    {
        return match ($this) {
            self::CASH => 'Cash',
            self::QR_DUITNOW => 'QR DuitNow',
            self::CARD => 'Credit / Debit Card',
            self::E_WALLET => 'E-Wallet',
        };
    }

    /**
     * Only cash requires a physical cash drawer shift.
     */
    public function requiresDrawer(): bool
    {
        return $this === self::CASH;
    }

    /**
     * Whether the tender is settled instantly by a payment provider.
     */
    public function isElectronic(): bool
    {
        return ! $this->requiresDrawer();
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
