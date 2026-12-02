<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Order lifecycle state machine.
 *
 * pending_confirmation -> confirmed -> preparing -> ready -> served -> completed
 * Any non-terminal state may transition to cancelled.
 */
enum OrderStatus: string
{
    case PENDING_CONFIRMATION = 'pending_confirmation';
    case CONFIRMED = 'confirmed';
    case PREPARING = 'preparing';
    case READY = 'ready';
    case SERVED = 'served';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';

    /**
     * Human-readable status for badges and order timelines.
     */
    public function label(): string
    {
        return match ($this) {
            self::PENDING_CONFIRMATION => 'Pending Confirmation',
            self::CONFIRMED => 'Confirmed',
            self::PREPARING => 'Preparing',
            self::READY => 'Ready',
            self::SERVED => 'Served',
            self::COMPLETED => 'Completed',
            self::CANCELLED => 'Cancelled',
        };
    }

    /**
     * Tailwind semantic colour token used by status badges.
     */
    public function badgeColor(): string
    {
        return match ($this) {
            self::PENDING_CONFIRMATION => 'amber',
            self::CONFIRMED => 'sky',
            self::PREPARING => 'orange',
            self::READY => 'emerald',
            self::SERVED => 'teal',
            self::COMPLETED => 'green',
            self::CANCELLED => 'rose',
        };
    }

    /**
     * Full Tailwind badge classes for server-rendered badges.
     */
    public function badgeClasses(): string
    {
        return match ($this->badgeColor()) {
            'amber' => 'bg-amber-100 text-amber-800 ring-amber-600/20',
            'sky' => 'bg-sky-100 text-sky-800 ring-sky-600/20',
            'orange' => 'bg-orange-100 text-orange-800 ring-orange-600/20',
            'emerald' => 'bg-emerald-100 text-emerald-800 ring-emerald-600/20',
            'teal' => 'bg-teal-100 text-teal-800 ring-teal-600/20',
            'green' => 'bg-green-100 text-green-800 ring-green-600/20',
            default => 'bg-rose-100 text-rose-800 ring-rose-600/20',
        };
    }

    /**
     * Terminal statuses can no longer move through the kitchen workflow.
     */
    public function isTerminal(): bool
    {
        return in_array($this, [self::COMPLETED, self::CANCELLED], true);
    }

    /**
     * Statuses that should appear on the kitchen display.
     *
     * @return list<self>
     */
    public static function kitchenVisible(): array
    {
        return [self::CONFIRMED, self::PREPARING, self::READY];
    }

    /**
     * Statuses considered "active" for the orders hub.
     *
     * @return list<self>
     */
    public static function active(): array
    {
        return [
            self::PENDING_CONFIRMATION,
            self::CONFIRMED,
            self::PREPARING,
            self::READY,
            self::SERVED,
        ];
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
