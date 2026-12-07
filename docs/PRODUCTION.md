# Production: what is deployed and how to undo it

Live: **https://sekundefm.com** — plain PHP 8.3 on LiteSpeed, no framework, no Composer.

## Layout on the host

The hosting account's FTP (and cPanel) put the application *inside* the document
root, because `/public_html` is chrooted to `domains/sekundefm.com/public_html`:

```
domains/sekundefm.com/public_html/
├── index.php          <- entry point (the old WordPress index.php was replaced)
├── .htaccess          <- routing, hardening, deny rules
├── app/               <- code (denied by .htaccess)
├── storage/           <- backups, caches (denied)
├── tools/             <- CLI utilities (denied)
├── assets/  uploads/  <- public
└── wp-*               <- the retired WordPress install, left on disk
```

`app/config.php` holds the connection settings; `SEK_PUBLIC` resolves to the
document root itself for this layout.

## What was left behind, on purpose

The old WordPress files (`wp-admin/`, `wp-includes/`, `wp-content/`,
`wp-config.php`, `wp-*.php`) are still on disk. `.htaccess` returns **403** for all
of them, so they are neither reachable nor an attack surface. The WordPress
database was not touched, so the previous site could be restored from it.

## Rolling back to WordPress

1. Restore the two files kept in `storage/backups/live-wp/` of the local project
   (they were downloaded before the switch):
   - `index.php` (405 bytes, WordPress front controller)
   - `.htaccess` (1,179 bytes, the previous rewrite rules)
2. Upload both to `domains/sekundefm.com/public_html/`, overwriting ours.
3. Delete or rename `app/` if you want the PHP code gone.

No database step is needed: the WordPress tables were never modified.

## How updates ship

`/admin/deploy` on the live site pulls `github.com/Ajigiwe/sekunde-fm` over HTTPS
and unpacks the zipball. It never touches `app/config.php`, `uploads/`, `storage/`
or `.git/`, keeps a snapshot per deploy in `storage/releases/`, and can roll back
to any of the last six. Schema changes are a separate press (`/admin/deploy` →
migrations) because MySQL DDL is not transactional.

## Things to know

- **The live site and `news.sekundefm.com` currently share one database**
  (`sekundefm_sekunde_presslay`). That was deliberate to avoid a second content
  import; it also means a story published on staging appears live. Split them by
  creating a second database, importing a backup, and pointing
  `app/config.php` at it.
- **Rotate the cPanel password.** The migration used the account's old password.
  The FTP password for `news@sekundefm.com` is weak too.
- The account was at its **disk quota** during the first staging attempt. Check
  cPanel → Disk Usage before adding more media.
