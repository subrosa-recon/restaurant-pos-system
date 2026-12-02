# Restoran Digital POS

A restaurant staff point-of-sale and operations system built with Laravel, Livewire, Tailwind CSS, and Microsoft SQL Server. It includes a POS terminal, cash drawer shifts, 80 mm receipts, a kitchen display, a live orders board, a table floor plan, menu and inventory management, sales reports, and staff roles.

## Local setup

Requirements: PHP 8.2 or later with `sqlsrv` and `pdo_sqlsrv`, Composer, Node.js and npm, and an empty SQL Server database.

1. Run `composer install` and `npm ci`.
2. Copy `.env.example` to `.env`, set the SQL Server connection details, and run `php artisan key:generate`.
3. Run `php artisan migrate --seed` on the local database to load sample data. Demo staff credentials are for local testing only; see [the staff seeder](database/seeders/StaffSeeder.php).
4. Run `php artisan storage:link`, `npm run build`, and `php artisan serve`.
5. Open <http://127.0.0.1:8000/staff/login>.

Run `php artisan test` only after pointing the test environment at a disposable SQL Server database. The tests recreate the schema. For deployment and Tailscale guidance, see [SECURITY.md](SECURITY.md).
