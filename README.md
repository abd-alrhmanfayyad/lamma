# Lamma

Lamma is a property reservation system with Arabic and English interfaces. Guests can search for properties and book stays, hosts can manage listings and reservations, and administrators can review listings and proposed changes.

## What admins and guests can do

### Admin

| Page | What the admin can do |
| --- | --- |
| `admin/dashboard.php` | See total reservations, customers, revenue, and this month's occupancy rate |
| `admin/property-list.php` and `admin/property-form.php` | List, add, edit, activate, and deactivate properties. A new property still goes through listing review |
| `admin/categories.php` | Add and rename categories, and delete those that no property uses |
| `admin/reservations.php` | Filter all reservations by status and cancel an upcoming one. With `?user=ID` it shows only the bookings of one user, as a guest or on their own places |
| `admin/calendar.php` | Find a place by name, city, host name or exact number, with 12 places per page. Then close a date range for it and reopen it. A range with a reservation is refused |
| `admin/users.php` | Search users by name, email or phone, with 20 users per page. Change their roles, and block or unblock them. Admins cannot change their own role. The booking count opens the bookings of that user |

### Guest

| Page | What the guest can do |
| --- | --- |
| `index.php` | Browse a slider of up to five featured properties, best rated first. Search by part of a place name or city in Arabic or English, and sort the results by newest, price or rating. Each page shows 12 places |
| `my-reservations.php` | Cancel an upcoming reservation, or change the date of a confirmed one. The booking type and price stay the same. The host gets a notification each time |
| `profile.php` | Edit their name and phone number |

## Blocking a user

The column `users.blocked_at` holds the time of the block, and `NULL` means that the account is not blocked. `AdminUser::block()` holds the rules.

