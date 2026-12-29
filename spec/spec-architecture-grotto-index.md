# Spec: Grottocenter / Topo Index

- **Purpose**: architecture
- **Slug**: grotto-index
- **Created**: 2026-12-29
- **Last updated**: 2026-12-29
- **Status**: approved for implementation by the next agent
- **Project root**: `/web/roanbuysse/buysse.io/topo` on `ssh.ethera.be`
- **New database**: MySQL user `topo`, database `topo` on `mysql.ethera.be`. Credentials go in gitignored `config/environment.php`, never in this spec, migrations or VCS.

## 1. Goal and scope

Build a new, private grotto/topo index as a standalone Tigron Skeleton 4 PHP 8 application. It replaces the topo area of `../tools` with its own domain, admin and public front, and adopts the admin/map foundation of `../sgraffitobelgium`.

Explicit scope decisions:

- **No API application and no IIIF application.** Do not create `app/api`, `app/iiif`, `skeleton-application-api` endpoints, Swagger/OpenAPI, API keys, IIIF image/presentation services, GD derivatives or `Iiif_*` helpers. The only data endpoints are the map's own JSON actions and file streaming actions.
- **Admin based on `../sgraffitobelgium`.** Two Skeleton applications only: `app/admin` (base URI `/admin`) and `app/front` (base URI `/`). Bootstrap, CSRF event hooks, session/login handling, pager + `List_Filter` + `Validation`, Tabler/Bootstrap 5 layout, dark mode and PHPUnit 11 setup follow `sgraffitobelgium`, adapted to the smaller data model.
- **Public front has basic password authentication.** One shared passphrase, not per-user accounts. Every front page except `/login` requires an authenticated session. No self-registration, no user profiles on the front.
- **Terrain map.** Upgrade `sgraffitobelgium`'s MapLibre/Leaflet map with real hillshading, contours and optional 3D terrain from an open DEM, plus a topographic raster fallback.
- **Simpler data model.** Adopt the 8 `topo_*` tables from `../tools` plus a minimal `user` table, instead of `sgraffitobelgium`'s 17-domain-object schema (no country/province/actor/style/theme/condition/placement/building/sgraffito/object_picture taxonomy). A few logical extensions are defined in section 3.
- **Full feature parity with the tools topo subsystem.** Everything the tools topo area can do today must exist here: Grottocenter import, Synology NAS fetch/index, matcher and suggestions, review queue, cave form with trilingual descriptions and named rigging lists, multi-cave file links, refusals, favorites, traversées, duplicates/cleanup CLIs, file streaming and lightbox, and the agent enrichment / quality flows.
- **Validated-only by default.** Only `topo_cave.validated = 1` is visible on the front and on the main admin overview. Unvalidated caves are handled on a dedicated, triage-optimised admin page.
- **New upload flow.** Upload files through the admin (and a CLI) and have the server write them into the correct NAS folder, then index and link them.

### Reference repositories

Read the real code before implementing any pattern listed here:

- `../sgraffitobelgium`: `lib/base/Bootstrap.php`, `app/admin/event/{Module,Rewrite,Application}.php`, `app/admin/module/Login.php`, `app/admin/module/Building.php`, `app/admin/template/_default/*`, `app/admin/media/javascript/base.js`, `lib/base/{Csrf,List/Filter,Validation}.php`, `app/front/media/javascript/{map,map-style,base}.js`, `app/front/template/map*.twig`, `phpunit.xml`, `DEPLOY.md`, `util/bin/{skeleton,user,lint-templates}`.
- `../tools`: all `migration/*topo*`, `lib/model/Topo/*`, `lib/component/Topo/*`, `lib/component/Html/Sanitizer.php`, `app/front/module/Topos*`, `app/front/template/topos*`, `app/front/media/js/base.js`, `spec/spec-process-topos-flow.md`, `spec/spec-infrastructure-anti-indexing.md`, `doc/flow/topos-*.md`, `util/bin/topos_*`.

## 2. Technology stack and environment

- PHP 8, **latest Tigron Skeleton packages** (REQ-T05), Composer with `"vendor-dir": "lib/external/packages"` and asset-packagist for `npm-asset/*`.
- Frontend assets (self-hosted via Composer where possible): `npm-asset/bootstrap`, `npm-asset/jquery`, `npm-asset/select2`, `apalfrey/select2-bootstrap-5-theme`, `npm-asset/tabler--core` (includes HugeRTE), `npm-asset/leaflet ^1.9`, `npm-asset/maplibre-gl`, `leaflet-maplibre-gl`, `maplibre-contour`, `npm-asset/dropzone` (optional if upload uses native input + progress).
- MySQL/MariaDB via PDO (`mysqli://...`), Skeleton object traits, `\Skeleton\Pager\Web\Pager` with `@skeleton-pager/bootstrap5-tabler`, `sticky_pager = true`, `jump_to = false`.
- Testing: PHPUnit 11 (`phpunit.xml`, `tests/bootstrap.php`, DB-free unit tests), plus `php -l`, `node --check`, `php util/bin/lint-templates`.
- Deployment: shared hosting over SFTP at `ssh.ethera.be`, `/web/roanbuysse/buysse.io/topo`, served as `topo.buysse.io` (confirm hostname with owner before go-live). `webroot/handler.php` is the single front controller; `.htaccess` rewrites everything to `handler.php`, keeping static-serve rules above the catch-all.

### Database connection constraints (datasource fix)

The password was rotated on 2026-12-29 to an alphanumeric, DSN-safe value stored in gitignored `config/environment.php`. `parse_url('mysqli://topo:...@mysql.ethera.be/topo')` now resolves `host=mysql.ethera.be`, `user=topo`, `path=/topo` cleanly. The remaining constraint is host-based:

