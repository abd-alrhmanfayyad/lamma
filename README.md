# Lamma

Lamma is a property reservation system with Arabic and English interfaces. Guests can search for properties and book stays, hosts can manage listings and reservations, and administrators can review listings and proposed changes.

## Features added in the final phase

### Admin

| Page | What the admin can do |
| --- | --- |
| `admin/dashboard.php` | See total reservations, customers, revenue, and this month's occupancy rate |
| `admin/property-list.php` and `admin/property-form.php` | List, add, edit, activate, and deactivate properties. A new property still goes through listing review |
| `admin/categories.php` | Add and rename categories, and delete those that no property uses |
| `admin/reservations.php` | Filter all reservations by status and cancel an upcoming one |
| `admin/calendar.php` | Close a date range for a property and reopen it. A range with a reservation is refused |
| `admin/users.php` | List users and change their roles. Admins cannot change their own role |

### Guest

| Page | What the guest can do |
| --- | --- |
| `index.php` | Browse a slider of up to five featured properties, best rated first. Search by part of a place name or city in Arabic or English, and sort the results by newest, price or rating |
| `my-reservations.php` | Cancel an upcoming reservation, or change the date of a confirmed one. The booking type and price stay the same |
| `profile.php` | Edit their name and phone number |

## Property map

Every property can have a pin on the map. The location is optional, and the map is hidden when there is none.

| Who | What they see |
| --- | --- |
| Host and admin | A map on the property form. They search, click the map, drag the pin, paste two numbers from Google Maps, or use their current location |
| Everyone on `property.php` | A circle around the general area |
| A guest with a confirmed reservation | The exact pin and an "Open in Google Maps" link on the reservation details page, until the stay ends |

