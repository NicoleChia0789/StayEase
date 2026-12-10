# StayEase

StayEase is a PHP homestay booking website prototype based on the supplied Figma Make design. The team uses a shared Supabase PostgreSQL database. A local MySQL database is also supported.

## Run locally with XAMPP and the team Supabase database

1. Pull the latest code into the StayEase folder under `C:\xampp\htdocs`.
2. In XAMPP Control Panel, open **Apache → Config → PHP (php.ini)**. Enable `extension=pdo_pgsql` by removing its leading semicolon if present, then restart Apache.
3. Copy the settings from [`.env.example`](.env.example) into your local `.env`. If you already have a `.env`, keep your existing settings and add or update only the database entries.
4. Open the team's existing Supabase project. In **Connect → Session pooler**, copy the host and pooler username into `.env`, and use the database password provided privately by the project owner. Keep port `5432`, database `postgres`, and SSL mode `require`. Keep your completed `.env` out of Git.
5. Open `http://localhost/StayEase/` with Apache running. The shared database is already populated. Each teammate uses the same database, so bookings and edits are shared. MySQL can be stopped for this setup.

## Use a separate local MySQL database

1. Start Apache and MySQL in the XAMPP Control Panel.
2. For a fresh setup, import `database/stayease.sql` through phpMyAdmin, then import `database/curate-verified-homestays.sql`. On an existing database, import that same curation file after your previous setup migrations. It keeps listing rows and booking/draft history, retires duplicate or illustrative listing IDs 14–24, corrects the verified OUG, Seapark and Kuala Lumpur suite details, and adds eight more real property examples. The final inventory has 12 active listings with distinct official property photos. StayEase availability and the listed rates remain demonstration data and do not reflect live inventory or current quotes from the property owners.
3. Open `http://localhost/StayEase/`.
4. Set `STAYEASE_DB_DRIVER=mysql` in your local `.env`. Optional overrides are `STAYEASE_DB_HOST`, `STAYEASE_DB_NAME`, `STAYEASE_DB_USER`, and `STAYEASE_DB_PASSWORD`. The defaults are `127.0.0.1`, `stayease`, `root`, and an empty password.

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
