# Restoran Digital POS

A restaurant staff point-of-sale and operations system built with Laravel, Livewire, Tailwind CSS, and Microsoft SQL Server. It includes a POS terminal, cash drawer shifts, 80 mm receipts, a kitchen display, a live orders board, a table floor plan, menu and inventory management, sales reports, and staff roles.

## Fresh installation

Requirements: PHP 8.2 or later with `sqlsrv` and `pdo_sqlsrv`, Composer, Node.js and npm, and an empty SQL Server database.

1. Run `composer install` and `npm ci`.
2. Copy `.env.example` to `.env`, point it at a **new, empty SQL Server database**, and run `php artisan key:generate`. Do not reuse your test database.
3. Run `php artisan migrate` **without `--seed`**. This creates the schema without importing orders, sales, payments, shifts, inventory, or demo staff.
4. Run `php artisan storage:link`, `npm run build`, and `php artisan serve`.
5. Provision a named owner account before signing in at <http://127.0.0.1:8000/staff/login>. See [SECURITY.md](SECURITY.md) before opening access to staff.

Sales reports start empty and populate from transactions recorded in the new database. The repository does not include database backups, local settings, or files from a running installation.

## Optional demo setup

For local development only, use `php artisan db:seed` on a separate disposable database to load sample setup data and demo staff accounts. See [the staff seeder](database/seeders/StaffSeeder.php).

Run `php artisan test` only after pointing the test environment at a disposable SQL Server database. The tests recreate the schema.
