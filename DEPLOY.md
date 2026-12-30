# Deployment

This project runs on shared hosting at `ssh.ethera.be` under
`/web/roanbuysse/buysse.io/topo`, served as `topo.buysse.io`. The `topo` MySQL
user is restricted to connections from the shared web host (ProxySQL
"External connections" off), so all DB-touching commands (migrations, import,
data copy, CLI scripts) must run on the shared host, not from a workstation.

## First-time setup on the shared host

1. `composer install` (or `composer update` when bootstrapping a new lock).
   Packages land in `lib/external/packages` (`vendor-dir` in `composer.json`).
   The Composer post-install script runs `util/bin/patch-vendor-migrations.php`
   so the skeleton-file migration uses MySQL 8 compatible `DROP COLUMN`
   syntax.
2. Copy `config/environment.php.dist` to `config/environment.php` and fill in:
   - `database` DSN: `mysqli://topo:<password>@mysql.ethera.be/topo`. The
     password must not contain `#`, `?` or `/` (Skeleton's mysqli proxy uses
     `parse_url()` without `urldecode()`); alphanumerics plus `- _ . ! % + = & : @`
     are safe.
   - `source_database` DSN for the old `tools` database (only for the one-time
     data copy; can be cleared afterwards).
   - `nas` block: `transport` (`filestation` or `webdav`), `base_url`,
     `webdav_base_url`, read `account`/`password`, optional write
     `upload_account`/`upload_password` (fall back to read credentials),
     `folder_path` (e.g. `/public/Topo's`), optional `unsorted_folder`
     (default `nog te sorteren`), optional `max_upload_bytes` (default
     104857600 = 100 MB).
   - front passwords via step 6 below (`front_password` table, managed in Admin → Settings).
   This file is git-ignored and must never be committed.
3. Run migrations:
   ```bash
   php util/bin/skeleton migrate:status
   php util/bin/skeleton migrate:up
   ```
   `util/bin/skeleton` relaxes the session `sql_mode` for legacy framework
   migrations; `migrate:status` should end with `Database is up-to-date`.
4. Copy the curated tools dataset (all 8 `topo_*` tables, preserving ids,
   uuid, sha256, display names, favorite, validated, descriptions and links):
   ```bash
   php util/bin/topo_copy_from_tools.php             # dry run
   php util/bin/topo_copy_from_tools.php --execute
   ```
   The script is idempotent, prints per-table source/target counts and uuid
   (and sha256) presence counts, never writes to the source database, and sets
   `db_version` to the latest project migration.
5. Create an admin account:
   ```bash
   php util/bin/user roan@buysse.io '<strong password>' admin
   ```
   Promote/reset existing accounts with the same command. Password reset mails
   use PHP `mail()` from `no-reply@buysse.io`; verify the hosting mail setup.
6. Set the shared front password:
   ```bash
   php util/bin/front-password '<strong front password>' 'Initial password'
   ```
   This stores only the password hash in the `front_password` table; the
   plaintext is never stored or logged. The migration imports any existing
   `front_password_hash` from `config/environment.php` as the first row.
7. Optional: run the first NAS scan from the shared host:
   ```bash
   php util/bin/topos_scan.php --quiet
   ```
   There is deliberately no web scan button.

## Deploying an update

1. Sync the application files: `app/`, `lib/base/`, `lib/model/`,
   `lib/component/`, `po/` (UI translations), `migration/`, `config/` (never
   `config/environment.php` from local), `composer.json`, `composer.lock`,
   `util/bin/`, `phpunit.xml`, `tests/`, `robots.txt`, `.htaccess`,
   `.well-known/`, `README.md`, `DEPLOY.md`.
   Never sync `tmp/`, `store/`, `.git/` or `lib/external/packages/` from a
   workstation; they are runtime data/caches or installed on the host.
2. If dependencies changed, run `composer install` on the host.
3. Run pending migrations with `php util/bin/skeleton migrate:up`.
4. Clear compiled templates: `rm -rf tmp/twig/*`.
5. Check PHP/JS/Twig syntax as needed:
   `php -l <changed.php>`, `node --check <changed.js>`,
   `php util/bin/lint-templates`, `php lib/external/packages/bin/phpunit`.

## Shared-hosting notes

- `webroot/handler.php` is the single front controller; `.htaccess` rewrites
  everything to it while serving `robots.txt` and `.well-known/ai.{txt,json}`
  statically from disk and refusing known AI crawlers.
- The database user needs `SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER,
  DROP, INDEX, REFERENCES` on `topo.*`.
- Keep `environment=production`, `debug=false` in `config/environment.php`
  once live so errors are not displayed to visitors.
- HTTPS is assumed (password reset links and secure session cookies use it).
- `tmp/` and `store/` must not be web-readable through anything other than the
  application (the `.htaccess` routes all requests through `handler.php`).
- If PHP's `upload_max_filesize`/`post_max_size` are below the configured max
  upload size, raise them in the hosting panel.

## Testing

Unit tests are database-free:

```bash
php lib/external/packages/bin/phpunit
php util/bin/lint-templates
```

Database-backed integration checks (migrations, data copy, upload pipeline)
are verified on the shared host with the real/temporary database rows; they
are not part of the default PHPUnit suite. The NAS scan and actual NAS upload
require the NAS credentials in `config/environment.php`; invalid or missing
credentials answer a clear configuration error without writing anything.
