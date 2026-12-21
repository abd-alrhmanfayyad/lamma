# Lamma

Lamma is a property reservation system with Arabic and English interfaces. Guests can search for properties and book stays, hosts can manage listings and reservations, and administrators can review listings and proposed changes.

## Local setup

These instructions assume XAMPP on Windows, PHP 8.2, and MariaDB 10.11.

1. Place the project in `C:\xampp\htdocs\reservation-system`. Start Apache and MySQL in the XAMPP Control Panel. Enable the PHP extensions `pdo_mysql`, `mbstring`, and `fileinfo`.
2. Copy [config/database.example.php](config/database.example.php) to `config/database.local.php` if the local file does not exist. Set the host, port, database name, username, and password for your installation. Git ignores the local file. Adjust the MariaDB commands below to match your setup.
3. Open PowerShell in the project root. **For a fresh installation only**, create the database. If the database already exists or the command fails, stop before importing the schema.

   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root --host=127.0.0.1 -e "CREATE DATABASE reservation_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   ```

4. Once the database has been created, import the [schema](database/schema.sql) once.

   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root --host=127.0.0.1 --default-character-set=utf8mb4 reservation_system -e "source database/schema.sql"
   ```

5. Open [Lamma locally](http://localhost/reservation-system/) and register an account. A fresh installation includes four categories and eight amenities. It starts with no users or listings.
6. To test the admin pages, register a separate local account. In phpMyAdmin, set the `role` field to `admin` for that account only. New listings appear in search after approval.

## Project structure

Guest pages are in the project root. Host pages are in `host/`, and admin pages are in `admin/`.

| Path | Purpose |
| --- | --- |
| `config/database.local.php` | Local database settings, excluded from Git |
| `classes/Database.php` | Opens the PDO connection using the local settings |
| `classes/accounts/` | User accounts and authentication |
| `classes/properties/` | Properties, categories, availability, and reviews |
| `classes/property-edits/` | Edit requests, revision history, photos, and publication |
| `classes/reservations/` | Guest and host reservations, calendars, and cancellations |
| `classes/payments/` | Payments, host earnings, and sandbox checkout |
| `classes/favorites/` and `classes/notifications/` | Favorites, price alerts, and notifications |
| `includes/setup/` | Language selection, sessions, and page access checks |
| `includes/layout/` and `includes/forms/` | Shared page elements and forms |

The remaining files in `includes/` are grouped by feature. For example, `my-reservations.php` uses `classes/reservations/GuestReservation.php` to retrieve bookings and `includes/payments/guest-payment-history.php` to display payment history.

## Database updates and optional features

- **Existing installations.** The schema includes database changes through phase 8.2. Back up your database and follow the [migration guide](database/migrations/README.md) to apply only missing updates. Keep the schema in sync with future database changes.
- **Demo data.** Follow the [seeder guide](database/seeders/README.md) to add sample listings. The cleanup tracking table and trigger change are only needed if you use the demo seeder.
- **Sandbox payments.** Follow the [MyFatoorah setup guide](database/myfatoorah-sandbox.md). Fresh installations already include the payment tables.
- **Photo storage.** Apache needs write access to `uploads/` for published photos. Private photos for proposed edits default to `C:\xampp\lamma-private\property-edits`. To change the location, set `LAMMA_EDIT_PHOTOS_DIR` to a writable directory outside the web root.

## Running tests

Run the suite from the project root.

```powershell
C:\xampp\php\php.exe tests/run.php
```

The suite requires a local MariaDB account that can create and drop a test database and create tables, temporary tables, triggers, and views. It uses `root` by default. Set `LAMMA_TEST_USER` and `LAMMA_TEST_PASSWORD` to use a dedicated test account.

The runner creates a database with a random name starting with `lamma_test_`, imports the schema, and tests reservations, permissions, and payments using a simulated gateway. It runs without the application database or a payment API key.

The runner drops the test database even if a check fails. Forcibly stopping the process may leave the database behind. The earlier `tests/sandbox-checkout.php` command runs the same isolated suite.

## Measuring search and reservation performance

Run the benchmark separately from the functional tests.

```powershell
C:\xampp\php\php.exe tests/run.php --benchmark
```

The runner uses a fresh local MariaDB database and synthetic records. It measures one warm-up followed by nine timed runs per case. It reports median PHP elapsed time and SQL statement counts from the session's `Questions` counter. Setup, verification, transaction boundaries, and browser rendering are excluded. Each iteration rolls back its changes.

- Date searches use 100 and 500 properties with weekly closures, blocked dates, and confirmed stays. The benchmark checks the IDs and order of all matches.
- Guest completion uses 1,000 past stays, 10 belonging to the current guest. The page only needs to complete that guest's stays. The host pages separately process stays at properties the host owns.

Compare runs on the same machine with similar database load. The benchmark measures the current code and excludes full page loads.