- **ProxySQL host restriction (observed from this workstation).** Connecting as `topo` from this IP still fails with `ProxySQL Error: Access denied for user 'topo'@'<ip>' (using password: YES)`, even with no database selected. The hosting panel's "Edit database" dialog for `topo` has **External connections unchecked**, which is why ProxySQL only allows connections from the shared web host. Comparing the other project configs from the same IP confirms this is a per-user host restriction: `roanbuysse` (`tools`) and `gsredan` (`newgsredan`) connect fine, while `sgrafitto`, `jongeren` and `topo` are denied. `topo.buysse.io` already resolves to the shared host, so PHP running there should be allowed.
- **Owner choice**: either tick **External connections** in the hosting DB panel and Save (so migrations, the data copy and CLI scripts can be run from the workstation), or keep it off for tighter security and run all DB-touching commands on the shared host (`ssh.ethera.be`). Confirm full privileges (`SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES`) on `topo.*`. All sibling configs use the same `mysql.ethera.be` host and `mysqli://user:pass@mysql.ethera.be/<db>` format.
- **DSN rule to preserve**: `Skeleton\Database\Driver\Mysqli\Proxy::connect()` calls `parse_url($this->dsn)` and passes `$settings['pass']` straight to `mysqli` without `urldecode()`, so `#`, `?` and `/` must never appear in a database password (`@`, `:`, `%`, `*`, `!`, `+`, `&`, `=` are fine because PHP uses the **last** `@` before the host). The sibling configs follow the same rule; percent-encoding `#` as `%23` does not work because Skeleton does not decode it.

**Recommended fix**: rotate the `topo` DB user password to one containing only DSN-safe characters (alphanumerics plus `- _ . * ! % + = & : @`, no `#`, `?` or `/`), then put the raw DSN in gitignored `config/environment.php`:

```php
'database' => 'mysqli://topo:<new-password>@mysql.ethera.be/topo',
```

**Fallback if rotation is impossible**: keep the existing password in a separate gitignored key `database_password` and add a small local override of `Skeleton\Database\Driver\Mysqli\Proxy::connect()` under `lib/base/Skeleton/Database/Driver/Mysqli/Proxy.php` that reads the password from that key and constructs `\Mysqli` with explicit host/user/pass/db parameters. Do not edit `lib/external/packages`. Any custom CLI script (such as the tools-to-topo data copier) should likewise pass explicit parameters or rely on a DSN without `#`/`?`/`/`.

All credentials live in gitignored `config/environment.php`. Ship `config/environment.php.dist` with placeholders only.

## 3. Data model

The schema is the 8 consolidated `topo_*` tables from `../tools`, copied verbatim in structure so data imports cleanly, plus four logical extensions and the sgraffitobelgium `user` table. All tables use `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci` and Skeleton magic columns `id`, `uuid`, `created`, `updated` (nullable), `archived` (nullable). Soft delete everywhere; never hard-delete archived rows as part of normal operation.

### 3.1 Tables

**`topo_cave`** (catalogue):

| Column | Type | Notes |
|---|---|---|
| `grottocenter_id` | `INT(11) UNSIGNED NULL UNIQUE` | Grottocenter entrance id, upsert key |
| `name` | `VARCHAR(255) NOT NULL` | Indexed |
| `location` | `VARCHAR(255) NOT NULL DEFAULT ''` | Commune / city |
| `country` | `VARCHAR(100) NOT NULL DEFAULT ''` | Stored as-is, e.g. `BE - België` |
| `province` | `VARCHAR(100) NULL` | **Extension**; used for NAS upload folder resolution, optional |
| `latitude`, `longitude` | `DECIMAL(10,6) NULL` | Entrance coordinates |
| `elevation_m` | `INT(11) NULL` | **Extension**; entrance elevation for terrain map / display |
| `depth_m`, `length_m` | `INT(11) NULL` | Signed, because Grottocenter uses `-1` for unknown |
| `data_quality` | `INT(11) NULL` | Grottocenter data quality |
| `grottocenter_url` | `VARCHAR(255) NULL` | |
| `description`, `description_fr`, `description_nl` | `MEDIUMTEXT` / `TEXT NULL` | Sanitized HTML; EN is base, FR then NL fallback for display |
| `notes` | `MEDIUMTEXT NULL` | Internal only, sanitized HTML, never on public/share pages |
| `validated` | `TINYINT(1) UNSIGNED NOT NULL DEFAULT 0` | Primary visibility gate (REQ-V01) |
| `validated_by` | `INT(11) UNSIGNED NULL` | **Extension**; FK to `user.id`, who approved |
| `validated_at` | `DATETIME NULL` | **Extension**; when approved |

**`topo_file`** (metadata only; binaries stay on NAS): `relative_path VARCHAR(255) NOT NULL UNIQUE` (stable identity), `topo_cave_id INT UNSIGNED NULL FK -> topo_cave.id`, `filename VARCHAR(255) NOT NULL` (curated display name, DB-only), `mime_type VARCHAR(100) NOT NULL DEFAULT 'application/octet-stream'`, `size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0`, `sha256 CHAR(64) NULL` (indexed), `nas_modified DATETIME NULL`, `favorite TINYINT(1) UNSIGNED NOT NULL DEFAULT 0`, plus **extensions** `source VARCHAR(16) NOT NULL DEFAULT 'nas'` (`nas` or `upload`, indexed) and `uploaded_by INT UNSIGNED NULL FK -> user.id`.

**`topo_file_cave`**: manual additional (file, cave) links, `unique (topo_file_id, topo_cave_id)`, both FKs; scanner and matcher never write here.

**`topo_link_archive`**: refused (file, cave) pairs, `unique (topo_file_id, topo_cave_id)`, both FKs; hard-deleted on Restore.

**`topo_rigging_list`**: `topo_cave_id` FK, `name VARCHAR(255) NOT NULL DEFAULT ''`, `name_fr`, `name_nl`, `unique (topo_cave_id, name)`. Named, non-versioned, always editable.

**`topo_rigging_item`**: `topo_rigging_list_id` FK, `sort_order`, `section`/`section_fr`/`section_nl`, `title`/`title_fr`/`title_nl`, `rope_length`, `material`/`material_fr`/`material_nl`, `note`/`note_fr`/`note_nl`. No `height_m` (dropped in tools migration `20261116_000001`).

**`topo_traversee`**: unordered cave pairs `cave_a_id < cave_b_id`, `unique (cave_a_id, cave_b_id)`, both FKs.

