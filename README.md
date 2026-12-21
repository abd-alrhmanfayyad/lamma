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

## Bootstrap layout

The shared header loads a local Bootstrap 5.3.8 CSS build before the site styles. The compiled file is included, so the site runs without Node.js or a CDN. Bootstrap provides the page container, responsive CSS Grid, navigation visibility, layout utilities and UI components. Lamma keeps its own typography, colors and JavaScript.

- The host dashboard uses four grid tracks. Each metric spans two tracks on narrow screens and one from 641px (`md`).
- Listing forms and the admin comparison of Arabic and English details use two tracks. Each field spans both tracks until 561px (`sm`).
- Payment cards use all four tracks on narrow screens and two each from 701px (`lg`).
- Navigation switches from the compact menu to desktop links at 1201px (`xl`) using responsive display utilities.
- Sign-in, registration and profile forms use sizing, font weight and layout utilities.
- Search, favorites, property details, reservations, notifications, calendars and admin reviews use flex, grid, alignment and spacing utilities. Page styles define specialized layouts such as calendar days and photo galleries.

### Components

| Bootstrap class | Examples in Lamma |
| --- | --- |
| `btn`, `btn-primary` | Search, sign-in, host actions and admin decisions |
| `card` | Property cards, account panels, dashboard metrics, reservations and payment summaries |
| `form-control`, `form-select` | Account fields, property forms, payments and cancellation forms |
| `alert`, `badge` | Listing notices, review feedback and reservation statuses |
| `table` | Side-by-side comparison of a published property and a proposed edit |

The Sass entry point sets shared component defaults. Site styles use Bootstrap CSS variables for variations such as the `btn-booking` button and the status badges. Native date and time pickers, dialogs and existing event handlers retain their original behavior. Bootstrap JavaScript and Reboot are excluded.

### Rebuilding Bootstrap

The custom breakpoints match the existing layouts. To rebuild after changing [lamma.scss](assets/vendor/bootstrap/lamma.scss), run these optional commands from the project root in PowerShell with Node.js installed.

```powershell
$tools = Join-Path $env:TEMP 'lamma-bootstrap'
npm.cmd install --prefix $tools --ignore-scripts --no-save bootstrap@5.3.8 sass@1.89.2
node "$tools/node_modules/sass/sass.js" --quiet --no-source-map --style=compressed --load-path="$tools/node_modules" assets/vendor/bootstrap/lamma.scss assets/vendor/bootstrap/bootstrap.min.css
```

See the [Bootstrap MIT license](assets/vendor/bootstrap/LICENSE).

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
