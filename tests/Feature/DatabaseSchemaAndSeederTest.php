<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Enums\StaffRole;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\RestaurantSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseSchemaAndSeederTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_stage_two_schema_and_deterministic_seed_data_exist(): void
    {
        foreach ([
            'users', 'sessions', 'restaurant_settings', 'dining_tables', 'categories',
            'menu_items', 'modifiers', 'menu_item_modifier', 'ingredients',
            'menu_item_recipes', 'inventory_transactions', 'promo_codes', 'pos_shifts',
            'orders', 'order_items', 'order_item_modifiers', 'payments', 'audit_logs',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected {$table} table to exist.");
        }

        $staff = User::query()->orderBy('username')->get();
        $this->assertCount(5, $staff);
        $this->assertSame(
            ['cashier', 'kitchen', 'manager', 'super_admin', 'waiter'],
            $staff->map(fn (User $user): string => $user->role->value)->all(),
        );

        foreach ($staff as $user) {
            $this->assertInstanceOf(StaffRole::class, $user->role);
            $this->assertTrue(Hash::check('Password123!', $user->password));
            $this->assertTrue($user->is_active);
        }

        $tables = DiningTable::query()->orderBy('table_number')->get();
        $this->assertCount(10, $tables);
        $tokens = $tables->pluck('qr_token');
        $this->assertCount(10, $tokens->unique());

        foreach ($tokens as $token) {
            $this->assertSame(32, strlen($token));
        }

        $this->assertSame(4, Category::query()->count());
        $this->assertSame(8, MenuItem::query()->count());
        $this->assertSame(3, DB::table('modifiers')->count());
        $this->assertSame(5, DB::table('ingredients')->count());
        $this->assertSame(6, DB::table('menu_item_recipes')->count());
        $this->assertSame(2, PromoCode::query()->count());
        $this->assertSame('Restoran Digital POS', RestaurantSetting::getValue('restaurant_name'));
        $this->assertSame(0.06, RestaurantSetting::getValue('sst_rate'));
    }

    public function test_mssql_cascade_actions_are_limited_to_owned_child_rows(): void
    {
        $cascadeForeignKeys = DB::select(<<<'SQL'
            SELECT parent_table.name AS table_name, parent_column.name AS column_name
            FROM sys.foreign_keys AS foreign_key
            INNER JOIN sys.tables AS parent_table ON parent_table.object_id = foreign_key.parent_object_id
            INNER JOIN sys.foreign_key_columns AS foreign_key_column ON foreign_key_column.constraint_object_id = foreign_key.object_id
            INNER JOIN sys.columns AS parent_column
                ON parent_column.object_id = foreign_key_column.parent_object_id
                AND parent_column.column_id = foreign_key_column.parent_column_id
            WHERE foreign_key.delete_referential_action_desc = 'CASCADE'
            ORDER BY parent_table.name, parent_column.name
        SQL);

        $actual = array_map(
            static fn (object $row): string => $row->table_name.'.'.$row->column_name,
            $cascadeForeignKeys,
        );
        sort($actual);

        $expected = [
            'menu_item_modifier.menu_item_id',
            'menu_item_modifier.modifier_id',
            'menu_item_recipes.menu_item_id',
            'order_item_modifiers.order_item_id',
            'order_items.order_id',
        ];
        sort($expected);

        $this->assertSame($expected, $actual);

        $firstNullEmailUser = User::factory()->create(['username' => 'nullable-email-1', 'email' => null]);
        $secondNullEmailUser = User::factory()->create(['username' => 'nullable-email-2', 'email' => null]);

        $this->assertNull($firstNullEmailUser->email);
        $this->assertNull($secondNullEmailUser->email);
    }

    public function test_menu_item_relationships_and_pivot_metadata_load(): void
    {
        $item = MenuItem::query()
            ->where('sku', 'NASI-AYAM')
            ->with(['category', 'modifiers', 'ingredients'])
            ->firstOrFail();

        $this->assertInstanceOf(Category::class, $item->category);
        $this->assertSame('Rice & Noodles', $item->category->name);
        $this->assertCount(2, $item->modifiers);
        $this->assertArrayHasKey('is_required', $item->modifiers->first()->pivot->getAttributes());
        $this->assertArrayHasKey('max_selections', $item->modifiers->first()->pivot->getAttributes());
        $this->assertCount(3, $item->ingredients);
        $this->assertArrayHasKey('quantity_required', $item->ingredients->first()->pivot->getAttributes());
        $this->assertSame('14.90', $item->price);
    }

    public function test_promo_discount_enforces_minimum_and_percentage_cap(): void
    {
        $promo = PromoCode::query()->where('code', 'WELCOME10')->firstOrFail();

        $this->assertFalse($promo->isValidForSubtotal(19.99));
        $this->assertSame(0.0, $promo->calculateDiscount(19.99));
        $this->assertTrue($promo->isValidForSubtotal(200.00));
        $this->assertSame(10.0, $promo->calculateDiscount(200.00));

        $fixed = PromoCode::query()->where('code', 'RM5OFF')->firstOrFail();
        $this->assertSame(5.0, $fixed->calculateDiscount(30.00));
        $this->assertSame(0.0, $fixed->calculateDiscount(29.99));
    }

    public function test_guest_and_staff_orders_cast_enums_and_generate_daily_number(): void
    {
        $firstNumber = Order::generateOrderNumber();
        $this->assertSame('ORD-'.now()->format('Ymd').'-0001', $firstNumber);

        $guestOrder = Order::query()->create([
            'order_number' => $firstNumber,
            'order_type' => OrderType::DINE_IN,
            'status' => OrderStatus::PENDING_CONFIRMATION,
            'payment_status' => PaymentStatus::UNPAID,
            'guest_session_token' => str_repeat('g', 32),
            'subtotal' => 14.90,
            'grand_total' => 14.90,
        ]);

        $staff = User::query()->where('username', 'cashier1')->firstOrFail();
        $staffOrder = Order::query()->create([
            'order_number' => Order::generateOrderNumber(),
            'order_type' => OrderType::TAKEAWAY,
            'status' => OrderStatus::CONFIRMED,
            'payment_status' => PaymentStatus::UNPAID,
            'created_by' => $staff->id,
            'subtotal' => 18.90,
            'grand_total' => 18.90,
        ]);

        $this->assertNull($guestOrder->created_by);
        $this->assertSame(OrderType::DINE_IN, $guestOrder->order_type);
        $this->assertSame(OrderStatus::PENDING_CONFIRMATION, $guestOrder->status);
        $this->assertSame(PaymentStatus::UNPAID, $guestOrder->payment_status);
        $this->assertSame($staff->id, $staffOrder->creator->id);
        $this->assertSame('ORD-'.now()->format('Ymd').'-0002', $staffOrder->order_number);
    }

    public function test_audit_log_records_json_snapshots_on_mssql(): void
    {
        $staff = User::query()->where('username', 'manager')->firstOrFail();

        $audit = AuditLog::record(
            'menu_item.price_updated',
            MenuItem::query()->where('sku', 'NASI-AYAM')->firstOrFail(),
            ['price' => '13.90'],
            ['price' => '14.90'],
            $staff->id,
        );

        $this->assertDatabaseHas('audit_logs', [
            'id' => $audit->id,
            'user_id' => $staff->id,
            'action' => 'menu_item.price_updated',
            'old_values' => '{"price":"13.90"}',
            'new_values' => '{"price":"14.90"}',
        ]);

        $this->assertSame(['price' => '13.90'], $audit->fresh()->old_values);
        $this->assertSame(['price' => '14.90'], $audit->fresh()->new_values);
    }
}