**`user`** (from `sgraffitobelgium`, simplified): `email` unique, `password` (hashed), `firstname`, `lastname`, `admin`, `reset_token`, `reset_expires`, magic columns. Only used for `/admin` accounts. The public front does **not** use this table.

### 3.2 Deliberate simplifications and decisions

- The tools "visible catalogue" rule (`length_m >= 20 OR data_quality > 35 OR active file`) is **replaced** by `validated = 1` as the front and main-admin visibility gate. It may be reused as a "likely interesting" priority hint on the unvalidated triage page only.
- No `language` table or `po/` UI translations: UI text is English, matching `../tools` topos and the global language rule. Trilingual content columns (EN/FR/NL) stay, with display fallback NL > FR > EN for description/rigging as in tools.
- No `api_key`, `application_method`, `object_picture`, `file` usage for topos, or taxonomy tables. NAS binaries remain external; uploaded files use the same `topo_file` metadata table with `source = 'upload'`.
- Model class naming follows the Skeleton underscore-to-directory autoloader: `Topo_Cave` in `lib/model/Topo/Cave.php`, `Topo_Rigging_List` in `lib/model/Topo/Rigging/List.php`, etc. Keep the class names from tools so components port directly.

## 4. Data copy from tools

The existing `tools` database holds the real, curated dataset. Current counts (read-only check on 2026-12-29): `topo_cave` 10,408 rows (9,799 active, **237 validated**, all 237 with description), `topo_file` 7,289 rows (7,220 active, 363 linked, 6,857 unassigned), `topo_file_cave` 7, `topo_link_archive` 65, `topo_rigging_item` 234, `topo_rigging_list` 72, `topo_traversee` 7.

Requirements:

- **REQ-D01**: Run all migrations on the empty `topo` DB first, then copy data with `util/bin/topo_copy_from_tools.php` (`--dry-run` by default, `--execute` writes). The source DSN comes from a separate gitignored config key `source_database` or an explicit CLI flag, never hardcoded.
- **REQ-D02**: Copy all 8 `topo_*` tables in FK order (`topo_cave`, `topo_file`, `topo_file_cave`, `topo_link_archive`, `topo_rigging_list`, `topo_rigging_item`, `topo_traversee`), preserving primary keys, `uuid` (share tokens), `relative_path`, `sha256`, `filename` (curated display names), `favorite`, all description/rigging/notes columns, `validated`, and magic columns. Rebuild from GeoJSON/CSV exports is **not** acceptable: it loses years of curation.
- **REQ-D03**: The script is idempotent (upsert by id or skip existing) and prints per-table source/target counts plus a checksum-like summary of `uuid` and `sha256` presence. It must not touch the `tools` database.
- **REQ-D04**: After copying, set `db_version` in `topo` to the latest migration version so `util/bin/skeleton migrate:up` does not re-run schema creation on populated tables. Verify with `migrate:status`.
- **REQ-D05**: Populate the admin login with `php util/bin/user <email> <password> [admin]` (adapted from `sgraffitobelgium`), rather than copying all `tools` users. Set the front shared password with `php util/bin/front-password <password>` (REQ-A02).

## 5. Applications, auth and permissions

### 5.1 Two applications

| App | Base URI | Access | Basis |
|---|---|---|---|
| `app/admin` | `/admin` | `user` login with `admin = 1`, CSRF on all POSTs | `sgraffitobelgium/app/admin` |
| `app/front` | `/` | Shared front password, CSRF on all POSTs | `sgraffitobelgium` layout + custom gate |

Delete or never create `app/api`, `app/iiif`, `lib/base/Iiif/*`, `app/admin/module/Api/*`, `app/admin/module/Export.php`, `lib/base/Catalogue/Export.php` and `skeleton-application-api`.

### 5.2 Basic front password authentication

- **REQ-A01**: One shared passphrase stored as a bcrypt/argon2 hash in gitignored `config/environment.php` under `front_password_hash` (never plaintext in code, logs or CLI arguments). Generate it with `php util/bin/front-password <password>` which writes the hash to the gitignored file.
- **REQ-A02**: `/login` (`App\Front\Module\Login`, `$login_required = false`) renders a minimal password form with CSRF token. POST verifies with `password_verify()`, rotates the session id via `session_regenerate_id(true)`, clears the CSRF token, sets `$_SESSION['front_authenticated'] = true`, and redirects to `redirect_uri` (prefix-checked `/`) or `/`. Wrong password returns a generic "Invalid password" message without user enumeration. `/login?action=logout` destroys the session.
- **REQ-A03**: `app/front/event/Module.php` checks `$module->is_login_required()` and redirects unauthenticated requests to `/login?redirect_uri=...`. All front modules except `Login` require login, including every JSON action, file stream, share page and map. Apply a simple session/IP throttle on failed attempts (e.g. 5 failures per 15 minutes) to blunt guessing.
- **REQ-A04**: CSRF is enforced on front POSTs too (`\Csrf::get_token()` / `validate()` from `sgraffitobelgium`, hidden field in `event/Rewrite.php`, `X-Csrf-Token` header in `base.js`).
- **REQ-A05**: Admin auth follows `sgraffitobelgium/app/admin/module/Login.php` and `lib/model/User.php`: email + password, `admin` flag, session rotation, action-based `forgot_password` / `reset_password` with hashed token and anti-enumeration. All admin modules set `$login_required = true`; CSRF event hooks are identical to `sgraffitobelgium`.

### 5.3 Anti-indexing

**REQ-A06**: Because cave entrance coordinates are sensitive and this is a private tool, implement all four redundant layers from `../tools/spec/spec-infrastructure-anti-indexing.md`:

1. Gitignored robots.txt served statically (`User-agent: * / Disallow: /` plus known AI/SEO bot groups; no sitemap).
2. `.htaccess`: serve `robots.txt` and `.well-known/ai.{txt,json}` above the `handler.php` catch-all, 404 `sitemap.*` and other `.well-known`, 403 AI crawlers, disable `-Indexes`, set `X-Robots-Tag` and `TDM-Reservation`.
3. `\Robots::deny()` in `Bootstrap::boot()` for PHP-level `X-Robots-Tag` on pages, JSON echo-then-exit actions, streamed files, redirects and 404s; inert on CLI.
4. `<meta name="robots" content="noindex, nofollow, noarchive, nosnippet, noimageindex, notranslate, noai, noimageai">` in both layout heads.

