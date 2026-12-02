# SocietyCare

SocietyCare is a community maintenance portal for residents, committee members, and maintenance workers.

## Public frontend

Open the [SocietyCare demo](https://sowrov-cse.github.io/SocietyCare/) and choose a role. The demo uses fictional records. You can browse reports, review the maintenance queue, and try the report form. The demo discards the form contents and shows a local confirmation. The sign-in and registration previews have disabled controls.

The site is entirely in `docs/`. In GitHub **Settings → Pages**, the publishing source is **Deploy from a branch**, **new-ui**, **/docs**. For a local preview, serve `docs/` through a static server, for example:

```sh
python -m http.server 5500 --directory docs
```

Open `http://localhost:5500/`. To rebuild the fictional dashboards after editing `views.html` or the sample records, run `php tools/build-pages.php` from the repository root. GitHub Pages serves the generated files.

## PHP application

The separate `backend/` folder contains the PHP application and the views it needs when hosted together with PHP. To run it, use PHP 8.1+ with MySQLi and a MySQL or MariaDB instance. For a fresh database, import `SocietyCare.sql`. Copy `backend/db.example.php` to `backend/db.php` and set the database credentials.

```sh
php -S localhost:8000 -t backend
```

Open `http://localhost:8000/index.html` for live sign-in. Its requests stay on the PHP host. The active role dashboards are `resident_dashboard.php`, `dashboard.php`, and `worker.php`. The older `index.php` detail and administration renderer uses a different database setup. Those screens are available in the public demo using fictional records.
