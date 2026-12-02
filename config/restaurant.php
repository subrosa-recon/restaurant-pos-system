<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Restaurant Identity
    |--------------------------------------------------------------------------
    |
    | Branding values used by customer-facing layouts, receipts and kitchen
    | tickets. These are intentionally environment-driven so each deployment
    | can present its own storefront without touching application code.
    |
    */

    'name' => env('RESTAURANT_NAME', 'Restoran Digital POS'),

    'timezone' => env('RESTAURANT_TIMEZONE', 'Asia/Kuala_Lumpur'),

    'tailscale_url' => env('TAILSCALE_URL'),

    /*
    |--------------------------------------------------------------------------
    | Currency
    |--------------------------------------------------------------------------
    |
    | The canonical money contract for the whole system. All monetary values
    | are stored as DECIMAL(12, 2) in MSSQL and rendered with this metadata.
    |
    */

    'currency' => [
        'code' => env('RESTAURANT_CURRENCY', 'MYR'),
        'symbol' => env('RESTAURANT_CURRENCY_SYMBOL', 'RM'),
        'decimals' => 2,
        'symbol_position' => 'before',
        'thousands_separator' => ',',
        'decimal_separator' => '.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Tax & Service Charge
    |--------------------------------------------------------------------------
    |
    | Malaysian SST defaults. Rates are expressed as decimal fractions so they
    | can be multiplied directly against a subtotal (0.06 === 6%).
    |
    */

    'tax' => [
        'sst_enabled' => true,
        'sst_rate' => (float) env('RESTAURANT_SST_RATE', 0.06),
        'service_charge_enabled' => true,
        'service_charge_rate' => (float) env('RESTAURANT_SERVICE_CHARGE_RATE', 0.10),
        'service_charge_applies_to' => ['dine_in'],
        'prices_include_tax' => false,
        'rounding_mode' => 'nearest_cent',
    ],

    /*
    |--------------------------------------------------------------------------
    | Customer Ordering
    |--------------------------------------------------------------------------
    |
    | Guest ordering is login-free by design. QR table tokens expire so a
    | photographed code cannot be replayed indefinitely from outside the
    | restaurant. Order numbers use the ORD-YYYYMMDD-#### convention.
    |
    */

    'ordering' => [
        'require_customer_login' => false,
        'table_session_ttl_minutes' => (int) env('RESTAURANT_TABLE_SESSION_TTL', 180),
        'order_number_prefix' => 'ORD',
        'qr_token_ttl_minutes' => (int) env('RESTAURANT_QR_TOKEN_TTL', 180),
        'max_orders_per_minute' => 5,
        'allow_add_more_items' => true,
        'pickup_pin_length' => 4,
    ],

    /*
    |--------------------------------------------------------------------------
    | Point of Sale
    |--------------------------------------------------------------------------
    |
    | Terminal behaviour and receipt hardware defaults. Paper width is in
    | millimetres and drives the thermal print stylesheet.
    |
    */

    'pos' => [
        'allow_negative_stock' => false,
        'require_shift_open_for_cash' => true,
        'receipt_paper_width_mm' => (int) env('RESTAURANT_RECEIPT_PAPER_WIDTH', 80),
        'receipt_characters_per_line' => 42,
        'cash_rounding_increment' => 0.05,
        'auto_lock_after_minutes' => 3,
        'quick_denominations' => [1, 5, 10, 20, 50, 100],
    ],

    /*
    |--------------------------------------------------------------------------
    | Receipt & Kitchen Ticket
    |--------------------------------------------------------------------------
    |
    | Header/footer text is intentionally generic in Stage 1. Stage 6 (Setup)
    | will allow managers to override these from the database.
    |
    */

    'receipt' => [
        'header' => env('RESTAURANT_NAME', 'Restoran Digital POS'),
        'footer' => 'Thank you for dining with us. Please come again!',
        'show_qr_code' => true,
        'show_tax_breakdown' => true,
        'duplicate_kitchen_ticket' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Kitchen Display System
    |--------------------------------------------------------------------------
    |
    | Age thresholds are minutes. Tickets move green -> amber -> red so the
    | kitchen can prioritise by elapsed time at a glance.
    |
    */

    'kds' => [
        'poll_interval_seconds' => 5,
        'age_warning_minutes' => 10,
        'age_critical_minutes' => 20,
        'sound_alerts_enabled' => true,
        'station_filters' => ['hot_kitchen', 'bar', 'dessert'],
    ],

];