Every JSON, CSV and file stream echoes and calls `exit` immediately; `$this->template = false` is not a substitute (the property is `?string`, so `false` coerces to `""`).

## 6. Validated-only visibility and unvalidated triage

This is the main behavioural difference from `../tools`.

- **REQ-V01**: Public front (list, detail, share, map markers, `?action=map_caves`, `?action=suggest`, `?action=file`, lightbox) applies `topo_cave.archived IS NULL AND topo_cave.validated = 1` unconditionally. There is no toggle to show unvalidated caves on the front.
- **REQ-V02**: Main admin cave overview (`/admin/cave` and `/admin`) also defaults to `validated = 1`. It links prominently to the unvalidated triage page with a live count.
- **REQ-V03**: Dedicated triage page `/admin/unvalidated` (module `App\Admin\Module\Unvalidated`, template `unvalidated.twig`) lists `archived IS NULL AND validated = 0` caves, ordered by a sensible priority (has files, `length_m >= 20`, `data_quality > 35`, then `name`), with a pager. It must make handling ~9,500 unvalidated caves as easy as possible:
  - Compact table: id, name, location, country, depth, length, data quality, active file count, Grottocenter link, quick actions.
  - Filters: free-text name/location, country, `has_files=yes|no`, `likely_interesting=yes|no` (the old visible rule), `data_quality_min`.
  - Per-row **Approve** button (`POST ?action=approve`, sets `validated = 1`, `validated_by`, `validated_at`, sticky confirmation, stays on page or advances to next row), **Approve & edit** (approve then open `/admin/cave/edit`), **Archive** (soft), and **Edit** (full cave form for unvalidated cave via direct URL).
  - Keyboard shortcuts (`a` approve next, `e` edit, `x` archive) and a bulk "Approve all matching current filter" action with an explicit count confirmation. All POSTs CSRF-protected and `return_to`-checked.
  - Never destroys data; archiving is soft and reversible from the cave edit page.
- **REQ-V04**: Share page (`/share?uuid=...`) answers a bare 404 (echo-then-exit, `X-Robots-Tag`) for unknown, archived or unvalidated caves, never a redirect to `/login`.
- **REQ-V05**: `topo_cave.validated` can also be toggled from the full cave edit form and the admin cave list (setting presence semantics as in tools `?action=validated_toggle`), but the triage page is the primary workflow.

## 7. Visual identity (cave-like styling)

The app should read immediately as a caving / cave-survey index, not as a generic Tabler dashboard or a heritage sgraffiti site.

- **REQ-S01**: Replace `sgraffitobelgium`'s parchment/ink/gold heritage palette in `base.css` (both admin and front) with a **limestone and cave-lamp palette**: deep slate/limestone greys, cool stone surfaces, warm amber/lantern accent for actions and active states, muted moss/ochre for tags and badges, high-contrast text. Keep the layout, spacing and component structure of Tabler so forms and pagers stay familiar; only the theme tokens and decorative accents change.
- **REQ-S02**: Add a subtle **cave motif** in the header/login/card accents: a restrained cave-arch or stalactite silhouette / topographic contour-line pattern as CSS/SVG background (local asset, no external requests), plus caving-appropriate Tabler icons (`ti-map`, `ti-mountain`, `ti-compass`, `ti-file-description`, `ti-star`). Keep it quiet so data tables, coordinates and maps stay readable.
- **REQ-S03**: Both light ("daylight at the entrance") and dark ("underground") themes remain fully implemented with `data-bs-theme`, `themechange` event and inline bootstrap before CSS paint (from `../tools`). Dark mode is the natural default for cave work; map hillshade, contours and chart/editor colours must match the active theme (REQ-M05). Headings use a clean geometric font available locally, no external font CDN.
- **REQ-S04: Select2 everywhere.** Every `<select>` in both `app/admin` and `app/front` is enhanced with Select2 (`bootstrap-5` theme). There are no bare native `<select>` elements left in the rendered UI, in any template, filter bar, switcher, per-row picker, form, modal, offcanvas drawer or map control. Only non-`<select>` inputs (file inputs, checkboxes, radio groups, text inputs) stay native, styled to match the theme. Concretely:
  - `base.js` in both apps initialises `select.form-select` (and any other `<select>`) automatically on page load and after dynamically inserted rows; `width: '100%'`, `allowClear` on optional filters, `minimumResultsForSearch: 5` for local lists, `dropdownParent` set for modals/offcanvas so dropdowns are not clipped, `theme: 'bootstrap-5'`.
  - Large catalogues (caves, communes, unassigned file pickers, cave form pickers, map suggest, uploads) always use `data-ajax` backed by a suggest endpoint capped at 50 results, with `minimumInputLength: 2` unless `data-tags` is set, and a server-rendered selected `<option>` for prefill. Never render thousands of `<option>`s into the DOM.
  - `data-keep-params` switchers keep the other query parameters on change; `data-no-submit` keeps a per-row picker choice from submitting its enclosing form; both are wired through jQuery in `base.js`. Never use inline `onchange` handlers because Select2 wraps the element. Bind Select2-wrapped controls with `on('input change')`, not a native `change` listener.
  - Form array names (`assignments[<file_id>]`, `rigging[<i>][...]`, etc.) must still post the underlying `<select>` value cleanly with Select2 active.
  - Dark mode: `select2-bootstrap-5-theme` surfaces (dropdown, search field, selection, results, highlight) must be re-skinned in both `base.css` files with `[data-bs-theme="dark"]` overrides so they stay legible after `themechange`.

## 8. Terrain map

### 8.1 Baseline from sgraffitobelgium

Reuse `sgraffitobelgium`'s map architecture, adapted to validated caves:

