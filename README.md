# Sekunde FM

News site for Sekunde FM (Ghana): a dependency-free PHP 8.2+ application replacing the
WordPress install. No framework, no Composer, no build step — it runs from a plain
FTP upload or a git deploy.

## Requirements

- PHP 8.2+ with `pdo_mysql`, `gd`, `zip`
- MySQL / MariaDB 10.4+

## Install

1. Copy `app/config.example.php` to `app/config.php` and fill in the database,
   `base_url`, `debug` and a unique `ip_salt`.
2. Import `app/schema.sql`, then any files in `app/migrations/` in order.
3. Point the document root at `public/`. `app/`, `storage/` and `tools/` must sit
   above it and never be web-reachable.
4. Make `public/uploads/` and `storage/` writable by PHP.

## Layout

| Path | Purpose |
| --- | --- |
| `public/` | document root: front controller, assets, uploaded media |
| `app/` | bootstrap, router, models, controllers, views, schema |
| `storage/` | backups, cache, logs, deploy releases (never public) |
| `tools/` | one-off migration, QA and image scripts (CLI only) |

## Notes

- `app/config.php`, `public/uploads/*` and `storage/*` are git-ignored: they are
  per-machine or runtime data, so a deploy never overwrites live credentials or media.
- Roles mirror WordPress: administrators manage settings, team and backups; editors
  write, publish and upload.
