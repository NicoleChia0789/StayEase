# StayEase

StayEase is a PHP homestay booking website prototype based on the supplied Figma Make design. It uses PDO MySQL to connect to a MariaDB database.

## Connect to the imported AlwaysData MariaDB database

1. Enable PHP's `pdo_mysql` extension. In XAMPP, use **Apache → Config → PHP (php.ini)**, then restart Apache.
2. Copy the database keys from [`.env.example`](.env.example) into your private `.env` or set them in the PHP server environment. Use the connection values listed under **Databases → MySQL** in AlwaysData. Keep the password out of Git and preserve unrelated local settings. Set `STAYEASE_DB_SSL_CA` to a trusted CA bundle path when configuring verified TLS. [AlwaysData MariaDB connection settings](https://help.alwaysdata.com/en/docs/web-hosting/databases/mariadb/)
3. Before opening the application, verify connectivity using the MariaDB client with the host, port, and user from AlwaysData. Use `-p` by itself to enter the password interactively. Run `SELECT VERSION(), DATABASE();`, `SHOW FULL TABLES;`, and `SELECT homestay_id, avg_rating, review_count FROM v_homestay_ratings LIMIT 1;` against the imported database.
4. Run `SHOW COLUMNS FROM promo_codes LIKE 'deleted_at';` and `SHOW COLUMNS FROM pricing_rules LIKE 'deleted_at';`. If either column is missing, apply [the soft-delete column patch](database/stayease-mariadb-soft-delete-columns.sql) to the selected database before testing promotions and pricing rules. The patch preserves existing records and foreign keys.
5. Use the existing 15 tables and `v_homestay_ratings` view. Keep the old Supabase database as a backup and leave the current live configuration in place until testing is complete. Opening StayEase even on a public page can run booking and payment maintenance, so use a separate test database for application smoke tests.

On the test database, check customer registration, customer and staff sign-in, and staff-only access. Create and edit a listing with photos and facility tags, then check search, filters and ratings. Save and resume a booking draft, apply an active promotion, and try an overlapping reservation. Complete a simulated payment, open its PDF receipt, and exercise cancellation and staff refund processing. Confirm that review creation, editing and moderation update the public ratings as expected.

## Use a separate local MySQL database

1. Start Apache and MySQL in the XAMPP Control Panel.
2. For a fresh setup, import `database/stayease.sql` through phpMyAdmin, then import `database/curate-verified-homestays.sql`. On an existing database, import that same curation file after your previous setup migrations. It keeps listing rows and booking/draft history, retires duplicate or illustrative listing IDs 14–24, corrects the verified OUG, Seapark and Kuala Lumpur suite details, and adds eight more real property examples. The final inventory has 12 active listings with distinct official property photos. StayEase availability and the listed rates remain demonstration data and do not reflect live inventory or current quotes from the property owners.
3. Apply the [soft-delete column patch](database/stayease-mariadb-soft-delete-columns.sql) to the local database if the columns are missing.
4. Set `STAYEASE_DB_HOST`, `STAYEASE_DB_NAME`, `STAYEASE_DB_USER`, and `STAYEASE_DB_PASSWORD` for the local instance, then open `http://localhost/StayEase/`. A standard XAMPP setup uses host `127.0.0.1`, database `stayease`, and port `3306`.

The application expects the selected database's tables to be in place. Import `database/stayease.sql` only for a fresh MySQL database because that setup script recreates its tables. Drafts belong to a user, retain homestay/date/guest/promo/request details, and do not reserve dates. Account and draft storage require a working database connection.

Demo accounts in the supplied SQL use password `Password123`:

- Staff: `admin@stayease.my`
- Customer: `alya@example.com`

## Included screens

- Desktop public pages for home, homestay search, property details, sign-in, registration, profile and bookings.
- `?page=prototype` screen catalogue with 38 labeled screen concepts across all six modules. These links open the corresponding current website routes; they are not separate page files.
- PHP modules for customer management, homestay inventory and AI description editing, booking and availability, promotions and pricing rules, payments and invoices, and reviews.
- `docs/mockup-screen-guide.md` contains a categorized explanation and route for each of the 38 screens, plus screenshot capture guidance.
- StayEase branding, MYR sample data, no customer AI recommendations or chatbot, and predefined staff accounts in the SQL seed.

See [`docs/project-file-guide.md`](docs/project-file-guide.md) for a plain-language explanation of each project file and the current boundary between working PHP/MySQL flows and visual-only mockup screens. The supplied StayEase Homestay logo and palette are in use across the interface.

Staff pages for customer, homestay, booking and availability, promotions and pricing rules, payment review, and review moderation are connected to the database. Payment handling is simulated for the coursework prototype; it does not charge a real payment method.

The curated homestay photos link to the property operators’ published galleries, and repeated generic building photos have been removed. Where the operator provides only one image for a specific suite, the detail page displays a single-photo layout instead of repeating unrelated images. Property facts come from [4Balance Homestay](https://4balancehomestay.com/units/), [Bamboo Hospitality](https://bamboohospitality.com.my/societe-suites-hartamas), [Masbro Village](https://masbrovillage.com/), [Atlante Melaka Homestay](https://atlantehomestay.my.canva.site/), and [Adina Langkawi](https://www.adinalangkawi.com/room/adina-pool-villa). Rates are sample starting nightly prices; applicable pricing rules (such as weekend adjustments) are shown in the availability calendar and final booking quote.

Some descriptions and example values in the screen catalogue are representative coursework content, while the linked routes use the current system pages. Actions on connected modules can update the local database, so use demo accounts and test data for screenshots. Payment is simulated and does not charge real money. The guide in `docs/mockup-screen-guide.md` identifies the current behavior and remaining limits for each screen.

## Mockup screenshots for the assignment

Open `http://localhost/StayEase/?page=prototype` and select screens by module. Capture at 100% browser zoom and a desktop viewport of at least 1366 × 768. The guide in `docs/mockup-screen-guide.md` provides a ready-to-use title, route and explanation for each screen.
# AI description generator setup

The HM-10 generator uses the Gemini `generateContent` REST endpoint. The server reads `GEMINI_API_KEY` from the process environment or the root `.env` file; `GEMINI_MODEL` is optional and defaults to `gemini-3.5-flash-lite`. Never place the key in browser JavaScript or commit it to source control. Apache access to `.env` is denied by `.htaccess`.

Staff can submit 3–5 JPG, PNG or WebP homestay photos (up to 3 MB each and 7 MB combined), a comma separated facility list, and optional keywords. PHP validates and resizes each photo to a maximum 1,280 px edge before sending the images and text to Gemini. The result stays in the session as an editable draft; only HM-11 “Save description” changes the database. If the service is not configured, times out or rejects a request, HM-12 keeps the current record unchanged and staff can retry or type a description manually.

PHP must have the cURL, fileinfo and GD extensions enabled for AI generation. The form keeps manual editing available if these are missing.
