<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\StaffRole;
use Composer\InstalledVersions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Throwable;

class VerifyStageOneCommand extends Command
{
    protected $signature = 'restaurant:verify-stage1';

    protected $description = 'Verify Stage 1: PHP/MSSQL drivers, live MSSQL, Livewire v4, domain config, enums and Blade layouts.';

    /**
     * @var list<array{0: int, 1: string, 2: string, 3: string}>
     */
    private array $results = [];

    public function handle(): int
    {
        $this->newLine();
        $this->line('  <fg=cyan;options=bold>Restaurant POS — Stage 1 verification</>');
        $this->line('  <fg=gray>PHP '.PHP_VERSION.' · '.PHP_OS_FAMILY.' · '.now()->toDateTimeString().'</>');
        $this->newLine();

        $this->checkPhpAndDrivers();
        $this->checkMssqlConnection();
        $this->checkLivewire();
        $this->checkDomainConfigAndEnums();
        $this->checkBladeLayouts();

        $this->table(
            ['#', 'Check', 'Result', 'Details'],
            array_map(
                static fn (array $row): array => [$row[0], $row[1], $row[2], $row[3]],
                $this->results,
            ),
        );

        $failures = count(array_filter($this->results, static fn (array $row): bool => str_contains($row[2], 'FAIL')));

        if ($failures === 0) {
            $this->newLine();
            $this->line('  <fg=green;options=bold>Stage 1 PASSED — all checks are green.</>');
            $this->newLine();

            return Command::SUCCESS;
        }

        $this->newLine();
        $this->line("  <fg=red;options=bold>Stage 1 FAILED — {$failures} check(s) require attention.</>");
        $this->newLine();

        return Command::FAILURE;
    }

    private function checkPhpAndDrivers(): void
    {
        $phpOk = PHP_VERSION_ID >= 80200;
        $pdoSqlsrv = extension_loaded('pdo_sqlsrv');
        $sqlsrv = extension_loaded('sqlsrv');
        $required = ['mbstring', 'openssl', 'pdo', 'tokenizer', 'xml', 'ctype', 'json', 'bcmath', 'gd'];
        $missing = array_values(array_filter($required, static fn (string $extension): bool => ! extension_loaded($extension)));

        $passed = $phpOk && $pdoSqlsrv && $sqlsrv && $missing === [];

        $details = sprintf(
            'PHP %s; pdo_sqlsrv=%s; sqlsrv=%s; missing=%s',
            PHP_VERSION,
            $pdoSqlsrv ? 'yes' : 'no',
            $sqlsrv ? 'yes' : 'no',
            $missing === [] ? 'none' : implode(', ', $missing),
        );

        $this->record(1, 'PHP >= 8.2 & MSSQL drivers', $passed, $details);
    }

    private function checkMssqlConnection(): void
    {
        $startedAt = microtime(true);

        try {
            $connection = DB::connection('sqlsrv');
            $connection->getPdo();

            $rows = $connection->select('SELECT 1 AS ok, @@VERSION AS version, DB_NAME() AS database_name');
            $row = isset($rows[0]) ? array_change_key_case((array) $rows[0], CASE_LOWER) : [];
            $latency = round((microtime(true) - $startedAt) * 1000, 2);

            $connected = isset($row['ok']) && (int) $row['ok'] === 1;
            $config = config('database.connections.sqlsrv');
            $configOk = ($config['driver'] ?? null) === 'sqlsrv'
                && (string) ($config['charset'] ?? '') === 'utf8'
                && (string) ($config['encrypt'] ?? '') === 'yes'
                && filter_var($config['trust_server_certificate'] ?? false, FILTER_VALIDATE_BOOL) === true;

            $serverVersion = mb_strimwidth(
                trim(explode("\n", (string) ($row['version'] ?? ''))[0] ?? ''),
                0,
                58,
                '…',
            );

            $details = sprintf(
                'db=%s; latency=%sms; encrypt=%s; trust_cert=%s; charset=%s; %s',
                $row['database_name'] ?? config('database.connections.sqlsrv.database'),
                $latency,
                $config['encrypt'] ?? 'n/a',
                ($config['trust_server_certificate'] ?? false) ? 'true' : 'false',
                $config['charset'] ?? 'n/a',
                $serverVersion,
            );

            $this->record(2, 'Live MSSQL SELECT 1', $connected && $configOk, $details);
        } catch (Throwable $exception) {
            $this->record(2, 'Live MSSQL SELECT 1', false, $exception->getMessage());
        }
    }