- **Who.** An admin cannot block themselves or another admin. A blocked user cannot become an admin.
- **Sessions.** Every open session ends on its next request. The login page says that the account is blocked only after the correct password.
- **Listings.** They become inactive in the same transaction. Unblocking does not turn them on again.
- **Bookings and payments.** They stay as they are. The confirmation shows how many upcoming bookings the user has as a guest and as a host.
- **Open requests.** Every page and AJAX request checks the account first. Saving a new booking, listing or payment checks it again inside its own transaction, because an admin can block the user in between.
- **Open Stripe pages.** Lamma saves the block first and then asks Stripe about them. The [Stripe guide](docs/stripe-sandbox.md#when-a-guest-is-blocked) explains it.

## Property map

Every new listing needs a pin on the map. An older listing can still be edited without one, and its public map stays hidden.

| Who | What they see |
| --- | --- |
| Host and admin | A satellite map on the property form, with a button for the street map. A public demo without an Esri key shows only the street map. They search for their area and click their place. They can also drag the pin, paste two numbers from Google Maps, or use their current location |
| Admin on the review pages | The exact pin on a satellite map and an "Open in Google Maps" link |
| Everyone on `property.php` | The same map and link, before any booking |
| A guest with a confirmed reservation | The same map and link on the reservation details page, until the stay ends |

- **Privacy.** The exact location of an approved, active property is public. `Property::findVisible()` returns it, and the listing form tells the host. A property without a pin shows no map.
- **Shared code.** `createMap()` in `assets/js/map.js` builds every map: the satellite images with place names, the street map and the two buttons. `pinMap()` in `includes/helpers.php` prints a map with a pin. It opens close enough to show the building.
- **Approval.** A new pin on a published property goes through the same edit request, admin comparison and publication as every other change.
- **Jordan only.** `MapLocation::JORDAN` holds four numbers that make a rectangle around Jordan. The server and the browser both use them. The rectangle also covers some land next to Jordan, so the admin should look at the pin before approving.
- **City.** `JordanCity::ALL` lists the 12 governorate centres, the Dead Sea, Petra and Wadi Rum. The host chooses one, and the server refuses anything else. Placing the pin selects the nearest city, calculated in `assets/js/location-picker.js`, until the host chooses one by hand. An old listing keeps its own city name, even when it is not in the list.
- **Opening view.** A pin or a chosen city opens at its own place. Without them, the map opens at the city of the host's newest listing, then at the user's position, and otherwise around Amman. The position is used only when the browser already allows it, so opening the page never asks for permission. This never places a pin or chooses a city. An admin who adds a listing skips the first step.
- **Address.** The form no longer asks for one. New listings save an empty text, and old addresses stay in the database.
- **Services.** [Leaflet](https://leafletjs.com) 1.9.4 is included in `assets/vendor/leaflet`. The street map comes from [OpenStreetMap](https://www.openstreetmap.org/copyright), the satellite images from Esri, and the search suggestions from [Photon](https://photon.komoot.io). On XAMPP the site calls them without a key. They need an internet connection. If the search is down, the host can still click the map.
- **Esri terms.** The maps use Esri [World Imagery](https://www.arcgis.com/home/item.html?id=10df2279f9684e4a9f6a7f08febac2a9) and World Boundaries and Places. Their [terms](https://goto.arcgis.com/termsofuse/viewtermsofuse) belong to the Esri Master License Agreement. Every map must show "Powered by Esri" and the data sources, so do not remove that line. The images must not be downloaded for offline use. The tiles load without a key, but Esri [asks apps](https://github.com/Esri/esri-leaflet#terms) to license their use with an API key or an ArcGIS account.
- **Esri key.** A public site puts its key in `esri_key` in `config/site.local.php`. The maps then use [Esri's addresses for keys](https://developers.arcgis.com/rest/basemap-styles/service-data/). Visitors can see the key, and Esri does not stop other sites from using it. So the key must only be able to load map tiles, and pay-as-you-go must stay off. The [Ubuntu guide](docs/deploy-ubuntu.md#optional-the-satellite-map) shows how.
- **Zoom.** Esri has no image at the closest zoom in some areas. The map then enlarges the image from one level out.
- **Current location.** Browsers only allow it on `localhost` or HTTPS.
- **Weather.** `assets/js/weather.js` shows the [Open-Meteo](https://open-meteo.com) forecast for the chosen date under the map. It reads the point from the map element, covers the next 16 days, needs no key, and stays hidden if the service fails.

See the [Leaflet license](assets/vendor/leaflet/LICENSE).

## Arabic and English texts

Listing names, descriptions and category names have one field for each language. `LanguageText` holds the rule for hosts and admins.

- An Arabic text needs at least one Arabic letter and has no letters of another script. For example, a host writes "واي فاي" and not "WiFi".
- An English text needs at least one Latin letter, such as `a` or `é`, and has no letters of another script.
- Numbers, punctuation, tashkeel, emoji and new lines are fine in both.
- The server decides. `assets/js/language-fields.js` shows the same message before the form is sent.
- An older listing with a wrong text can still be edited. The text is checked only when it changes.

## Uploaded photos

`UploadedPhoto` holds the rules for every photo: JPEG, PNG or WebP, up to 5 MB each and up to 6 for one place. `UploadedPhoto::clean()` saves every uploaded photo again before it is stored. The new file has no GPS location or other hidden details. Phones often save a photo on its side with a note about how to turn it, so the photo itself is turned first. A photo longer than 3000 pixels is made smaller. A photo with more than 25 million pixels is refused, because opening it needs too much memory. Photos that were uploaded before this change stay as they are.

## Local setup

These instructions assume XAMPP on Windows, PHP 8.2, and MariaDB 10.11.

1. Place the project in `C:\xampp\htdocs\reservation-system`. Start Apache and MySQL in the XAMPP Control Panel. Enable the PHP extensions `pdo_mysql`, `mbstring`, `fileinfo`, `exif`, and `gd`. XAMPP has `gd` turned off: in `C:\xampp\php\php.ini`, remove the `;` before `extension=gd`, then restart Apache. Photo uploads need it.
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

## Public demo

The [Ubuntu guide](docs/deploy-ubuntu.md) puts Lamma on a public server. The root `.htaccess` file hides the private folders there and on XAMPP. When `demo` is on in `config/site.local.php`, the site asks search engines not to list it and locks the name, phone number and password of the shared demo accounts.

## Colours

Every colour of a button or a link comes from one place: the variables at the top of `assets/css/style.css`. Each variable has a light value in `:root` and a dark value in `[data-theme="dark"]`.

| Variable | What it does |
| --- | --- |
| `--button` | Fills a main button, the letter beside the user's name and the revenue card |
| `--button-hover` | Fills a main button under the mouse |
| `--button-text` | The text on a main button |
| `--danger-button` | The red border and text of a dangerous button. Never a fill |
| `--link` | Links to another page, small icons, a selected choice and the keyboard focus ring |
| `--coral` | Decoration only, such as chart bars and the edge of a notice. Never text |
| `--error-text`, `--error-border`, `--error-bg` | Error messages. They stay red |

Every page uses the same four shapes:

| The user wants to | Shape | Write |
| --- | --- | --- |
| Do the main action: search, book, pay, save, sign up | A filled button | `class="btn btn-primary"` |
| Do something dangerous: delete, block, cancel a booking, reject, remove, withdraw | A button with a red border, red text and no fill, at least 44px high | `class="btn btn-danger"` and a confirmation message |
| Do something that is neither: log out, deactivate a listing | The same button in the colour of the text | `class="btn btn-neutral"` |
| Go to another page | A text link | A normal link in `--link` |

Something that changes data never looks like a link. A link that only opens a page never looks like a dangerous button.

**To change a colour,** change its light value and its dark value in `style.css`. Nothing else is needed, except for these copies that cannot read the CSS:

- `button_color` in `classes/payments/StripeSandbox.php` must match the light `--button`, because Stripe shows its own payment page.
- The house in `assets/images/lamma.svg` has the same orange. The browser tab uses this file too.

Dangerous buttons are red: `--danger-button` is `#b52b20` in light mode and `#ff887b` in dark mode. Only the border and the text are red. The button never gets a red fill, also under the mouse, with keyboard focus or when pressed. Keep a contrast of at least 4.5 between a text and its background.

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
| `btn`, `btn-danger` | Delete, block, cancel, reject and remove. [Colours](#colours) explains the button shapes |
| `card` | Property cards, account panels, dashboard metrics, reservations and payment summaries |
| `form-control`, `form-select` | Account fields, property forms, payments and cancellation forms |
| `alert`, `badge` | Listing notices, review feedback and reservation statuses |
| `table` | Side-by-side comparison of a published property and a proposed edit |

The Sass entry point sets shared component defaults. Site styles use Bootstrap CSS variables for variations such as the button colours and the status badges. `btn-booking` only makes a button less round. Native date and time pickers, dialogs and existing event handlers retain their original behavior. Bootstrap JavaScript and Reboot are excluded.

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

## Words used in the code

Some things have more than one name. This list shows what each word means.

| Word | Meaning |
| --- | --- |
| Property, place, stay | The same thing. `property` is the word in the database and the classes, `place` is common in variables and texts, and `stay` is on the guest pages and in the CSS. `stay` can also mean the time a guest spends there |
| Listing | A property that a host adds or edits, or that waits for an admin, as in `listing-form.php` and `ListingReview` |
| Owner, host | The user in `properties.owner_id`. The pages say host |
| Reservation, booking | The same thing. The table is `reservations`, and many texts and variables say `booking` |
| Hold | A reservation with the status `pending`. It keeps the date until `expires_at` while the guest pays |
| Closure | A row in `blocked_dates`, a time when nobody can book |
| Review | Stars and a comment from a guest in `PropertyReview`, the decision of an admin in `ListingReview`, or the step that shows the details before saving in the `$review` variables |
| Snapshot | A saved copy that does not change later, such as the name of the property at the time of the booking |
| Sandbox | The test mode of Stripe. No real money moves |

## Project structure

| Folder | Role |
| --- | --- |
| Project root | Guest pages, sign-in, and small endpoints such as `availability.php` |
| `admin/` | Admin pages |
| `host/` | Host pages |
| `classes/` | Application rules and database queries, grouped by feature |
| `includes/setup/` | Language selection, sessions, and page access checks. `account.php` checks the signed-in user and the CSRF token, and `login-redirect.php` returns users to their page after sign-in |
| `includes/helpers.php` | Small functions shared by the pages: `escapeHtml`, `formField`, `displayAmount`, `showPageError`, `icon`, `placeMap`, `mapSwitch`, `pinMap`, `languageAttributes`, and `languageError` |
| `includes/setup/host-panel.php` | Prepares the shared data for the host dashboard, reservation, calendar, and payment pages |
| `includes/` (other folders) | Shared layout, forms, and page sections, grouped by feature |
| `languages/` | Arabic and English texts, one file per language for each area |
| `assets/` | CSS, JavaScript, images, fonts, and the local Bootstrap and Leaflet files |
| `config/` | Database settings, the Stripe test key, and the address, demo setting and Esri key of a public server. Git ignores every `*.local.php` file |
| `database/` | Schema, migrations, and demo seeder |
| `uploads/` | Published property photos |
| `tests/` | Tests that run on a temporary database |
| `docs/` | Guides for a public server and for Stripe test payments |

### Classes

| Path | Purpose |
| --- | --- |
| `classes/Database.php` | Opens the PDO connection using the local settings |
| `classes/Site.php` | Knows the address of the site, whether it is a demo, and the Esri key |
| `classes/PhoneNumber.php` | Checks a phone number and returns it in one form, such as +962791234567. The profile and the manual reservation use it. `Payment` uses its table of Arabic digits |
| `classes/LanguageText.php` | Checks that an Arabic text has only Arabic letters and an English text only Latin letters. The listing forms and the categories use it |
| `classes/AttemptLimit.php` | Limits wrong passwords, new accounts and photo uploads from one network |
| `classes/accounts/` | User accounts and authentication |
| `classes/admin/` | Admin statistics, properties, reservations, calendar, and users |
| `classes/properties/` | Properties, uploaded photos, map locations, cities, categories, availability, and reviews |
| `classes/property-edits/` | Edit requests, revision history, photos, and publication |
| `classes/reservations/` | Guest and host reservations, calendars, and cancellations. `HostClosures` closes and reopens days, `ManualBooking` saves a booking that the host took by phone, and both save under the lock of `HostPlace` |
| `classes/payments/` | Payments, host earnings, and sandbox checkout |
| `classes/favorites/` and `classes/notifications/` | Favorites, price alerts, and notifications |

These classes in `classes/admin/` hold the admin actions.

| Class | Role |
| --- | --- |
| `AdminStats` | Calculates the dashboard numbers |
| `AdminReservation` | Lists, filters, and cancels reservations |
| `AdminProperty` | Lists, updates, activates, and deactivates properties |
| `AdminCalendar` | Lists, closes, and reopens dates in `blocked_dates` |
| `AdminUser` | Searches, blocks, and unblocks users |

Some actions are in the other classes: `Category` saves the categories, `User` changes a role, `Property` selects the featured properties, and `GuestReservation` cancels a reservation or changes its date.

## Database updates and optional features

- **Existing installations.** The schema includes every migration. Back up your database and follow the [migration guide](database/migrations/README.md) to apply only missing updates. Keep the schema in sync with future database changes.
- **Demo data.** Follow the [seeder guide](database/seeders/README.md) to add sample listings. The cleanup tracking table and trigger change are only needed if you use the demo seeder.
- **Test payments with Stripe.** Follow the [Stripe setup guide](docs/stripe-sandbox.md) to add a test key. The key stops working after 7 days, and the guide shows how to renew it. The site works without a key, but guests cannot pay online. Prices and saved payments stay in JOD, and Stripe charges in USD at a fixed rate of 1 USD = 0.709 JOD. Cancelling a paid booking does not refund it automatically.
- **If cURL does not load in XAMPP.** Stripe payments need the PHP extension `curl`. Copy `C:\xampp\php\brotlidec.dll` to `C:\xampp\apache\bin` and restart Apache.
- **Photo storage.** Apache needs write access to `uploads/` for published photos. Private photos for proposed edits default to `C:\xampp\lamma-private\property-edits`. To change the location, set `LAMMA_EDIT_PHOTOS_DIR` to a writable directory outside the web root.

## Running tests

Run the suite from the project root.

```powershell
C:\xampp\php\php.exe tests/run.php
```

The suite requires a local MariaDB account that can create and drop a test database and create tables, temporary tables, triggers, and views. It uses `root` by default. Set `LAMMA_TEST_USER` and `LAMMA_TEST_PASSWORD` to use a dedicated test account.

The runner creates a database with a random name starting with `lamma_test_`, imports the schema, and tests reservations, permissions, and payments using a fake Stripe. It never calls the internet and runs without the application database or a payment API key.

The runner drops the test database even if a check fails. Forcibly stopping the process may leave the database behind.

## Measuring search and reservation performance

Run the benchmark separately from the functional tests.

```powershell
C:\xampp\php\php.exe tests/run.php --benchmark
```

The runner uses a fresh local MariaDB database and synthetic records. It measures one warm-up followed by nine timed runs per case. It reports median PHP elapsed time and SQL statement counts from the session's `Questions` counter. Setup, verification, transaction boundaries, and browser rendering are excluded. Each iteration rolls back its changes.

- Date searches use 100 and 500 properties with weekly closures, blocked dates, and confirmed stays. The benchmark checks the IDs and order of all matches.
- Guest completion uses 1,000 past stays, 10 belonging to the current guest. The page only needs to complete that guest's stays. The host pages separately process stays at properties the host owns.

Compare runs on the same machine with similar database load. The benchmark measures the current code and excludes full page loads.
