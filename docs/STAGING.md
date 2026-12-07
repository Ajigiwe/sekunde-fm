# Day 6 — staging on presslay.sekundefm.com

The subdomain is a throwaway copy of the site on the real host. It exists so the app meets
LiteSpeed, PHP 8.3, the real database and the real file permissions **before** the live site
does. Nothing on it is public or permanent: when Day 7 is done, delete it.

## 1. Create it (cPanel, ~5 minutes)

You need three things; I cannot create any of them without panel access.

### a. The subdomain

**cPanel → Domains → Create A New Domain**

| Field | Value |
| --- | --- |
| Domain | `presslay.sekundefm.com` |
| Document root | `presslay.sekundefm.com` — **uncheck** "share document root with sekundefm.com" |

The document root must be its **own** folder. That is the whole point: it reproduces the
production layout, where `app/`, `storage/` and `tools/` sit one level above `public/` and are
not reachable from the web.

### b. A database

**cPanel → MySQL Databases**

1. Create database `sekunde_presslay`
2. Create user `sekunde_presslay` with a strong password (the panel will prefix both with your
   account name — copy the full names it shows)
3. Add the user to the database with **All privileges**

No tables needed: I import `app/schema.sql` and the migrations.

### c. FTP access to that folder

The existing FTPS account is fine if it can write to the new document root; otherwise create a
dedicated one. I need the **host, port, username, password, and the path** that maps to the
subdomain's folder (e.g. `/presslay.sekundefm.com`).

## 2. What I need back from you

```
subdomain docroot path : /presslay.sekundefm.com        (or whatever the panel chose)
database name          : <account>_sekunde_presslay
database user          : <account>_sekunde_presslay
database password      : …
database host          : localhost                       (cPanel default)
FTP host / port / user : …
```

## 3. What I do once those exist

1. Upload the application: `app/`, `public/`, `tools/`, `storage/.htaccess`, `README.md` —
   **not** `storage/backups/`, **not** local `public/uploads/2026/`
2. Write `app/config.php` from `app/config.staging.example.php` with the real values
   (`base_url = https://presslay.sekundefm.com`, `env = staging`, `debug = true`)
3. Import `app/schema.sql`, then the three files in `app/migrations/`
4. Load content from the Day-6 backup (`storage/backups/wordpress-2026-12-07-0057.zip`):
   122 posts, 3 pages, 231 media records, 231 images converted to WebP on the host
5. Sign in, then open **Admin → Deploy** and read the *Host readiness* panel. It reports PHP
   version, the six required extensions, writable folders, database, HTTPS and — the one that
   decides the deploy engine — whether the host can reach `api.github.com`
6. Point the deploy screen at `Ajigiwe/sekunde-fm` and press **Check GitHub for updates**
7. Verification sweep: home / section / story / search / page / listen / sitemaps / 404 / 301,
   admin pages for both roles, image variants, gzip + cache headers, and one full backup +
   restore through the UI

## 4. What "ready for production" looks like

- Every Host readiness check green (HTTPS included)
- Deploy engine reachable, one pull deployed, one rollback performed
- Backup created on staging and restored successfully
- All 122 stories rendering with images, no 404s in the log
- Traffic logging recording, excluding bots
- `debug` off in the file that will become production

## 5. If staging goes wrong

Delete the subdomain and the database. The live site is untouched throughout — it still runs
WordPress at `sekundefm.com` from `public_html`, and the content backup from Day 6 is the
recovery point for the *content* either way.