- `leaflet.js` 1.9.4 + `maplibre-gl.js` + `leaflet-maplibre-gl.js` + self-hosted `map-style.js` (light/dark styles derived from OpenFreeMap Positron) + `map.js` + `map.css`, loaded from `app/front/media/`.
- Attributions: OpenFreeMap, OpenMapTiles, OpenStreetMap contributors, and terrain source credits (REQ-M06).
- Custom greedy clustering below zoom 16 (56 px threshold), `divIcon` cave pins with file-count badges, popups or detail panel, scale control, `themechange` re-style, WebGL detection with raster fallback, `map.invalidateSize()` on resize, cache-busted asset query strings.
- Front map pages: `/map` (standard layout with filters) and `/map/full` (edge-to-edge stage with offcanvas filters and detail panel), plus a small entrance map on cave detail and cave form (from tools).
- Data endpoints (front, login-gated, validated-only, JSON echo-then-exit):
  - `/map/data`: all validated caves with coordinates (`id, uuid, name, location, country, province, latitude, longitude, elevation_m, depth_m, length_m, file_count, url, share_url`), cap/precompute file counts in SQL, `Cache-Control: no-store`.
  - `/map/caves?lat=&lng=&radius=&with_topos=&name=`: bounding-box SQL + haversine, radius whitelist `2,5,10,25,50,100` km (default 2 km as in tools), max 400 rows, nearest first, validated-only.
  - `/map/suggest?field=name|location&q=`: select2 suggestions from validated caves only, up to 50 rows, with `lat`/`lng` for centring.
  - `/map/commune_focus?location=`: average coordinates of validated coordinate-bearing caves of a commune.
- Tools map interactions to keep: geolocation with high accuracy first, coarse fallback and `±N m` accuracy circle, Belgium centre fallback `(50.64, 4.67)`, radius select, "With topos" filter, cave-name select2, commune focus with violet marker, "My position" button, green cave markers with popups/links to cave detail, keyboard Escape/Arrow navigation in the detail panel.

### 8.2 Terrain upgrade ("decent terrain map")

**REQ-M01**: Add an open `raster-dem` source to both light and dark MapLibre styles using Mapterhorn (`https://tiles.mapterhorn.com/tilejson.json`, Terrarium encoding, open CORS, no API key, 30 m Copernicus GLO-30 with finer regional models). Use the same single DEM for three visible effects:

1. **Hillshade** layer below road/label layers, theme-aware `hillshade-exaggeration` (~0.5) and shadow/highlight colours (light: warm brown shadows, off-white highlights; dark: deep blue-green shadows, soft highlights), so relief reads clearly at regional and cave-approach zooms.
2. **Contour lines** generated client-side from the same DEM via `maplibre-contour` (`DemSource` with `encoding: 'terrarium'`, `setupMaplibre(maplibregl)`), with zoom-dependent thresholds (for example z11: 100 m, z13: 50 m, z15: 20 m or 25 m), subtle line colour and width, below labels. Register the contour protocol before adding the layer.
3. **Optional 3D terrain** via `map.setTerrain({ source: 'dem', exaggeration: 1.2 })`, toggled from a map toolbar button (default on when WebGL is supported, or off if performance dictates; expose the toggle either way).

**REQ-M02**: Keep the OpenFreeMap Positron vector basemap for roads, landuse and labels, with hillshade and contours layered beneath them so names stay legible.

