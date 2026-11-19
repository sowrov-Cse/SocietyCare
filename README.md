# SocietyCare

A simple PHP and MySQL website for reporting and tracking maintenance issues in a residential society.

## Submission links

- [Source repository](https://github.com/sowrov-Cse/SocietyCare)
- [Live GitHub Pages demo](https://sowrov-cse.github.io/SocietyCare/)

The public demo uses fictional records and lets reviewers browse, filter by status, open issue details, and try the report form. GitHub Pages serves static files. Follow the local setup below to sign in, save reports, and use the full PHP and MySQL workflows.

## Files

- `index.html` — all HTML page markup and CSS together in one `.html` file. No PHP or JavaScript in this file.
- `Images/Logo/SocietyCare.svg` and `Images/background.svg` — logo and background used by the pages.
- `index.php` — reads MySQL data and fills the placeholders in `index.html`.
- `actions.php` — form handling and MySQL queries in PHP.
- `db.php` — MySQL connection and a few small helper functions.
- `SocietyCare.sql` — database tables and demo data.
- `ER Diagram.pdf` — database diagram.
- `docs/` — the HTML, CSS, and image assets published to GitHub Pages.
- `tools/build-pages.php` — rebuilds the public demo from `index.html` and sample data. Run `php tools/build-pages.php` after changing the UI, then commit the regenerated `docs/` files.

## Set up

1. Start MySQL 8.0.16 or newer.
2. Import `SocietyCare.sql` into MySQL. In the MySQL command-line client, run `SOURCE SocietyCare.sql;` from this project folder.
3. If your MySQL username or password differs, edit the connection values near the top of `db.php`.
4. Start the PHP server from this folder: `php -S localhost:8000`.
5. Open `http://localhost:8000/index.php`.

PHP 8.1 or newer with `pdo_mysql` and `mbstring` is required. With XAMPP on Windows, start MySQL from its Control Panel and run `C:\xampp\php\php.exe -S localhost:8000` if PHP is not on your PATH. The SQL script was written for MySQL 8; XAMPP installations using MariaDB may need a compatible MySQL server.

## Demo sign-ins

| Role | Phone | Password |
| --- | --- | --- |
| Resident | `01000000001` | `Demo@12345` |
| Committee | `01000000003` | `Demo@12345` |
| Worker | `01000000004` | `Demo@12345` |

The supplied SQL creates all 18 tables. The website now uses every table: residents can register, report, support, and discuss issues; committee members can link duplicates, assign workers, extend deadlines, escalate overdue work, and review repair estimates; assigned workers can post progress and submit line-item estimates; reporters can accept or reopen repairs; approved estimates can have actual expenses; and accounts can view and mark notifications as read. The **Administrator** page shows open, unassigned, and overdue work.

The optional photo and receipt file paths in the schema are not used by this simple website. Categories, locations, and role assignments come from the SQL seed data rather than being editable in the interface.

The demo accounts are fictional. Change their passwords before using the site outside a local demo.
