# AGENTS.md

Guidance for AI coding agents working in a Tigron Skeleton project. This
complements `README.md` (which is for humans): it is the machine-readable
onboarding covering setup, commands, conventions, reusable feature patterns,
and what needs a human in the loop. The global instructions in
`~/.config/opencode/AGENTS.md` still apply.

Baseline coding standard:
[tigron/skeleton-coding-standard](https://github.com/tigron/skeleton-coding-standard)
(built on [PSR-12](https://www.php-fig.org/psr/psr-12/) / PSR-1). This file
summarises what an agent needs and adds personal conventions; follow the linked
standard for exhaustive examples.

Reference implementations on this host (one level up in the directory tree):
`../vvsjongeren` (canonical application layout and auth), `../tools` (common UI
and feature patterns, specs), `../newgsredan`, and `../sgraffitobelgium`
(migrations, PHPUnit 11 tests, Twig and JS conventions). When a pattern below
names a reference repo, read the actual code there before copying it.

## Working style

- Be direct. Explain the underlying idea, not just the surface fix. Say when a
  change only patches a symptom instead of the root cause. Concrete examples
  over abstractions, skip hedging filler.
- Prose over bullet points when it flows; lists only when structure helps.
- English for technical work. No em dashes or en dashes as sentence punctuation.
  Use concrete file paths when describing changes.
- If a convention here conflicts with the surrounding code in a file you are
  editing, match the existing code and flag the discrepancy rather than
  silently reformatting.

## Technology stack

- **Language**: PHP (PSR-12 base), JavaScript/jQuery, Twig templates
- **Framework**: skeleton (`tigron/skeleton-*`, loosely coupled Composer packages)
- **Database**: MySQL/MariaDB via PDO; skeleton object layer for models
- **Package manager**: Composer (often configured with `vendor-dir` at
  `lib/external/packages`; check `composer.json`)
- **Testing**: skeleton-test or PHPUnit 11 (`tests/`)
- **Validation**: PHP Insights (coding standard)
- **Environment**: Manjaro Linux, VS Code over Remote SSH, Claude Code CLI

## Environment setup

```bash
composer create-project tigron/skeleton   # new project
composer update                           # install/update dependencies
# create config/environment.php with at least the database DSN (see Security)
util/bin/skeleton migrate:up              # apply database migrations
```

Point the web server's document root at `webroot/`; all requests route through
`webroot/handler.php`. Keep the `document_root` and `vendor-dir` of a concrete
project in sync with its `composer.json` and deployment procedure.

## Commands

Prefer file- or class-scoped commands for fast feedback. Run the full suite only
when explicitly asked. Check `util/bin/` and `composer.json` for the project's
actual entry points before choosing a command.

```bash
# Scoped (preferred)
util/bin/skeleton test:run My_Test_Class          # one test class
util/bin/skeleton test:run My_Test_A,My_Test_B    # a list
util/bin/skeleton test:intense My_Test_Class      # run a class 10x
vendor/bin/phpinsights analyse lib/model/Some_Class.php   # lint one path
php -l path/to/changed.php
php lib/external/packages/bin/phpunit             # PHPUnit 11 layout
php util/bin/lint-templates                       # Twig lint, where present
node --check path/to/changed.js

# Full suite (only when requested)
util/bin/skeleton test:all
vendor/bin/phpinsights                            # validate whole project
```

After template changes, clear the compiled Twig cache with `rm -rf tmp/twig/*`.

## Project structure

skeleton is intentionally minimal: it suggests structure without enforcing
much. "If you need it twice, make it a package."

```
project/
├── app/                  one subdirectory per application (matched by host/URI)
│   └── admin/            example app: config/, event/, module/, template/
├── config/               global config, loaded alphabetically
│   └── environment.php    DSN + secrets; loaded last; keep OUT of VCS
├── lib/                  application classes (autoloader paths below)
│   ├── base/  component/  model/
├── migration/            database migrations
├── util/                 CLI tooling (util/bin/skeleton ...)
└── webroot/handler.php   single front controller
```

Autoloader include paths are typically `lib/model/`, `lib/base/`,
`lib/component/`. The skeleton autoloader maps underscores to directories, so
the file must live in a matching subdirectory: `Customer_Project` loads from
`lib/model/Customer/Project.php` and `Bank_Account` from
`lib/model/Bank/Account.php` (one class per file). A class and a subdirectory
can share a name, for example `Finance_Rule` in `lib/model/Finance/Rule.php`
beside `lib/model/Finance/Rule/Field.php`, matching the same pattern used for
modules.

Controllers live in `App\<App>\Module` and extend
`Skeleton\Application\Web\Module`; routes live in `app/<app>/config/routes.php`.
Application event hooks live in `\App\{APP_NAME}\Event\{Context}`, extending
`\Skeleton\Core\Application\Event\{Context}`. Start from `app/admin` (or
`app/front` where that is the app) as a reference. Shared helpers live in
`lib/base/` and are loaded through the Skeleton bootstrap. Do not add loose
files to the project root. `store/` and `tmp/` are runtime directories and are
not committed.

## Code conventions

Full detail and examples: the
[skeleton-coding-standard](https://github.com/tigron/skeleton-coding-standard).
The rules below are the ones agents most need, plus personal deltas.

### Highest priority

- **Never use inline control structures.** Always braces, body on its own line,
  in PHP and JS alike. (Personal rule.)
- **Prefer longer, readable code over compact or clever code.** Meaningful names
  over shorthand; an explicit step over hidden nesting.
- **`===` / `!==` only**, never `==` / `!=`, unless there is a documented reason
  for loose comparison. Cast request input explicitly before using it.
- Early returns and guard clauses over deep nesting.

### PHP

- Files start with `<?php`; no closing `?>`.
- Indent with **tabs**. 1TBS bracing (opening brace on the same line).
- Class member order: properties -> public -> protected -> private -> then the
  same order for static members.
- Naming: `snake_case` for properties, methods, and functions; `Class_Name` for
  classes (namespaced `StudlyCase` is also seen in newer application modules;
  follow the surrounding file); lowercase parameter types (`string`, `int`,
  `bool`).
- No useless `else` after `return`/`throw`/`break`/`continue`; no empty `if` or
  `catch` (if an exception is intentionally ignored, say why in a short
  comment); no function calls in `for` conditions (resolve once before the
  loop); no useless intermediate variable that is only returned.
- Arrays: short syntax `[]`; trailing comma on multi-line arrays only; single
  space around `=>`, no column alignment; single quotes unless interpolation is
  needed.
- Increment/decrement is its own statement, not folded into a call.
- `use` imports sorted alphabetically. One class per file.
- Doc block on every class, property, and method (`@access`, `@param`,
  `@return`, `@var`); method body starts on the line directly after its doc
  block. Comments explain why, not what the line already says.
- `declare(strict_types=1);` in new tests and migrations; in application modules
  match the surrounding file.

### JavaScript / jQuery

- Main JS file is `base.js`.
- `snake_case` for variables and functions (matches PHP, not JS convention:
  personal delta). Tabs, no inline control structures.
- Keep files small and dependency-light; they are loaded directly, not bundled.
- Bump the asset version query string in the layout template when a CSS or JS
  change must be picked up immediately by browsers.

### Twig

- Indent with tabs. Templates extend the relevant layout and use the existing
  translation and URL helper patterns.
- Escape everything rendered into Twig; do not mark user or database content
  as raw HTML unless it was already sanitised and the surrounding code does so.
- Prefer passing computed, already translated values from the module or a
  model/helper method over long Twig expressions.

### Database

- Table names singular; every table has auto-increment `id`; foreign keys named
  `target_table_id`; link tables are `table_a_table_b`; parent/child is
  `table` / `table_item`. Tables must have foreign keys for all linked objects.
- `uuid`, `created`, `updated`, `archived` are magic columns managed by
  skeleton; do not set them by hand. Column order: `id`, `uuid`, foreign keys,
  data, then timing columns (`created`, `updated`, `archived`).
- Timing columns: `created` is `NOT NULL`; `updated` and `archived` are
  nullable with a default (`DATETIME DEFAULT NULL`), so manually created or
  imported rows do not fabricate a timestamp on partial writes.
- Currency is `decimal(10,2)`, never float (matters for Exact Online / Peppol
  amounts).
- Keep `ALTER` statements narrow (do not add a column and a foreign key at
  once). Deprecated tables/columns get a leading underscore (`_customer`).
- Keep SQL parameterised with `?` placeholders. Never interpolate request
  input into a query; validate fixed values and cast ids in the module.

### API

- OpenAPI, via `skeleton-application-api`. **Casing exception**: API class
  names, endpoints, and variables use **camelCase**, not `snake_case`. Keep
  domain code (`snake_case`) and the API surface (`camelCase`) straight.
- Only uniquely identifiable properties go in the path; respect object
  hierarchy (`/product/{productCategory}/{product}`). Exact lookup is
  `getByProperty`; partial search is `/search`. Page large lists with
  `?page=X`.

## Testing

- Write a test for new behaviour. Test classes are named `Some_Thing_Test`
  (skeleton-test) or `Some_ThingTest` (PHPUnit 11 under `tests/`).
- Run the scoped command for the class or file you are touching before the full
  suite (see Commands).
- Tests that do not need a database should stay runnable without one; verify
  model and migration changes manually or with targeted PHP scripts and say
  what was not verified.

## Specifications and decision tracking

Specification files live in `spec/` (naming: `spec-<purpose>-<slug>.md`, purpose
one of `schema`, `tool`, `data`, `infrastructure`, `process`, `architecture`,
`design`). They capture requirements, data contracts, invariants and edge cases
for both humans and agents.

- **Check first**: before implementing anything, search `spec/` for a spec
  touching the affected area and follow it.
- **New work**: when a request adds or changes a feature (new flow, schema, or
  integration), create a spec file in `spec/` in the same change. Focus on
  behaviour, contracts and acceptance criteria, not implementation walkthroughs.
- **Decision tracking**: every design decision made during implementation
  must be written back into the relevant `spec/*.md` in the same session before
  the related code is considered finished. Include schema choices, seed values,
  URL shapes, editor choices, fallback behaviour, cache-busting values, and
  framework behaviours discovered during exploration. If a decision
  contradicts an existing spec, amend the spec and flag the discrepancy to the
  user. Never leave a decision only in the chat log.
- **Keep current**: update `last_updated` and content together with behaviour
  changes, in the same PR.

## Reusable feature patterns

These are the patterns shared across the existing skeleton projects. They are
references to adapt when a new project needs the same feature, not assumptions
about what already exists here.

### Migrations

- New migrations go in `migration/` as `YYYYMMDD_HHMMSS_description.php` with
  class `Migration_YYYYMMDD_HHMMSS_Description`, and `declare(strict_types=1);`.
- Every migration has both `up()` and `down()` and should be safe to inspect and
  rerun where possible (check column or table existence before altering).
  Migration assets go in `migration/assets/`.
- Run `php util/bin/skeleton migrate:status` and `php util/bin/skeleton migrate:up`.
  Never edit an applied migration; add a new one.

### Password reset (reference: `../vvsjongeren`, `../tools`)

The whole flow lives in the `Login` module using skeleton's action-based
dispatch: `/login?action=forgot_password` and
`/login?action=reset_password` map to `display_forgot_password()` and
`display_reset_password()`, with no custom routes.

1. `/login` links to `/login?action=forgot_password`. The user submits their
   email. `User::reset_password()` generates a 64-char hex token
   (`bin2hex(random_bytes(32))`), stores **only its SHA-256 hash** in
   `user_password_reset_token`, and emails a link with the raw token. Whether
   the address exists or not, redirect with the same sticky message
   (`password_reset_email_sent`) to prevent user enumeration.
2. The email links to `/login?action=reset_password&token=...`. Validate via
   `Password_Reset_Token::get_by_raw_token()` (checks expiry, `used`,
   `archived`) before showing the new-password form.
3. On a valid new password (min 8 chars, `Validation::password()`), hash and
   store the password, mark the token used, and redirect to `/login` with
   `password_reset_success`.

Key pieces: `lib/model/Password/Reset/Token.php` (table
`user_password_reset_token` via `$class_configuration`, 24-hour expiry
`VALIDITY_SECONDS = 86400`, `used` flag, raw value never persisted),
`lib/model/User.php`, `lib/component/Mailer.php` (thin wrapper around
`\Skeleton\Email\Email`), `app/front/module/Login.php`,
`app/front/template/forgot_password.twig` and `reset_password.twig` (extending
`_default/layout.login.twig`, reset token in a hidden field), and
`store/email/template/password_reset/{subject,html,text}.twig` (rendering
`{{ reset_url }}` and `{{ user.firstname }}`; HTML extends
`store/email/template/base.twig`). The sender comes from app-level
`email_from` config and the URL from `$application->hostname`. Drop the
`$user->verified = true` line if the `user` table has no `verified` column.

### List pattern (pagers) and detail links (reference: `../tools`)

Every list uses `\Skeleton\Pager\Web\Pager` (bootstrap5-tabler templates,
configured in `Bootstrap::boot()`: sticky pager, no jump-to) and the model
needs the `\Skeleton\Pager\Page` trait. The module builds the pager, applies
conditions from GET params (`set_search()`, `add_condition()`), declares
`add_sort_permission()` per sortable column, then calls `page()`. Headers come
from `$pager->create_header('Label', 'field')` printed with `|raw`; sorting
across a relation uses the joined column (`finance_category.name`). Card
footers print `pager.item_count`, `pager.per_page_links|raw`, `pager.links|raw`.
Filter forms are plain GET forms that must not carry the pager's `q`/`p` params;
switcher selects carry `data-keep-params` and are redirected from `base.js`
preserving the other query params.

Lists of entities with enough detail to warrant a closer look get a
looking-glass icon (`btn-outline-secondary` with `ti ti-eye`) as the last
column, linking to `?action=detail&<entity>_id=X`. The `display_detail()`
method in the same module loads via `Entity::get_by_id()` (catching unknown
ids and redirecting back), assigns it to a dedicated `detail.twig` with all
fields in a card layout and a "Back" link. Carry `back=` with the list's
current URI so Back restores filters, sorting and page.

### Select2 (reference: `../tools`)

`base.js` turns every `select.form-select` into a searchable select2
(bootstrap-5 theme, `minimumResultsForSearch: 5`). Assets load in
`_default/layout.base.twig`. Never rely on inline `onchange` handlers:
select2 wraps the element, so use `data-keep-params` or a jQuery-bound handler
in `base.js`. For select2-wrapped controls, bind with jQuery
`on('input change')`; a native listener never hears select2's change. For
large option sets (for example a per-row cave picker), back the select with a
`data-ajax` suggest endpoint returning JSON; never render the full catalogue
as per-row `<option>`s.

### JSON and streamed responses: echo-then-exit (reference: `../tools`)

For actions that answer JSON, CSV, or a streamed file, echo the response and
`exit` immediately. `$this->template = false` does **not** suppress the
template render because the property is `?string` and `false` is coerced to
`""`; the dispatcher would render the page after the payload and break
client-side parsing. Apply the same anti-indexing headers on these responses
as on normal pages.

### Dark mode (reference: `../tools`, `spec-design-dark-mode.md`)

Real dark mode via Tabler's `data-bs-theme` attribute on `<html>`: an inline
bootstrap script in both layout heads applies the stored
(`localStorage.theme`) or system preference before CSS paints. `.theme-toggle`
ghost buttons in the navbar (signed-in), the footer (all pages, including
public pages without a navbar) and the login page cycle
auto -> light -> dark -> auto (auto = system preference, stored as absence of
the key; icons circle-half / sun / moon), wired from `base.js` as plain buttons
so the page loader does not fire. `base.css` must re-declare every
light-specific `:root` variable in a `[data-bs-theme="dark"]` block, including
the gray ramp (it loads after tabler and would otherwise pin the light palette
in both themes), plus explicit dark skins for components that hardcode light
colours (plain badges, page loader, select2 bootstrap-5 surfaces). Charts and
editors that bake colours in at render time must be re-rendered on the
`themechange` event dispatched by `base.js`.

### Anti-indexing (reference: `../tools`, `spec-infrastructure-anti-indexing.md`)

Private tools must never be indexed, archived or ingested by search engines,
AI crawlers or agents. Four redundant layers:

- **`robots.txt`** at the repo root, served statically: `User-agent: *` +
  `Disallow: /` plus explicit groups for known AI-training/assistant and SEO
  bots; no sitemap advertised.
- **`.htaccess`**: serve `robots.txt` and `.well-known/ai.{txt,json}` from disk
  (these rules must stay *above* the `handler.php` catch-all); 404 `sitemap.*`
  and other `.well-known` paths (no MCP/agent-card discovery); 403 AI crawler
  user agents; disable `-Indexes`; set `X-Robots-Tag` and `TDM-Reservation`
  with mod_headers.
- **`\Robots::deny()`** (`lib/base/Robots.php`, called from
  `Bootstrap::boot()`): server-agnostic layer sending `X-Robots-Tag` from PHP
  before any output, covering pages, JSON echo-then-exit actions, streamed
  files, redirects and 404s even without mod_headers; inert on CLI.
- **`layout.base.twig` and `layout.login.twig`** (the only templates with a
  full `<head>`): `<meta name="robots" content="noindex, nofollow, noarchive,
  nosnippet, noimageindex, notranslate, noai, noimageai">`.

`.well-known/ai.txt` and `ai.json` declare
`Training/Scraping/Indexing/Caching: deny` per the draft
`car-ai-txt-wellknown` format. When touching `.htaccess`, keep the static
serve rules before the catch-all rewrite.

### UI conventions (reference: `../tools`)

- The top menu has an item per area; the landing page shows a card per area
  with basic stats and links into it.
- An area with configuration has two views in the same module directory:
  a **settings page** with full sidebar, and an **overview page** with a tiny
  collapsed icon-only sidebar for maximum data width. Start with the overview
  and add settings only when configuration is needed.
- Sanitise rich text at save time with an allowlist (`Html_Sanitizer` in
  `lib/component/Html/Sanitizer.php`) before rendering it `|raw`.

## Security and secrets

- **Never commit credentials.** `config/environment.php` holds the database DSN
  and secrets and must stay out of version control (`.gitignore`), along with
  local runtime config, `store/` and `tmp/`.
- Exact Online API credentials (client ID/secret, OAuth tokens) and Peppol
  access keys live in gitignored config, never in code or committed config.
- Never log secret values or pass them as command-line arguments.
- Enforce CSRF on POST requests with a token injected server-side, including
  AJAX and file-upload requests (for example as an `X-Csrf-Token` header).
- A minimal `environment.php`:

```php
<?php
return [
	'database' => 'mysqli://username:password@localhost/database',
];
```

## Permissions

**Allowed without asking**: read files; run PHP Insights on a file or path; run
a specific test class; inspect the database schema.

**Ask first**: `composer require` / `composer update`; `git commit` /
`git push`; running migrations (`migrate:up` / `migrate:down`); `ALTER TABLE` or
other schema changes; deleting files; running the full test suite; anything
that writes to Exact Online (bookings) or emits Peppol/UBL output.

## Commit and PR guidelines

- Keep diffs small and focused.
- Run `vendor/bin/phpinsights` and the relevant tests before committing.
- Write a clear, imperative commit subject.
- Update this file, and any relevant `spec/*.md`, in the same PR when commands,
  structure, or conventions change.

## When unsure

- Stop and ask before schema changes, migrations, or anything touching Exact
  Online bookings or Peppol output: those have real financial/legal effects.
- If tests fail repeatedly or the intent is ambiguous, ask a clarifying
  question instead of guessing.
- If something is unclear about the project's patterns, architecture, or
  conventions, ask the user before adding it to this file rather than assuming.

## Worked example

Touches most PHP rules at once: member layout, doc blocks, `snake_case`,
`Class_Name`, tabs + 1TBS, `===`, no useless else, no empty catch, short arrays
with trailing commas, single quotes.

```php
<?php
/**
 * Sales_Entry
 *
 * Represents a single sales entry to be booked in Exact Online.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

use \Exact\Client;
use \Exact\Exception\Booking_Failed;

class Sales_Entry {
	/**
	 * Gross amount, VAT included
	 *
	 * @var float $gross_amount
	 */
	protected $gross_amount = 0.0;

	/**
	 * Book this entry via the Exact Online API
	 *
	 * Sends the gross amount in the header so the API does not report a
	 * Verschil between the header total and the summed lines.
	 *
	 * @access public
	 * @param Client $client
	 * @return string The booked entry ID
	 */
	public function book(Client $client): string {
		if ($this->gross_amount <= 0.0) {
			throw new Booking_Failed('Gross amount must be positive');
		}

		$payload = [
			'amount' => $this->gross_amount,
			'currency' => 'EUR',
		];

		try {
			$entry_id = $client->post('salesentry', $payload);
		} catch (Booking_Failed $e) {
			throw new Booking_Failed('Exact rejected the entry: ' . $e->getMessage());
		}

		return $entry_id;
	}
}
```

## File naming and tool setup

This file is `AGENTS.md` at the repository root: the cross-tool standard read
by Codex, Cursor, GitHub Copilot, and others. For tools that look for their
own filename, symlink rather than duplicating:

```bash
ln -s AGENTS.md CLAUDE.md
ln -s AGENTS.md .github/copilot-instructions.md
```
