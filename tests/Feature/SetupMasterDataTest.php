<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Setup\CategoryManager;
use App\Livewire\Setup\MenuItemManager;
use App\Livewire\Setup\ModifierManager;
use App\Livewire\Setup\PromoCodeManager;
use App\Livewire\Setup\RestaurantSettingsForm;
use App\Livewire\Setup\SetupDashboard;
use App\Livewire\Setup\TableQrManager;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\Modifier;
use App\Models\PromoCode;
use App\Models\RestaurantSetting;
use App\Models\User;
use App\Services\TableQrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SetupMasterDataTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function manager(): User
    {
        return User::query()->where('username', 'manager')->firstOrFail();
    }

    public function test_setup_routes_are_restricted_to_management_roles(): void
    {
        $table = DiningTable::query()->firstOrFail();

        $this->get('/setup')->assertRedirect(route('staff.login'));

        foreach (['cashier1', 'waiter1', 'kitchen1'] as $username) {
            $staff = User::query()->where('username', $username)->firstOrFail();

            foreach (['/setup', '/setup/categories', '/setup/menu-items', '/setup/modifiers', '/setup/tables', '/setup/promos', '/setup/settings', '/setup/tables/print-sheet'] as $path) {
                $this->actingAs($staff)->get($path)->assertForbidden();
            }

            $this->actingAs($staff)
                ->get(route('setup.tables.qr-download', $table))
                ->assertForbidden();
        }

        foreach (['manager', 'superadmin'] as $username) {
            $staff = User::query()->where('username', $username)->firstOrFail();

            $this->actingAs($staff)->get('/setup')->assertOk();
        }
    }

    public function test_livewire_setup_actions_reject_non_management_staff(): void
    {
        $cashier = User::query()->where('username', 'cashier1')->firstOrFail();
        $this->actingAs($cashier);

        Livewire::test(CategoryManager::class)->assertForbidden();
        Livewire::test(TableQrManager::class)->assertForbidden();

        $manager = $this->manager();
        $manager->forceFill(['is_active' => false])->save();
        $this->actingAs($manager->fresh());

        Livewire::test(PromoCodeManager::class)->assertForbidden();
    }

    public function test_all_setup_pages_render_for_managers(): void
    {
        $this->actingAs($this->manager());

        $pages = [
            '/setup' => 'Restaurant configuration hub',
            '/setup/categories' => 'Menu categories',
            '/setup/menu-items' => 'Menu items',
            '/setup/modifiers' => 'Modifiers',
            '/setup/tables' => 'Dining tables & QR codes',
            '/setup/promos' => 'Promo codes',
            '/setup/settings' => 'Restaurant & tax settings',
        ];

        foreach ($pages as $path => $heading) {
            $this->get($path)->assertOk()->assertSee($heading, false);
        }
    }

    public function test_setup_dashboard_reports_live_master_data_metrics(): void
    {
        $this->actingAs($this->manager());

        $component = Livewire::test(SetupDashboard::class);
        $metrics = $component->viewData('metrics');

        $this->assertSame(Category::query()->where('is_active', true)->count(), $metrics['activeCategories']);
        $this->assertSame(MenuItem::query()->where('is_available', true)->count(), $metrics['availableItems']);
        $this->assertSame(DiningTable::query()->where('is_active', true)->count(), $metrics['activeTables']);
        $this->assertSame(PromoCode::query()->where('is_active', true)->count(), $metrics['activePromos']);

        $component->assertSee('Active categories')
            ->assertSee('Available items')
            ->assertSee('Configured tables')
            ->assertSee('Active promo codes');
    }

    public function test_categories_can_be_created_edited_sorted_and_toggled(): void
    {
        $this->actingAs($this->manager());

        Livewire::test(CategoryManager::class)
            ->call('openCreate')
            ->set('name', 'Seasonal Specials')
            ->assertSet('slug', 'seasonal-specials')
            ->set('description', 'Limited-time chef plates.')
            ->set('sort_order', 9)
            ->set('is_active', true)
            ->call('saveCategory')
            ->assertHasNoErrors()
            ->assertSet('showModal', false);

        $category = Category::query()->where('slug', 'seasonal-specials')->firstOrFail();
        $this->assertSame(9, $category->sort_order);
        $this->assertTrue($category->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'category.created',
            'auditable_id' => $category->id,
        ]);

        Livewire::test(CategoryManager::class)
            ->call('editCategory', $category->id)
            ->assertSet('slug', 'seasonal-specials')
            ->set('name', 'Chef Specials')
            ->set('slug', 'chef-specials')
            ->set('sort_order', 2)
            ->call('saveCategory')
            ->assertHasNoErrors();

        $category->refresh();
        $this->assertSame('Chef Specials', $category->name);
        $this->assertSame('chef-specials', $category->slug);

        Livewire::test(CategoryManager::class)
            ->call('toggleActive', $category->id)
            ->assertHasNoErrors();

        $this->assertFalse($category->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'category.status_toggled', 'auditable_id' => $category->id]);
    }

    public function test_category_deletion_is_blocked_while_items_are_attached_and_soft_deletes_when_clear(): void
    {
        $this->actingAs($this->manager());

        $beverages = Category::query()->where('slug', 'beverages')->firstOrFail();
        $this->assertGreaterThan(0, $beverages->menuItems()->count());

        Livewire::test(CategoryManager::class)
            ->call('deleteCategory', $beverages->id)
            ->assertHasErrors('category');

        $this->assertNotSoftDeleted('categories', ['id' => $beverages->id]);

        $empty = Category::query()->create([
            'name' => 'Unused Section',
            'slug' => 'unused-section',
            'sort_order' => 20,
            'is_active' => true,
        ]);

        Livewire::test(CategoryManager::class)
            ->call('deleteCategory', $empty->id)
            ->assertHasNoErrors();

        $this->assertSoftDeleted('categories', ['id' => $empty->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'category.deleted', 'auditable_id' => $empty->id]);
    }

    public function test_menu_items_can_be_created_with_photo_modifiers_and_recipes_then_edited(): void
    {
        Storage::fake('public');
        $this->actingAs($this->manager());

        $category = Category::query()->where('slug', 'rice-noodles')->firstOrFail();
        $egg = Modifier::query()->where('name', 'Extra Fried Egg')->firstOrFail();
        $spicy = Modifier::query()->where('name', 'Extra Spicy')->firstOrFail();
        $chicken = Ingredient::query()->where('sku', 'ING-CHICKEN')->firstOrFail();
        $rice = Ingredient::query()->where('sku', 'ING-RICE')->firstOrFail();

        Livewire::test(MenuItemManager::class)
            ->call('openCreate')
            ->set('category_id', $category->id)
            ->set('sku', 'TEST-SPECIAL')
            ->set('name', 'Test Special Plate')
            ->set('slug', 'test-special-plate')
            ->set('description', 'A test plate with modifiers and a recipe.')
            ->set('price', '19.90')
            ->set('cost_price', '7.50')
            ->set('prep_station', 'kitchen')
            ->set('prep_time_minutes', 14)
            ->set('is_available', true)
            ->set('is_featured', true)
            ->set('sort_order', 30)
            ->set('photo', UploadedFile::fake()->image('special.jpg', 800, 600))
            ->set('selectedModifiers.'.$egg->id.'.attached', true)
            ->set('selectedModifiers.'.$egg->id.'.is_required', false)
            ->set('selectedModifiers.'.$egg->id.'.max_selections', 2)
            ->set('selectedModifiers.'.$spicy->id.'.attached', true)
            ->set('selectedModifiers.'.$spicy->id.'.is_required', true)
            ->set('selectedModifiers.'.$spicy->id.'.max_selections', 1)
            ->set('recipeRows', [
                ['ingredient_id' => $chicken->id, 'quantity_required' => 0.2500],
                ['ingredient_id' => $rice->id, 'quantity_required' => 0.1800],
            ])
            ->call('saveItem')
            ->assertHasNoErrors()
            ->assertSet('showModal', false);

        $item = MenuItem::query()->where('sku', 'TEST-SPECIAL')->firstOrFail();
        $this->assertSame('test-special-plate', $item->slug);
        $this->assertNotNull($item->image_path);
        Storage::disk('public')->assertExists($item->image_path);
        $this->assertTrue($item->is_available);
        $this->assertTrue($item->is_featured);
        $this->assertCount(2, $item->fresh()->modifiers);

        $this->assertDatabaseHas('menu_item_modifier', [
            'menu_item_id' => $item->id,
            'modifier_id' => $egg->id,
            'is_required' => false,
            'max_selections' => 2,
        ]);
        $this->assertDatabaseHas('menu_item_modifier', [
            'menu_item_id' => $item->id,
            'modifier_id' => $spicy->id,
            'is_required' => true,
            'max_selections' => 1,
        ]);

        $this->assertSame(2, DB::table('menu_item_recipes')->where('menu_item_id', $item->id)->count());
        $this->assertDatabaseHas('menu_item_recipes', [
            'menu_item_id' => $item->id,
            'ingredient_id' => $chicken->id,
            'quantity_required' => 0.2500,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'menu_item.created', 'auditable_id' => $item->id]);

        Livewire::test(MenuItemManager::class)
            ->call('editItem', $item->id)
            ->assertSet('sku', 'TEST-SPECIAL')
            ->set('price', '21.50')
            ->call('saveItem')
            ->assertHasNoErrors();

        $this->assertSame('21.50', $item->fresh()->price);
        $this->assertDatabaseHas('audit_logs', ['action' => 'menu_item.updated', 'auditable_id' => $item->id]);

        $oldImage = $item->fresh()->image_path;

        Livewire::test(MenuItemManager::class)
            ->call('toggleAvailability', $item->id)
            ->assertHasNoErrors();

        $this->assertFalse($item->fresh()->is_available);

        Livewire::test(MenuItemManager::class)
            ->call('deleteItem', $item->id)
            ->assertHasNoErrors();

        $this->assertSoftDeleted('menu_items', ['id' => $item->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'menu_item.deleted', 'auditable_id' => $item->id]);
        $this->assertNotNull($oldImage);
    }

    public function test_modifiers_can_be_created_grouped_toggled_and_deleted_with_detach(): void
    {
        $this->actingAs($this->manager());
        $item = MenuItem::query()->where('sku', 'NASI-AYAM')->firstOrFail();

        Livewire::test(ModifierManager::class)
            ->call('openCreate')
            ->set('name', 'Extra Sambal')
            ->set('group_name', 'Add-ons')
            ->set('price_delta', '1.50')
            ->set('is_active', true)
            ->call('saveModifier')
            ->assertHasNoErrors()
            ->assertSet('showModal', false);

        $modifier = Modifier::query()->where('name', 'Extra Sambal')->firstOrFail();
        $this->assertSame('Add-ons', $modifier->group_name);
        $this->assertSame('1.50', $modifier->price_delta);
        $this->assertDatabaseHas('audit_logs', ['action' => 'modifier.created', 'auditable_id' => $modifier->id]);

        $item->modifiers()->attach($modifier->id, ['is_required' => false, 'max_selections' => 3]);
        $this->assertDatabaseHas('menu_item_modifier', ['menu_item_id' => $item->id, 'modifier_id' => $modifier->id]);

        Livewire::test(ModifierManager::class)
            ->call('toggleActive', $modifier->id)
            ->assertHasNoErrors();

        $this->assertFalse($modifier->fresh()->is_active);

        Livewire::test(ModifierManager::class)
            ->call('deleteModifier', $modifier->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('modifiers', ['id' => $modifier->id]);
        $this->assertDatabaseMissing('menu_item_modifier', ['modifier_id' => $modifier->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'modifier.deleted', 'auditable_id' => $modifier->id]);
    }

    public function test_table_qr_codes_generate_download_rotate_and_print(): void
    {
        $this->actingAs($this->manager());
        $service = app(TableQrService::class);

        Livewire::test(TableQrManager::class)
            ->call('openCreate')
            ->set('table_number', 'T-99')
            ->set('zone', 'Patio')
            ->set('capacity', 4)
            ->set('status', 'available')
            ->set('is_active', true)
            ->call('saveTable')
            ->assertHasNoErrors()
            ->assertSet('showModal', false);

        $table = DiningTable::query()->where('table_number', 'T-99')->firstOrFail();
        $this->assertSame(32, strlen($table->qr_token));
        $this->assertSame(url('/order/table/'.$table->qr_token), $service->targetUrl($table));
        $this->assertDatabaseHas('audit_logs', ['action' => 'dining_table.created', 'auditable_id' => $table->id]);

        $svg = $service->generateSvg($table);
        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringContainsString('<path', $svg);

        Livewire::test(TableQrManager::class)
            ->call('previewQr', $table->id)
            ->assertSet('previewTableId', $table->id)
            ->assertViewHas('previewSvg', fn (string $svg): bool => str_starts_with($svg, '<svg'))
            ->assertViewHas('previewUrl', fn (string $url): bool => str_contains($url, $table->qr_token));

        $download = $this->get(route('setup.tables.qr-download', $table))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8');

        $this->assertStringContainsString('attachment; filename="t-99-qr.svg"', (string) $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString('<svg', $download->getContent());

        $this->get(route('setup.tables.print-sheet'))
            ->assertOk()
            ->assertSee('T-99')
            ->assertSee('Scan to order at T-99');

        $oldToken = $table->qr_token;

        Livewire::test(TableQrManager::class)
            ->call('regenerateQr', $table->id)
            ->assertHasNoErrors()
            ->assertSet('previewTableId', $table->id);

        $table->refresh();
        $this->assertNotSame($oldToken, $table->qr_token);
        $this->assertSame(32, strlen($table->qr_token));
        $this->assertDatabaseHas('audit_logs', ['action' => 'dining_table.qr_regenerated', 'auditable_id' => $table->id]);
        $this->assertStringContainsString($table->qr_token, $service->targetUrl($table));
    }

    public function test_promo_codes_support_percentage_and_fixed_discounts_with_validation(): void
    {
        $this->actingAs($this->manager());

        Livewire::test(PromoCodeManager::class)
            ->call('openCreate')
            ->set('code', 'save20')
            ->set('name', 'Save 20 Percent')
            ->set('discount_type', 'percentage')
            ->set('discount_value', '20')
            ->set('min_order_amount', '50.00')
            ->set('max_discount_amount', '15.00')
            ->set('usage_limit', '100')
            ->set('starts_at', now()->subDay()->format('Y-m-d\TH:i'))
            ->set('expires_at', now()->addDays(30)->format('Y-m-d\TH:i'))
            ->set('is_active', true)
            ->call('savePromo')
            ->assertHasNoErrors()
            ->assertSet('showModal', false);

        $promo = PromoCode::query()->where('code', 'SAVE20')->firstOrFail();
        $this->assertSame('percentage', $promo->discount_type);
        $this->assertSame('20.00', $promo->discount_value);
        $this->assertSame(100, $promo->usage_limit);
        $this->assertNotNull($promo->starts_at);
        $this->assertNotNull($promo->expires_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'promo_code.created', 'auditable_id' => $promo->id]);

        Livewire::test(PromoCodeManager::class)
            ->call('openCreate')
            ->set('code', 'FLAT5')
            ->set('name', 'Flat Five Ringgit')
            ->set('discount_type', 'fixed')
            ->set('discount_value', '5.00')
            ->set('min_order_amount', '30.00')
            ->set('max_discount_amount', '')
            ->set('usage_limit', '')
            ->set('starts_at', '')
            ->set('expires_at', '')
            ->set('is_active', true)
            ->call('savePromo')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('promo_codes', ['code' => 'FLAT5', 'discount_type' => 'fixed']);

        Livewire::test(PromoCodeManager::class)
            ->call('openCreate')
            ->set('code', 'BADPROMO')
            ->set('name', 'Too Much Off')
            ->set('discount_type', 'percentage')
            ->set('discount_value', '150')
            ->set('min_order_amount', '0')
            ->set('is_active', true)
            ->call('savePromo')
            ->assertHasErrors('discount_value');

        Livewire::test(PromoCodeManager::class)
            ->call('openCreate')
            ->set('code', 'BACKWARDS')
            ->set('name', 'Invalid Window')
            ->set('discount_type', 'fixed')
            ->set('discount_value', '5')
            ->set('min_order_amount', '0')
            ->set('starts_at', now()->addDay()->format('Y-m-d\TH:i'))
            ->set('expires_at', now()->format('Y-m-d\TH:i'))
            ->set('is_active', true)
            ->call('savePromo')
            ->assertHasErrors('expires_at');

        Livewire::test(PromoCodeManager::class)
            ->call('toggleActive', $promo->id)
            ->assertHasNoErrors();

        $this->assertFalse($promo->fresh()->is_active);

        Livewire::test(PromoCodeManager::class)
            ->call('deletePromo', $promo->id)
            ->assertHasNoErrors();

        $this->assertSoftDeleted('promo_codes', ['id' => $promo->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'promo_code.deleted', 'auditable_id' => $promo->id]);
    }

    public function test_restaurant_settings_persist_rates_rounding_and_audit_the_change(): void
    {
        $this->actingAs($this->manager());

        Livewire::test(RestaurantSettingsForm::class)
            ->set('restaurant_name', 'Coastal Kitchen')
            ->set('restaurant_address', '88 Beach Road, Kota Kinabalu')
            ->set('restaurant_phone', '+60 88-999 000')
            ->set('sst_enabled', true)
            ->set('sst_rate_percent', '8')
            ->set('service_charge_enabled', true)
            ->set('service_charge_rate_percent', '10')
            ->set('cash_rounding_enabled', true)
            ->set('receipt_footer', 'See you again soon!')
            ->set('previewSubtotal', '100.00')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('RM 118.80');

        $this->assertSame('Coastal Kitchen', RestaurantSetting::getValue('restaurant_name'));
        $this->assertSame('88 Beach Road, Kota Kinabalu', RestaurantSetting::getValue('restaurant_address'));
        $this->assertSame('+60 88-999 000', RestaurantSetting::getValue('restaurant_phone'));
        $this->assertTrue(RestaurantSetting::getValue('sst_enabled'));
        $this->assertSame(0.08, RestaurantSetting::getValue('sst_rate'));
        $this->assertTrue(RestaurantSetting::getValue('service_charge_enabled'));
        $this->assertSame(0.1, RestaurantSetting::getValue('service_charge_rate'));
        $this->assertTrue(RestaurantSetting::getValue('cash_rounding_enabled'));
        $this->assertSame('See you again soon!', RestaurantSetting::getValue('receipt_footer'));

        $this->assertSame(1, AuditLog::query()->where('action', 'restaurant_settings.updated')->count());

        Livewire::test(RestaurantSettingsForm::class)
            ->set('sst_rate_percent', '51')
            ->call('save')
            ->assertHasErrors('sst_rate_percent');
    }
}