    private function checkLivewire(): void
    {
        $installed = InstalledVersions::isInstalled('livewire/livewire');
        $version = $installed
            ? ltrim((string) InstalledVersions::getPrettyVersion('livewire/livewire'), 'vV')
            : null;
        $classExists = class_exists(Livewire::class);
        $passed = $installed && $classExists && is_string($version) && str_starts_with($version, '4.');

        $this->record(
            3,
            'Livewire v4 installed',
            $passed,
            sprintf('version=%s; class=%s', $version ?? 'not installed', $classExists ? 'yes' : 'no'),
        );
    }

    private function checkDomainConfigAndEnums(): void
    {
        try {
            $currency = config('restaurant.currency.code');
            $symbol = config('restaurant.currency.symbol');
            $sst = (float) config('restaurant.tax.sst_rate');
            $service = (float) config('restaurant.tax.service_charge_rate');
            $ttl = (int) config('restaurant.ordering.table_session_ttl_minutes');
            $paper = (int) config('restaurant.pos.receipt_paper_width_mm');

            $configOk = $currency === 'MYR'
                && $symbol === 'RM'
                && abs($sst - 0.06) < 0.0001
                && abs($service - 0.10) < 0.0001
                && $ttl > 0
                && $paper === 80;

            $enums = [
                StaffRole::class => ['super_admin', 'manager', 'cashier', 'waiter', 'kitchen'],
                OrderType::class => ['dine_in', 'takeaway', 'online_pickup'],
                OrderStatus::class => ['pending_confirmation', 'confirmed', 'preparing', 'ready', 'served', 'completed', 'cancelled'],
                PaymentStatus::class => ['unpaid', 'paid', 'partially_paid', 'refunded', 'voided'],
                PaymentMethod::class => ['cash', 'qr_duitnow', 'card', 'e_wallet'],
            ];

            $enumErrors = [];

            foreach ($enums as $enum => $expected) {
                if (! enum_exists($enum)) {
                    $enumErrors[] = class_basename($enum).' missing';

                    continue;
                }

                $actual = $enum::values();

                if ($actual !== $expected) {
                    $enumErrors[] = class_basename($enum).' values mismatch';
                }
            }

            $enumOk = $enumErrors === [];
            $passed = $configOk && $enumOk;

            $details = sprintf(
                'currency=%s/%s; sst=%.2f; service=%.2f; ttl=%dmin; paper=%dmm; enums=%s',
                $currency,
                $symbol,
                $sst,
                $service,
                $ttl,
                $paper,
                $enumOk ? '5/5 valid' : implode(', ', $enumErrors),
            );

            $this->record(4, 'Domain config & 5 backed enums', $passed, $details);
        } catch (Throwable $exception) {
            $this->record(4, 'Domain config & 5 backed enums', false, $exception->getMessage());
        }
    }

    private function checkBladeLayouts(): void
    {
        $layouts = ['public', 'app', 'pos', 'kds'];
        $compiled = 0;
        $errors = [];

        foreach ($layouts as $layout) {
            $path = resource_path("views/layouts/{$layout}.blade.php");

            if (! is_file($path)) {
                $errors[] = "{$layout}: missing";

                continue;
            }

            try {
                $source = (string) file_get_contents($path);
                $output = Blade::compileString($source);

                // Parse the compiled PHP without executing it. This catches
                // syntax errors in directives such as @php/@class/@switch.
                token_get_all($output, TOKEN_PARSE);

                $hasVite = str_contains($source, "@vite(['resources/css/app.css', 'resources/js/app.js'])");
                $hasCsrf = str_contains($source, 'name="csrf-token"');
                $hasSlot = str_contains($source, '{{ $slot }}');

                if (! $hasVite || ! $hasCsrf || ! $hasSlot) {
                    $errors[] = "{$layout}: missing required directive";
                }

                $compiled++;
            } catch (Throwable $exception) {
                $errors[] = "{$layout}: ".$exception->getMessage();
            }
        }

        $passed = $compiled === count($layouts) && $errors === [];

        $this->record(
            5,
            '4 Blade layout shells',
            $passed,
            $passed
                ? 'public, app, pos, kds compiled cleanly (4/4)'
                : implode(' | ', $errors),
        );
    }

    private function record(int $number, string $label, bool $passed, string $details): void
    {
        $this->results[] = [
            $number,
            $label,
            $passed ? '<fg=green;options=bold>PASS</>' : '<fg=red;options=bold>FAIL</>',
            $details,
        ];
    }
}