**REQ-M03**: Raster fallback when WebGL/MapLibre is unsupported: Leaflet `L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png', { maxZoom: 17 })` (topographic OSM + SRTM contours/hillshade, proper OSM/SRTM attribution, browser-only use respecting OpenTopoMap's tile usage policy: no bulk downloading or heavy automated traffic), with OSM standard tiles as a second fallback. Add a small map-layer selector (Terrain vector / Topographic raster / Street raster) so users can switch if one provider is slow.

**REQ-M04**: Show `elevation_m` (when known) in cave popups, detail panel and cave detail page, with source note. Elevation backfill from the DEM or Grottocenter is optional in phase 1; the column and display are required.

**REQ-M05**: Keep dark mode working: hillshade colours, contour colour and raster fallback all adapt on `themechange`, and 3D terrain/sky settings do not leave unreadable labels after a theme flip.

**REQ-M06**: Include visible attribution links for OpenFreeMap, Mapterhorn, OpenStreetMap contributors and OpenTopoMap (when raster fallback is active), and document the tile sources in `README.md`. No paid or API-key-gated services.

## 9. Feature parity with tools topo

Every feature below must be implemented, ported from `../tools` (`app/front/module/Topos*`, `lib/model/Topo/*`, `lib/component/Topo/*`, `util/bin/topos_*`), with URLs moved to `/admin/...` and `/...` as appropriate and validated-only gating applied where specified.

### 9.1 Components and CLIs

- **REQ-P01**: `Topo_Nas` factory (`filestation` / `webdav` transports), `Topo_Nas_Client` interface (`login`, `logout`, `list_folder`, `fetch_to_file`, `get_folder_path`, plus new upload methods from section 10), `Topo_Filestation_Client`, `Topo_Webdav_Client`, `Topo_Transfer_Guard`, `Topo_Transfer_Timeout`. Config keys in gitignored `config/environment.php` under `nas`: `transport`, `base_url`, `webdav_base_url`, `account`, `password`, `folder_path`. FileStation uses `share_alias()` to strip `/volumeN/`, `SYNO.API.Auth`, `SYNO.FileStation.List` v2 (`size`, `mtime`), `SYNO.FileStation.Download` v2 streamed to a temp file with curl low-speed/guard checks. WebDAV uses `PROPFIND` Depth 0/1 and HTTPS GET.
- **REQ-P02**: `Topo_Scanner` incremental scan: recursive `list_folder`, `relative_path`, ignore `.zip` before download/visit, `is_retired_spare()` (archived + matching size/mtime + hash + active twin), skip unchanged (path + size + `nas_modified`), download with `guard(120, 900)`, `hash_file('sha256')`, `finfo` MIME, reset `filename` to `basename()` only on re-hash, `match_file()` only on NULL links, end-of-run archive sweep for unvisited paths (never delete). `rematch()` in 200-id chunks. `set_progress_callback()` for CLI progress.
- **REQ-P03**: `util/bin/topos_scan.php` (`--quiet`, live terminal progress line, all stats, `set_time_limit(0)`). No web scan button (REQ-202 parity). `util/bin/topos_import.php` (`--execute`, `--dir=`). `util/bin/topos_dedupe_caves.php`, `util/bin/topos_detach_foreign_links.php`, `util/bin/topos_unlink_duplicates.php` (`--execute`, `--spares`, `--no-archive`, `--undo=`, `--revert=` with simulated-state planning and guarded inverse SQL), `util/bin/topos_autolink_traversee.php`. All write scripts dry-run by default.
- **REQ-P04**: `Topo_Match` (normalization, `COUNTRY_FOLDERS`, `NOISE_WORDS`, `PLACEHOLDER_NAMES`, exact > containment >= 5 chars both sides > unique stem run >= 8 anchored by a meaningful token, 4-char bucket, ambiguous names excluded), `Topo_Suggest` (scoring signals, confidence high >= 55 / medium >= 20 / low, 2000 candidate cap, 20 results, floor 12). `Topo_Link_Archive` refusals shared by scan, rematch and suggestions.
- **REQ-P05**: `Html_Sanitizer` allowlist sanitization at save time for `description`, `description_fr`, `description_nl` and `notes`; `plain_to_html()` for legacy plain text; render `|raw` only after sanitization.
- **REQ-P06**: `Pager_Sticky`, `base.js` Select2 initialisation for every select (REQ-S04), `data-ajax`, `data-no-submit`, `data-keep-params`, `data-tags`, `themechange` dark mode (same mechanics as `../tools`).

### 9.2 Grottocenter import

- **REQ-P07**: `Topo_Grottocenter_Import::run($geojson_path, $csv_path)`: GeoJSON is master (upsert by `grottocenter_id` parsed from `grottocenterUrl`, coordinates `[longitude, latitude]`), CSV supplements matched by `(name, location)` then normalized fallbacks, ambiguous names skipped. Incoming values **never overwrite** an already stored value; archived caves are untouched; unchanged cave is not saved (no `updated` bump). Web upload form in `/admin/import` (`geojson_file`, `csv_file`) plus `util/bin/topos_import.php`.

### 9.3 Admin and front pages

- **REQ-P08**: Admin cave list and form (from tools `settings/caves.twig` and `cave_form.twig`): pager with search/validated/traversée/has-files filters, live validated checkbox, archive/restore, trilingual HugeRTE editors, draggable/clickable Leaflet entrance map with "Set this point" geolocation (> 100 m confirmation) and separate coordinate inputs, traversée picker, file linking, suggested files, archived links, notes.
- **REQ-P09**: Named, non-versioned rigging lists (unique name per cave, always editable, optional "start as a copy", `rigging[<i>][...]` posting with FR/NL toggles, `rigging_renumber()`, soft-archive list deletion), read-only on detail/share pages.
- **REQ-P10**: Unassigned files review queue (`/admin/unassigned`): pager over `archived IS NULL AND topo_cave_id IS NULL`, country folder filter with counts anchored on root folder, per-row select2 `assignments[<file_id>]` backed by `?action=suggest_caves` (never render full catalogue as options), `data-no-submit`, Apply assignments, `COUNT(*)` for badge, `Topo_Link_Archive::remove()` on manual assign.
- **REQ-P11**: Cave detail page (`/cave` with `?action=detail&uuid=...` or `/cave/<uuid>`): sanitized description (NL > FR > EN), internal notes, rigging lists, favorite star (`?action=favorite_toggle`, set-not-toggle, AJAX JSON echo-then-exit, favorites first in file lists), files with lightbox (blob prefetch <= 50 MB, 2 concurrent, arrow keys, download fallback), per-file unlink, additional cave links (`topo_file_cave`), archived-links card (hide pairs whose file is archived), suggested files card with confidence badges, traversée card.
- **REQ-P12**: Share page (`/share?uuid=...`, public front behind front password): read-only name, badges, description, rigging lists, terrain entrance map, coordinate links, and streamed files (`?action=file&uuid=...&topo_file_id=...` with ownership check on primary **and additional** links, fixing the tools bug). Notes never shown. Unknown/archived/unvalidated uuid or foreign file id -> bare 404.
- **REQ-P13**: File streaming (`?action=file&topo_file_id=...`, optional `download=1`) from NAS via `fetch_to_file()` with stall-only guard, `Content-Type`, `Content-Length`, `Content-Disposition: inline|attachment; filename="<rawurlencode(filename)>"`, `X-Content-Type-Options: nosniff`, `Cache-Control: public, max-age=3600`, `readfile`, `@unlink`, `exit`. Never expose the full NAS path. `is_viewable()` allowlist (`image/*`, `application/pdf*`) controls the lightbox.
- **REQ-P14**: Traversée `topo_traversee`, unordered pairs with smaller id first, link/unlink actions, archiving a cave archives its traversée rows, overview `?traversee=yes|no` filter via precomputed id lists.
- **REQ-P15**: Agent flow docs `doc/flow/topos-cave-enrichment.md` and `doc/flow/topos-topo-quality.md` adapted from tools (paths, URLs, new `validated` gate; fix obsolete `height_m` and plain-text notes references), plus `doc/report/` structure.

## 10. New upload flow (NAS write)

The tools NAS account is read-only. This project adds a write-capable path so curated or newly found topos can be uploaded through the app and land in the right NAS folder.

### 10.1 NAS client extensions

- **REQ-U01**: Extend `Topo_Nas_Client` with `create_folder(string $remote_path): void` and `upload_file(string $local_path, string $remote_path): void` (plus optional `rename_file(string $from, string $to): void` for atomic publish). Implement in both clients:
  - FileStation: `SYNO.FileStation.CreateFolder` v2 (`method=create&folder_path=...&force_parent=true`, idempotent on existing folder), `SYNO.FileStation.Upload` v2 (`method=upload&path=<folder>&overwrite=false` with multipart file field), `SYNO.FileStation.Rename` v2 for publish. Share-alias paths only (`share_alias()`), HTTPS-only, same TLS restrictions as read client.
  - WebDAV: `MKCOL` recursively for parent folders (ignore 405 if exists), `PUT` for file upload, `MOVE` for publish, with HTTP basic auth.
- **REQ-U02**: `nas` config gains an optional `upload_account` / `upload_password` pair so read and write DSM accounts can differ; falls back to `account` / `password` when omitted. Never expose these to the browser or logs.

### 10.2 Folder resolution and naming

- **REQ-U03**: `Topo_Upload_Path` builds the destination from the selected cave: `<root>/<Country>/<Province>/<Cave display name>/<filename>`, mirroring `../tools/doc/flow/topos-topo-quality.md` (`<Country>/<Province>/<Cave>/`).
  - `<Country>` maps `topo_cave.country` (e.g. `BE - België`) through `Topo_Match::COUNTRY_FOLDERS` to the canonical NAS folder spelling (e.g. `Belgie`, `Frankrijk`, `Zwitserland`, `UK`). Unknown country -> configurable `nog te sorteren`.
  - `<Province>` uses `topo_cave.province` when set, otherwise falls back to `topo_cave.location` (commune), otherwise `nog te sorteren`.
  - `<Cave display name>` uses `topo_cave.name`.
  - Sanitize every segment: strip path separators (`/`, `\`), `..`, control characters and reserved characters; collapse whitespace; trim trailing dots/spaces; limit length to 120 chars; reject empty segments. Never allow `relative_path` traversal outside the configured root.
  - `<filename>` defaults to a safe original basename, or `<Cave display name> - <label> (<source>, <year>).<ext>` when label/source/year are supplied. If the target already exists on NAS (checked via `list_folder`), append ` (copy N)` before the extension rather than overwriting.
  - Verify the final `relative_path` starts with the configured root and contains no `..`.

### 10.3 Upload pipeline

- **REQ-U04**: Admin page `/admin/upload` (and an "Upload topo" button on the cave edit page): choose cave via select2 `?action=suggest_caves`, one or multiple files (native file input or Dropzone), optional label/source/year, optional "set as favorite", then a preview card showing the resolved destination path(s) before commit. POST is CSRF-protected.
- **REQ-U05**: Server-side validation before any NAS write: extension and MIME allowlist (`pdf`, `jpg`, `jpeg`, `png`, `webp`, `tif`, `tiff`, `gif`; reject `zip`, executables, HTML, SVG), max file size (100 MB per file, configurable), reject zero-byte files, `finfo` MIME check, `hash_file('sha256')`, sanitize filename. Keep the uploaded bytes in a temp file outside the webroot.
- **REQ-U06**: Publish atomically: create parent folder -> upload to `<final>.uploading` (or a temp name) -> rename to final name -> delete temp on failure. If a file with the same sha256 is already active for the same cave, report it as a duplicate and do not upload (offer to link the existing row instead).
- **REQ-U07**: After a successful write, create or update the `topo_file` row via `Topo_Scanner::index_file($relative_path)` (new method reusing `store()` logic): `relative_path`, `filename`, `mime_type`, `size_bytes`, `sha256`, `nas_modified`, `source = 'upload'`, `uploaded_by`, `topo_cave_id` = selected cave, `favorite` if requested. Then run `Topo_Match` only for unlinked files; an explicitly chosen cave always wins.
- **REQ-U08**: CLI `util/bin/topos_upload.php --cave=<id> --file=<path> [--label=...] [--source=...] [--year=...] [--favorite]` using the same path builder and pipeline, dry-run by default with `--execute`. Useful for agent-assisted imports.
- **REQ-U09**: On any failure, clean up temp local and remote files, leave `topo_file` untouched, return a sticky error with the reason; never leave a half-written file that the next scan would index.

## 11. Verification and documentation

- **REQ-T01**: PHPUnit 11 DB-free tests for `Csrf`, `Validation`, `Html_Sanitizer`, `Topo_Upload_Path` (sanitization and traversal rejection), `Topo_Match` normalization and `Topo_Suggest` scoring where feasible without DB. `phpunit.xml`, `tests/bootstrap.php`, run `php lib/external/packages/bin/phpunit`.
- **REQ-T02**: Checks before finishing any change: `php -l <changed.php>`, `php util/bin/lint-templates`, `node --check <changed.js>`, scoped PHPUnit test, `rm -rf tmp/twig/*` after template changes.
- **REQ-T03**: `DEPLOY.md` adapted from `sgraffitobelgium`: shared-hosting SFTP sync list (`app/`, `lib/`, `migration/`, `config/`, `composer.json`, `composer.lock`, `util/bin/`, `phpunit.xml`, `robots.txt`, `.htaccess`, `.well-known/`), never `tmp/`, `store/` or `.git`; first-time `composer install`, `config/environment.php`, migrations, data copy, `util/bin/user`, `util/bin/front-password`, NAS config.
- **REQ-T04**: `README.md` documenting architecture, routes, tile sources and attributions, CLI entry points, and backup/restore of the `topo` DB plus NAS originals. Keep `AGENTS.md` aligned with the final commands and structure.
- **REQ-T05**: Use the **most recent** compatible Skeleton packages (checked on Packagist 2026-12-29): `tigron/skeleton v4.0.0` (metapackage with `*` constraints, so `composer update` resolves current components), `skeleton-core v5.2.3`, `skeleton-application-web v2.1.0`, `skeleton-pager v3.0.26`, `skeleton-file v2.0.11`, `skeleton-file-picture v0.2.27`, `skeleton-i18n v4.1.9`, `skeleton-transaction v6.0.3`, `skeleton-console v3.0.0`, `skeleton-database v0.3.17`, `skeleton-object v1.2.16`, `skeleton-email v0.4.2`, `skeleton-migrate v0.1.27`, `skeleton-test v0.2.1`. Do **not** pin the older versions from `sgraffitobelgium/composer.lock` (`application-web v2.0.2`, `pager v3.0.21`, `transaction ^5`). In particular verify `skeleton-transaction` v6 API compatibility (major bump from ^5) before relying on `transaction_begin/commit/rollback`; run `composer update` (not `composer install` from an old lock file) when bootstrapping, commit the fresh `composer.lock`, and confirm PHP >= 8.2 on the host (`skeleton-transaction v6` requires it).

## 12. Acceptance criteria

- **AC-01**: Only `app/admin` and `app/front` exist. No API, no IIIF, no `skeleton-application-api` routes or OpenAPI spec.
- **AC-02**: Anonymous requests to any front page, JSON endpoint, share link or streamed file redirect to `/login`. Only a valid shared password grants access; `/login?action=logout` revokes it.
- **AC-03**: All 8 `topo_*` tables from tools are populated with the current dataset, preserving ids, `uuid`, `sha256`, `filename`, `favorite`, `validated`, descriptions, notes, rigging, link archive, file-cave and traversée links. Row counts match the source.
- **AC-04**: Exactly the 237 validated caves appear on the front list, map and share pages; an unvalidated cave (and its files, even by direct share `uuid`) is never visible there.
- **AC-05**: `/admin/unvalidated` lists unvalidated caves with working Approve, Approve & edit, Archive, bulk approve and keyboard shortcuts; approving moves the cave into the front and main admin overview immediately.
- **AC-06**: The terrain map shows hillshade and contour lines from Mapterhorn over the OpenFreeMap basemap, has a 3D terrain toggle, a topographic raster fallback, correct attribution, dark-mode support and working geolocation/radius/commune zoom.
- **AC-07**: Grottocenter GeoJSON + CSV import never overwrites stored values and does not duplicate caves.
- **AC-08**: `php util/bin/topos_scan.php --quiet` runs incrementally, ignores `.zip`, respects retired spares, archives vanished paths, computes sha256/MIME and matches unlinked files; a second run with no NAS changes reports zero created/updated.
- **AC-09**: `topos_unlink_duplicates.php`, `topos_detach_foreign_links.php`, `topos_dedupe_caves.php` and `topos_autolink_traversee.php` work against the copied data, dry-run by default.
- **AC-10**: Uploading a PDF or image via `/admin/upload` or `util/bin/topos_upload.php` writes the file into `<root>/<Country>/<Province>/<Cave>/` on the NAS with a safe unique name, creates a `topo_file` row with `source = 'upload'` linked to the chosen cave, and makes the file viewable on the cave detail and share pages. An invalid file type, path traversal or duplicate content is rejected without leaving stray files or rows.
- **AC-11**: All four anti-indexing layers are active; JSON actions and streamed files carry `X-Robots-Tag` and echo-then-exit without template pollution.
- **AC-12**: `composer install`, migrations, `migrate:status`, PHPUnit, `php -l`, `lint-templates` and `node --check` all pass on the deployed host.
- **AC-13**: The DSN in gitignored `config/environment.php` connects as `topo` from an allowed host (the shared web host, or external IPs if "External connections" is enabled), and both apps and all CLI scripts connect without `parse_url()` errors.
- **AC-14**: Admin and front use the cave-like limestone/lantern theme with a cave/topographic motif and working light/dark modes (REQ-S01..S03).
- **AC-15**: `composer.lock` resolves the most recent Skeleton packages listed in REQ-T05, with `skeleton-transaction` v6 verified against the code.
- **AC-16**: Every `<select>` in admin and front renders as Select2 with the bootstrap-5 theme, working `data-ajax` suggestions for large catalogues, `data-keep-params` / `data-no-submit` behaviour, correct dark-mode surfaces and no inline `onchange` handlers (REQ-S04).

## 13. Implementation order for the next agent

1. **Bootstrap**: copy `sgraffitobelgium`'s skeleton config, Bootstrap, admin event hooks, layouts, CSS/JS, `phpunit.xml`, `util/bin/*`, `.htaccess`, `DEPLOY.md`. Remove all API/IIIF/domain-specific files. Resolve the latest Skeleton packages with `composer update` (REQ-T05), including Select2 and its bootstrap-5 theme for both apps. Configure `config/environment.php` for DB `topo` after rotating the password to a DSN-safe one (section 2).
2. **Schema + data copy**: write migrations for section 3, run them on `topo`, write and run `topo_copy_from_tools.php`, align `db_version`, create admin user and front password hash, verify counts.
3. **Port core topo code**: models, components, `Html_Sanitizer`, CLI scripts from tools; adapt paths and apply validated-only gating in model queries.
4. **Admin app**: cave CRUD, `/admin/unvalidated` triage, rigging, unassigned queue, Grottocenter import, NAS status, cave-like theme + dark mode, CSRF.
5. **Front app**: password login gate, validated-only cave list/detail, share page, file streaming, lightbox, anti-indexing.
6. **Terrain map**: sgraffitobelgium map foundation + Mapterhorn DEM/hillshade/contours/3D + raster fallback + cave endpoints and UI.
7. **Upload flow**: NAS write methods, `Topo_Upload_Path`, admin upload page, `topos_upload.php` CLI, `Topo_Scanner::index_file()`.
8. **Docs and verification**: `README.md`, `DEPLOY.md`, adapted `doc/flow/*`, `AGENTS.md`, full AC-01..AC-16 check.

## 14. Assumptions and open points

**Owner actions before implementation starts:**

1. Decide on **External connections** for the `topo` database in the hosting panel (section 2): tick it to allow running migrations and the data copy from the workstation, or keep it off and run those commands on the shared host.
2. Confirm the `topo` user has full privileges on `topo.*` on the shared host (it is already allowed from the web host; it is denied from external IPs while "External connections" is off).

**Other assumptions:**

- Hostname `topo.buysse.io` and project path `/web/roanbuysse/buysse.io/topo` follow the sibling projects. Confirm before deploying DNS/Apache.
- Front authentication is a single shared passphrase for invited cavers. If per-user front accounts are wanted later, `User` already exists in the admin app and can be reused.
- NAS write access requires a DSM account with write permission on `/public/Topo's`; the `tools` NAS account is read-only. Decide whether to reuse an existing account or add `topo_upload` in gitignored config.
- UI language is English; trilingual cave content (EN/FR/NL) is preserved as in tools.