- **Privacy.** `Property::findVisible()` rounds the coordinates to two decimals in SQL. This moves the point by up to 740 metres, so the 800 metre circle always covers the real place. The exact numbers are never in the public HTML. Only `GuestReservation::confirmedLocation()` returns them to a guest.
- **Approval.** A new pin on a published property goes through the same edit request, admin comparison and publication as every other change.
- **Jordan only.** `MapLocation::JORDAN` holds four numbers that make a rectangle around Jordan. The server and the browser both use them. The rectangle also covers some land next to Jordan, so the admin should look at the pin before approving.
- **Services.** [Leaflet](https://leafletjs.com) 1.9.4 is included in `assets/vendor/leaflet`. The map images come from [OpenStreetMap](https://www.openstreetmap.org/copyright) and the search suggestions from [Photon](https://photon.komoot.io). Both are free, need no key, and need an internet connection. If the search is down, the host can still click the map.
- **Current location.** Browsers only allow it on `localhost` or HTTPS.
- **Weather.** `assets/js/weather.js` shows the [Open-Meteo](https://open-meteo.com) forecast for the chosen date under the map. It uses the rounded point, covers the next 16 days, needs no key, and stays hidden if the service fails.

See the [Leaflet license](assets/vendor/leaflet/LICENSE).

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
6. To test the admin pages, register a separate local account. In phpMyAdmin, set the `role` field to `admin` for that account only. After that, change other roles on the admin users page. New listings appear in search after approval.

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

## System overview

```mermaid
flowchart LR
    Browser["Browser<br/>HTML, CSS, JavaScript"]
    subgraph Pages["PHP pages"]
        Guest["Guest pages<br/>project root"]
        Host["Host pages<br/>host/"]
        Admin["Admin pages<br/>admin/"]
    end
    Classes["Classes<br/>classes/<br/>rules and SQL"]
    DB[("MySQL<br/>MariaDB")]

    Browser <-->|"request and response"| Pages
    Pages <-->|"method calls"| Classes
    Classes <-->|"SQL through PDO"| DB
```

A page reads the request, calls a class, and prints the result. The classes hold the rules and almost all of the SQL. Most pages first load `includes/setup/`, which starts the session, selects the language, checks the CSRF token on POST requests, and controls access to host and admin pages.

## Main tables

```mermaid
erDiagram
    users |o--o{ properties : "owns"
    categories ||--o{ properties : "groups"
    properties ||--o{ booking_options : "offers"
    properties ||--o{ blocked_dates : "is closed on"
    users |o--o{ reservations : "makes"
    booking_options ||--o{ reservations : "is booked as"
    reservations ||--o{ payments : "is paid by"

    users {
        int id PK
        varchar email UK
        enum role "admin or user"
    }
    categories {
        int id PK
        varchar name_ar UK
        varchar name_en UK
    }
    properties {
        int id PK
        int owner_id FK
        int category_id FK
        decimal latitude "empty without a pin"
        decimal longitude "empty without a pin"
        enum approval_status "pending, approved, rejected"
        tinyint is_active
    }
    booking_options {
        int id PK
        int property_id FK
        enum booking_type "day_use or overnight"
        decimal price
    }
    blocked_dates {
        int id PK
        int property_id FK
        datetime start_datetime
        datetime end_datetime
    }
    reservations {
        int id PK
        int user_id FK "empty for manual bookings"
        int booking_option_id FK
        datetime start_datetime
        datetime end_datetime
        decimal total_price
        enum status
    }
    payments {
        int id PK
        int reservation_id FK
        decimal amount
        enum payment_status
    }
```

A reservation reaches its property through `booking_options`. The [schema](database/schema.sql) also has tables for photos, amenities, reviews, favorites, notifications, and property edit requests.

## Project structure

| Folder | Role |
| --- | --- |
| Project root | Guest pages, sign-in, and small endpoints such as `availability.php` |
| `admin/` | Admin pages |
| `host/` | Host pages |
| `classes/` | Application rules and database queries, grouped by feature |
| `includes/setup/` | Language selection, sessions, and page access checks. `account.php` checks the signed-in user and the CSRF token, and `login-redirect.php` returns users to their page after sign-in |
| `includes/helpers.php` | Small functions shared by the pages: `escapeHtml`, `formField`, `displayAmount`, `showPageError`, and `placeMap` |
| `includes/reservations/host-setup.php` | Prepares the shared data for the host dashboard, reservation, calendar, and payment pages |
| `includes/` (other folders) | Shared layout, forms, and page sections, grouped by feature |
| `languages/` | Arabic and English texts, one file per language for each area |
| `assets/` | CSS, JavaScript, images, fonts, and the local Bootstrap and Leaflet files |
| `config/` | Database settings. Git ignores every `*.local.php` file |
| `database/` | Schema, migrations, and demo seeder |
| `uploads/` | Published property photos |
| `tests/` | Tests that run on a temporary database |

### Classes

| Path | Purpose |
| --- | --- |
| `classes/Database.php` | Opens the PDO connection using the local settings |
| `classes/accounts/` | User accounts and authentication |
| `classes/admin/` | Admin statistics, properties, reservations, and calendar |
| `classes/properties/` | Properties, map locations, categories, availability, and reviews |
| `classes/property-edits/` | Edit requests, revision history, photos, and publication |
| `classes/reservations/` | Guest and host reservations, calendars, and cancellations |
| `classes/payments/` | Payments, host earnings, and sandbox checkout |
| `classes/favorites/` and `classes/notifications/` | Favorites, price alerts, and notifications |

The final phase added four classes in `classes/admin/`.

| New class | Role |
| --- | --- |
| `AdminStats` | Calculates the dashboard numbers |
| `AdminReservation` | Lists, filters, and cancels reservations |
| `AdminProperty` | Lists, updates, activates, and deactivates properties |
| `AdminCalendar` | Lists, closes, and reopens dates in `blocked_dates` |

It also extended existing classes. `Category` and `User` gained the admin actions, `Property` selects the featured properties, and `GuestReservation` cancels a reservation or changes its date.

## Database updates and optional features

- **Existing installations.** The schema includes every migration. Back up your database and follow the [migration guide](database/migrations/README.md) to apply only missing updates. Keep the schema in sync with future database changes.
- **Demo data.** Follow the [seeder guide](database/seeders/README.md) to add sample listings. The cleanup tracking table and trigger change are only needed if you use the demo seeder.
- **Test payments with Stripe.** Follow the [Stripe setup guide](database/stripe-sandbox.md) to add a test key. The key stops working after 7 days, and the guide shows how to renew it. The site works without a key, but guests cannot pay online. Prices and saved payments stay in JOD, and Stripe charges in USD at a fixed rate of 1 USD = 0.709 JOD. Cancelling a paid booking does not refund it automatically.
- **If cURL does not load in XAMPP.** Stripe payments need the PHP extension `curl`. Copy `C:\xampp\php\brotlidec.dll` to `C:\xampp\apache\bin` and restart Apache.
- **Photo storage.** Apache needs write access to `uploads/` for published photos. Private photos for proposed edits default to `C:\xampp\lamma-private\property-edits`. To change the location, set `LAMMA_EDIT_PHOTOS_DIR` to a writable directory outside the web root.

## Running tests

Run the suite from the project root.

```powershell
C:\xampp\php\php.exe tests/run.php
```

The suite requires a local MariaDB account that can create and drop a test database and create tables, temporary tables, triggers, and views. It uses `root` by default. Set `LAMMA_TEST_USER` and `LAMMA_TEST_PASSWORD` to use a dedicated test account.

The runner creates a database with a random name starting with `lamma_test_`, imports the schema, and tests reservations, permissions, and payments using a fake Stripe. It never calls the internet and runs without the application database or a payment API key.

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
