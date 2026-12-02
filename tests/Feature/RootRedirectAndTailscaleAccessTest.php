<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DiningTable;
use App\Models\User;
use App\Services\TableQrService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RootRedirectAndTailscaleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const TAILSCALE_ORIGIN = 'http://100.100.20.30:8000';

    private const MAGIC_DNS_ORIGIN = 'http://restaurant.example-tailnet.ts.net:8000';

    public function test_root_redirects_guests_to_same_host_staff_login(): void
    {
        $this->get(self::TAILSCALE_ORIGIN.'/')
            ->assertRedirect(self::TAILSCALE_ORIGIN.'/staff/login');
    }

    public function test_root_redirects_each_staff_role_to_its_workspace(): void
    {
        foreach ([
            'superadmin' => '/orders',
            'manager' => '/orders',
            'cashier1' => '/pos',
            'waiter1' => '/orders/tables',
            'kitchen1' => '/kitchen/kds',
        ] as $username => $path) {
            $this->actingAs(User::query()->where('username', $username)->firstOrFail())
                ->get(self::TAILSCALE_ORIGIN.'/')
                ->assertRedirect(self::TAILSCALE_ORIGIN.$path);
        }
    }

    public static function tailnetOrigins(): array
    {
        return [
            'Tailscale IPv4' => [self::TAILSCALE_ORIGIN],
            'MagicDNS' => [self::MAGIC_DNS_ORIGIN],
        ];
    }

    #[DataProvider('tailnetOrigins')]
    public function test_livewire_login_round_trip_uses_host_only_session_and_enforces_csrf(string $origin): void
    {
        // Laravel otherwise bypasses CSRF checks in feature tests.
        $this->app->bind(ValidateCsrfToken::class, EnforcedCsrfToken::class);

        $page = $this->get($origin.'/staff/login')->assertOk();
        $html = $page->getContent();
        $this->assertStringContainsString($origin.'/build/assets/', $html);
        $this->assertStringNotContainsString('http://127.0.0.1', $html);
        $updateUrl = $this->htmlAttribute($html, 'data-update-uri');
        $this->assertStringStartsWith($origin.'/', $updateUrl);

        $cookieName = config('session.cookie');
        $cookie = $page->getCookie($cookieName, false);
        $this->assertNotNull($cookie);
        $this->assertEmpty($cookie->getDomain());
        $this->assertFalse($cookie->isSecure());

        $this->withUnencryptedCookie($cookieName, $cookie->getValue())->withCredentials();
        $payload = [
            'components' => [[
                'snapshot' => $this->htmlAttribute($html, 'wire:snapshot'),
                'updates' => ['username' => 'cashier1', 'password' => 'Password123!'],
                'calls' => [['path' => '', 'method' => 'authenticate', 'params' => []]],
            ]],
        ];

        $this->postJson($updateUrl, $payload, ['X-Livewire' => 'true'])->assertStatus(419);

        $payload['_token'] = $this->htmlAttribute($html, 'data-csrf');
        $response = $this->postJson($updateUrl, $payload, ['X-Livewire' => 'true'])
            ->assertOk()
            ->assertJsonPath('components.0.effects.redirect', $origin.'/pos');

        $authenticatedCookie = $response->getCookie($cookieName, false);
        $this->assertNotNull($authenticatedCookie);
        $this->assertNotSame($cookie->getValue(), $authenticatedCookie->getValue());
        Auth::forgetGuards();

        $this->withUnencryptedCookie($cookieName, $authenticatedCookie->getValue())
            ->get($origin.'/')->assertRedirect($origin.'/pos');
    }

    public function test_printed_qr_target_uses_request_origin_or_configured_override(): void
    {
        config(['restaurant.tailscale_url' => '']);
        $table = DiningTable::query()->where('is_active', true)->firstOrFail();
        $path = '/order/table/'.$table->qr_token;
        $printSheet = '/setup/tables/print-sheet';

        $this->actingAs(User::query()->where('username', 'manager')->firstOrFail())
            ->get(self::TAILSCALE_ORIGIN.$printSheet)
            ->assertOk()
            ->assertSee(self::TAILSCALE_ORIGIN.$path);

        $this->get(self::MAGIC_DNS_ORIGIN.$printSheet)
            ->assertOk()
            ->assertSee(self::MAGIC_DNS_ORIGIN.$path);

        config(['restaurant.tailscale_url' => self::MAGIC_DNS_ORIGIN.'/']);
        $this->get('http://127.0.0.1:8000'.$printSheet)
            ->assertOk()
            ->assertSee(self::MAGIC_DNS_ORIGIN.$path)
            ->assertDontSee('http://127.0.0.1:8000'.$path);
    }

    public function test_qr_target_falls_back_to_app_url_in_cli(): void
    {
        config(['restaurant.tailscale_url' => null, 'app.url' => 'https://restaurant.example/']);

        $table = new DiningTable(['qr_token' => 'table-token']);

        $this->assertSame(
            'https://restaurant.example/order/table/table-token',
            app(TableQrService::class)->targetUrl($table),
        );
    }

    private function htmlAttribute(string $html, string $name): string
    {
        $this->assertSame(1, preg_match('/\s'.preg_quote($name, '/').'="([^"]+)"/', $html, $matches));

        return html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
    }
}

class EnforcedCsrfToken extends ValidateCsrfToken
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}
