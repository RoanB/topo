# Topo / grotto index

Private grotto and cave-survey index for `topo.buysse.io`, built on Tigron
Skeleton 4 (PHP 8.2+). It replaces the topo area of the old `tools` site with
its own admin and front applications.

- `AGENTS.md`: conventions for AI coding agents working in this repository.
- `spec/spec-architecture-grotto-index.md`: implementation specification, data
  model, requirements and acceptance criteria.
- `DEPLOY.md`: shared-hosting deployment and first-time setup.

## Architecture

Two Skeleton applications, no API and no IIIF:

| Application | Base URI | Authentication |
|---|---|---|
| `app/admin` | `/admin` | `user` table accounts with `admin = 1`; CSRF on all POSTs |
| `app/front` | `/` | one shared front password hash in `config/environment.php` (except public `/login` and `/share?uuid=...`); CSRF on all POSTs |

The public front only ever queries `topo_cave.archived IS NULL AND
topo_cave.validated = 1` (list, detail, share page, map data/markers, suggest
endpoints and file streaming). Unvalidated catalogue rows live on the
dedicated triage page `/admin/unvalidated`. Files stay on the Synology NAS;
the database stores metadata only. Uploads write new files into the NAS tree
and index them with `topo_file.source = 'upload'`; NAS binaries are never
modified by scan or rename operations.

### Data model

Eight consolidated `topo_*` tables plus `user`:

- `topo_cave`: catalogue (Grottocenter ids/url, coordinates, province,
  signed depth and development (`length_m`), data quality, trilingual
  descriptions, internal notes, `validated` + `validated_by`/`validated_at`;
  the legacy `elevation_m` column stays in the database but is no longer
  shown or editable)
- `topo_file`: NAS index (`relative_path` unique, `filename` display name,
  MIME, size, `sha256`, `nas_modified`, `favorite`, `source`/`uploaded_by`)
- `topo_file_cave`: manual additional `(file, cave)` links
- `topo_link_archive`: refused `(file, cave)` pairs (hard-deleted on restore)
- `topo_rigging_list` / `topo_rigging_item`: named, non-versioned rigging
  lists with EN/FR/NL fields and an `auto_generated` warning flag per list
- `topo_traversee`: unordered cave pairs, smaller id first

## Routes

### Front (`/`)

- `GET /login`, `POST /login`, `GET /login?action=logout` – shared password
  (bcrypt/argon2 hash, 5 failures per 15 minutes throttle, session rotation)
- `GET /` – dashboard with headline counts, recently updated caves and quick
  links into the catalogue and the fullscreen map
- `GET /cave` – validated cave list and filters, 100 rows per page
- `GET /cave/<uuid>` or `/cave?action=detail&uuid=<uuid>` – read-only cave
  detail (lightbox view/download, traversées, rigging, read-only additional
  cave links and archived links, entrance map and navigation links; no
  editing controls and internal notes are hidden from the front)
- `GET /share?uuid=<uuid>` – public read-only share page reachable without
  the shared password (validated only, notes hidden); `GET
  /share?action=file&uuid=<uuid>&topo_file_id=<id>` streams a file after
  ownership check on both primary and additional links; unknown, archived or
  unvalidated uuid/file -> bare 404
- `GET /cave?action=file&topo_file_id=<id>` – validated-file stream
- JSON endpoints (login-gated, validated only, echo-then-exit,
  `Cache-Control: no-store` where relevant): `/map/data`, `/map/caves`,
  `/map/suggest`, `/map/cave` (lazy description), `/map/commune_focus`,
  `/cave?action=suggest_caves`
- `GET /map`, `GET /map/full` – terrain map (standard and edge-to-edge); the
  full-map detail drawer includes navigation app buttons
- `GET /login` CSRF-protected POST actions on cave detail: `favorite_toggle`,
  `link_archive`, `link_restore`, `cave_link`, `cave_unlink`, `suggest_link`,
  `traversee_link`, `traversee_unlink`. Front editing is disabled for now;
  these actions answer 403 and the edit controls are removed from the front
  templates.

### Admin (`/admin`)

- `/login` (email + password), `?action=forgot_password`,
  `?action=reset_password`, `?action=logout`
- `/` dashboard with validated cave count, triage count and links
- `/cave` validated overview (defaults to `validated = 1`) with collapsible
  filters and dots row actions; `?action=new|edit|archive|restore|coordinates`
- `/unvalidated` triage queue ordered by files, length ≥ 20 m, name; filters,
  Approve, Approve & edit, Archive, Unarchive (shown archived rows), keyboard
  shortcuts `a`/`e`/`x`/`u`, similar name/commune hints and no bulk approve action
- `/unassigned` review queue with country-folder counts, select2 ajax cave
  assignment per row, Apply assignments
- `/import` Grottocenter GeoJSON/CSV upload import, NAS status, pure-database
  rematch (no web scan button)
- `/upload` upload topos for a cave with destination preview, file
  validation, duplicate detection, link-existing-row action
- Cave actions: `save`, `validated_toggle`, `favorite_toggle`, `link_archive`,
  `link_restore`, `cave_link`, `cave_unlink`, `suggest_link`, `traversee_link`,
  `traversee_unlink`, `rigging_save`, `rigging_new_list`,
  `rigging_delete_list`, `file`, `suggest_caves`

## Authentication and security

- Front passwords live in the `front_password` table and are managed from
  Admin → **Settings** (`/settings`) or added with
  `php util/bin/front-password <password> [description]` on the shared host.
  Multiple active passwords can coexist; each has a description and is stored
  hashed. The legacy `front_password_hash` in gitignored `config/environment.php`
  is only a fallback while the table has no active rows. The front gate redirects every
  other front route (including JSON and private cave file streams) to
  `/login?redirect_uri=...`. `/login` and `/share?uuid=...` (with its file
  stream) are public.
- Admin accounts are managed with `php util/bin/user <email> <password>
  [admin]`; password resets use a hashed two-hour token and PHP `mail()`.
- `.htaccess`, `robots.txt`, `.well-known/ai.{txt,json}`, `\Robots::deny()` in
  `Bootstrap::boot()` and the robots meta tag in all four layouts implement
  the four redundant anti-indexing layers. Every JSON/file stream echoes and
  calls `exit`.
- Uploads: allowed extensions `pdf, jpg, jpeg, png, webp, tif, tiff, gif`,
  finfo MIME cross-check, no zero-byte, 100 MB default per file
  (`nas.max_upload_bytes`), sanitized filename, temp file outside the
  webroot, atomic temp remote name + rename, cleanup on any failure, and
  duplicate `sha256` detection per cave with link-existing-row fallback.

## Terrain map

- Vector basemap: OpenFreeMap Positron (OpenMapTiles) via self-hosted
  `map-style.js` (light and dark), plus Mapterhorn `raster-dem`
  (`https://tiles.mapterhorn.com/tilejson.json`, Terrarium encoding) used for:
  - theme-aware hillshade below road/label layers
  - client-side contour lines via `maplibre-contour` (DemSource, thresholds
    zoom 11: 100 m / 500 m major, zoom 13: 50 m / 250 m, zoom 15: 20 m /
    100 m)
  - optional 3D terrain toggle (`map.setTerrain({source: 'dem', exaggeration:
    1.2})`, on by default when WebGL is available)
- Raster fallback / layer selector: OpenTopoMap topographic tiles
  (`https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png`, maxZoom 17) and
  OpenStreetMap standard tiles (`https://tile.openstreetmap.org/{z}/{x}/{y}.png`).
  Raster tiles are browser-only and dark mode filters them on `themechange`.
- Attributions shown in the UI and tile controls: OpenFreeMap, OpenMapTiles,
  OpenStreetMap contributors, Mapterhorn, and OpenTopoMap/SRTM when raster
  tiles are active.

## CLI entry points

All scripts live in `util/bin/`; DB scripts must run on the shared host (the
`topo` MySQL user is host-restricted). Write scripts are dry-run by default and
require `--execute`.

- `php util/bin/skeleton` – Skeleton console (`migrate:up`, `migrate:status`)
- `php util/bin/user <email> <password> [admin]` – create/update admin account
- `php util/bin/front-password <password> [description]` – add a front password row (shared host)
- `php util/bin/topo_copy_from_tools.php [--execute] [--source-database=DSN]`
  – idempotent copy of the 8 `topo_*` tables from the old `tools` database
- `php util/bin/topos_scan.php [--quiet]` – incremental NAS scan (ignores
  `.zip`, respects retired spares, hashes/MIME, matches unlinked files,
  archives vanished paths)
- `php util/bin/topos_import.php [--execute] [--dir=path]` – Grottocenter
  export import
- `php util/bin/topos_upload.php --cave=<id> --file=<path>
  [--label=...] [--source=...] [--year=...] [--favorite] [--execute]` – upload
  and index one topo via the same path builder/pipeline as the admin page
- `php util/bin/topos_dedupe_caves.php [--execute]` – soft-archive duplicate
  cave rows
- `php util/bin/topos_detach_foreign_links.php [--execute]` – detach and
  refuse foreign-country links
- `php util/bin/topos_unlink_duplicates.php [--execute] [--spares]
  [--no-archive] [--undo=path] [--revert=path]` – unlink/retire duplicate
  file copies with undo log
- `php util/bin/topos_autolink_traversee.php [--execute]` – link caves
  sharing a topo as traversées
- `php util/bin/lint-templates` – Twig parse check for admin and front
- `php util/bin/patch-vendor-migrations.php` – MySQL 8 compatibility patch
  for the skeleton-file migration (run automatically by Composer)

## Tests

PHPUnit 11, database-free unit tests:

```bash
php lib/external/packages/bin/phpunit
php util/bin/lint-templates
php -l path/to/changed.php
node --check path/to/changed.js
```

Covered: `Csrf`, `Validation`, `List_Filter`, `Html_Sanitizer`,
`Topo_Match` normalization/country helpers, `Topo_Suggest::score`,
`Topo_Upload_Path` sanitization/traversal rejection, `Topo_Upload`
validation allowlist/size checks.

## Backup and restore

- Database: dump the `topo` database from the shared host (for example
  `mysqldump --single-transaction topo > topo-$(date +%F).sql`). Restore with
  `mysql topo < topo-YYYY-MM-DD.sql`. Migrations are tracked in `db_version`.
- NAS originals: keep the Synology NAS `/public/Topo's` share backed up with
  DSM Hyper Backup or snapshots. The database only holds metadata and relative
  paths; uploaded files (`topo_file.source = 'upload'`) live in the same NAS
  tree (`<root>/<Country>/<Province>/<Cave>/<filename>`).
- Local runtime state: `config/environment.php` (secrets, not in git), `tmp/`
  caches and `store/` are not part of the application backup.

## License

Code in this repository is available under the MIT License; see `LICENSE`.
Bundled third-party assets (Bootstrap, Tabler, jQuery, Leaflet, MapLibre GL
JS, Select2, Dropzone, Inter font) keep their own licenses.
