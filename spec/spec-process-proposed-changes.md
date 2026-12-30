# Spec: Proposed changes (front work queue)

- **Purpose**: process
- **Slug**: proposed-changes
- **Created**: 2026-12-30
- **Last updated**: 2026-12-30
- **Status**: implemented 2026-12-30
- **Related**: `spec/spec-architecture-grotto-index.md`

## 1. Goal

Add a "Proposed changes" work queue under the admin **Review** menu. Front users (shared front password) cannot change data directly. They submit proposals: a new topo upload, an edit to cave data, or another change type added later. An admin reviews each proposal and approves or rejects it.

The core rule: **nothing proposed by the front touches the NAS or the live catalogue until an admin approves it.** Uploaded bytes and suggested changes are stored locally on the web host and are invisible on the front, the map, the share page and the normal admin pages until approval.

Example: a caver uploads a new topo PDF for a validated cave from the front detail page. The file lands in local proposal storage, a pending row appears in `/admin/proposed` with a badge on the Review menu, and the NAS is untouched. The admin previews the file, checks the cave and destination, then approves. Only then does the existing `Topo_Upload` pipeline write the file to the NAS and create the `topo_file` row.

## 2. Scope

### 2.1 In scope for the first implementation

- New table `topo_proposal` and a local proposal storage area outside the webroot.
- Front submission UI on the validated cave detail page (`/cave/<uuid>`) and the share page (`/share?uuid=...`), plus CSRF and throttling. Share links can submit proposals without the shared front password; the validated cave uuid is the authorization.
- Front proposal type `topo_upload`: propose a new file for an existing validated cave (file, optional label/source/year, optional favorite, optional note, optional submitter name/contact). The destination folder is not chosen on the front; the admin selects it from the cave's allowed folders during review.
- Front proposal type `cave_edit`: propose edits to cave fields, trilingual descriptions and a free-form rich-text rigging field (`name`, `location`, `country`, `province`, `latitude`, `longitude`, `depth_m`, `length_m`, `description`, `description_fr`, `description_nl`, `rigging`), stored as old/new value pairs and shown as a diff. Approved rigging rich text is stored in `topo_cave.rigging` and shown on the front detail and share pages above the structured rigging lists.
- Admin queue `/admin/proposed` under Review, detail view, approve, reject, download/preview the staged file, and pending count badge.
- Approval of `topo_upload` runs the existing `Topo_Upload` pipeline (validation, duplicate check, destination resolution, unique filename, atomic NAS upload, `Topo_Scanner::index_file()`).
- Approval of `cave_edit` applies the non-empty proposed values to the cave after admin review (the admin can edit values before applying, or simply approve the proposal as submitted).
- Rejection with an optional reason, history retained, staged bytes deleted.

### 2.2 Out of scope for now

- Per-user front accounts and notifications to submitters. The front keeps the shared password; submitter name/contact are optional free text.
- Proposing new caves, deleting/archiving caves, rigging changes, traversée changes, file replacement/deletion, or link changes. The `type` column and payload format are designed to allow these later without a schema rewrite.
- Email notifications, push notifications, Slack/Matrix integration.

## 3. Data model

### 3.1 Table `topo_proposal`

Engine/charset/collation and magic Skeleton columns follow the existing schema: `id`, `uuid`, `created`, `updated`, `archived`.

| Column | Type | Notes |
|---|---|---|
| `type` | `VARCHAR(32) NOT NULL` | `topo_upload`, `cave_edit`; indexed with `status` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'pending'` | `pending`, `approved`, `rejected`; indexed |
| `topo_cave_id` | `INT(11) UNSIGNED NOT NULL` | FK to `topo_cave.id`; target cave |
| `summary` | `VARCHAR(255) NOT NULL DEFAULT ''` | Short display line built server-side, for example `New topo: XYZ.pdf` |
| `payload` | `MEDIUMTEXT NOT NULL` | JSON with type-specific proposal data; always validated on read |
| `local_path` | `VARCHAR(255) NULL` | Path below the configured proposal storage root for uploads; never under `webroot/` |
| `original_filename` | `VARCHAR(255) NULL` | Upload only, sanitized display/original name |
| `mime_type` | `VARCHAR(100) NULL` | Upload only |
| `size_bytes` | `BIGINT UNSIGNED NULL` | Upload only |
| `sha256` | `CHAR(64) NULL` | Upload only, computed at submission and re-verified at review |
| `submitted_name` | `VARCHAR(120) NOT NULL DEFAULT ''` | Optional free text |
| `submitted_contact` | `VARCHAR(255) NOT NULL DEFAULT ''` | Optional free text (email or phone) |
| `note` | `TEXT NULL` | Optional submitter note, plain text, escaped on render |
| `reviewed_by` | `INT(11) UNSIGNED NULL` | FK to `user.id` |
| `reviewed_at` | `DATETIME NULL` | Set on approve/reject |
| `decision_note` | `TEXT NULL` | Optional admin reason for reject, or note on approve |
| `resulting_topo_file_id` | `INT(11) UNSIGNED NULL` | FK to `topo_file.id` for an approved upload |

Indexes: `(status, archived)`, `(type, status)`, `(topo_cave_id, status)`, `(sha256)`. Proposed edits are not written to `topo_cave` until approval, so the live cave stays untouched while pending.

### 3.2 Payload contract

`payload` is UTF-8 JSON, decoded with `json_decode($payload, true, 512, JSON_THROW_ON_ERROR)`. Unknown keys are ignored; malformed JSON marks the row as unreadable and the detail action answers a sticky error rather than guessing.

`topo_upload`:

```json
{
  "label": "Reseau Nord",
  "source": "Exploration 2026",
  "year": "2026",
  "favorite": false,
  "filename_hint": "reseau-nord.pdf"
}
```

Front submissions do not include `destination_folder`. The admin selects it during review; once approved the chosen folder is written back to the payload for history. Legacy pending proposals may still carry the old front-supplied `destination_folder`, which is preselected when it is still an allowed folder. At approval time the admin-selected folder is validated through `Topo_Upload::resolve_destination()` against the cave's allowed folders, so a folder that became invalid is reported instead of trusted.

`cave_edit`:

```json
{
  "changes": {
    "name": { "old": "Grotte X", "new": "Grotte X (nouveau)" },
    "description_nl": { "old": "...", "new": "..." }
  }
}
```

Allowed change keys are the section 2.1 cave fields. `old` is captured server-side at submission and shown only for the diff; approval applies `new` values only. Descriptions and rigging are sanitized through `Html_Sanitizer` on submission and again at approval. `latitude`/`longitude`/`depth_m`/`length_m` must parse as valid numbers in range; invalid input is rejected at submission with a field error.

### 3.3 Local proposal storage

- Root: config key `proposal_storage_path` in gitignored `config/environment.php`, default `__DIR__ . '/../store/proposals'` resolved outside `webroot/`. Create with mode `0700`; files `0600`.
- Layout: `<root>/<proposal_uuid>/<intake random name>`; the original filename and hash live in the DB. The intake name is generated with `bin2hex(random_bytes(16))` plus a safe extension derived from the validated extension, so user input never forms the path.
- Uploads are copied to a temp file under the storage root, hashed and validated with the same allowlist and MIME/size rules as `Topo_Upload` (`pdf`, `jpg`, `jpeg`, `png`, `webp`, `tif`, `tiff`, `gif`; default 100 MB or configured `max_upload_bytes`), then moved into place. Validation failure leaves nothing behind.
- No web server path serves the storage root. Admin download/preview streams through the authenticated admin action only (`?action=file&proposal_id=...`, login required, CSRF-safe GET, `Content-Disposition`, `X-Content-Type-Options: nosniff`, `X-Robots-Tag`, echo-then-exit). Inline preview allowed only for `image/*` and `application/pdf` as with `Topo_File::is_viewable()`.
- A size/quota guard rejects a submission when the storage root is above a configurable limit (`proposal_storage_max_bytes`, default 2 GB) or when more than a configurable number of pending uploads exist per cave (`proposal_max_pending_per_cave`, default 10). Rejected submissions return a friendly sticky error.
- Cleanup: staged bytes are deleted when a proposal is approved (after the NAS write and DB row succeed) or rejected. Deleting/archiving a proposal row also deletes its staged bytes. A weekly or on-queue-visit sweep removes orphan directories with no active row. Never delete bytes before the decision is committed.

## 4. Front submission flow

On the validated cave detail page (`/cave/<uuid>`) and the share page (`/share?uuid=...`), add a "Propose a change" button. Opening it shows the same modal with two tabs: "Upload a topo" and "Suggest an edit". The form is only shown for valid, validated caves because the front never exposes unvalidated data. Share visitors submit through the same `/proposal` actions; `Proposal` is reachable without the shared password and checks the validated cave uuid on every submit. The edit tab includes the interactive Leaflet entrance map picker (click/drag pin, base layer switch, geolocation "Set this point" with the admin accuracy/distance warnings) wired to the latitude/longitude fields.

- Upload form: file input (native multiple files allowed, one proposal per file or one proposal with several files? **Decision: one proposal per file**, so a rejection or duplicate decision applies to one file; multiple selection creates multiple proposals and reports how many were created), optional label/source/year, optional favorite checkbox, optional note, optional name/contact. The front form has no destination selector and `submit_upload` ignores any posted `destination_folder`; the admin chooses the destination at approval. Nothing is written to the NAS at submission.
- Edit form: displays current values for the editable cave fields and a text area / HugeRTE per changed field (only changed fields are stored), plus optional note/name/contact. CSRF-protected.
- Server-side: validate cave is active and `validated = 1`; validate type-specific payload; sanitize descriptions; validate file; hash; store locally; insert `topo_proposal` as `pending`. Reject input for a cave that is archived or unvalidated with a 404/403 response consistent with the front (`REQ-V01`).
- CSRF enforced on all POSTs (`\Csrf`), throttling: per-session limit (20 requests per 15 minutes) plus a file-backed per-IP limit (40 requests per 15 minutes under `store/proposal-throttle`) so anonymous share submissions cannot be abused easily. Share submissions redirect back to `/share?uuid=...` and show the same sticky result alerts. All proposals still wait for admin approval.
- No direct mutation actions are enabled. The existing `FRONT_EDITING_ENABLED = false` guards stay as they are; proposals are the only write path from the front.
- Front UI strings go through the existing PO translation mechanism (`po/{nl,fr}/front.po`), admin strings through `po/{nl,fr}/admin.po`; add keys for both languages.

## 5. Admin queue and review flow

### 5.1 Navigation and overview

- Add "Proposed changes" to the **Review** dropdown in `app/admin/template/_default/menu.admin.twig`, module path `/proposed`, icon `inbox` or `file-pen`, route `/admin/proposed`. Pending count badge like `unvalidated_count` and `unassigned_count`; the Review dropdown badge includes or aggregates pending proposals so an admin sees work without opening the menu. Use the existing module event count pattern (`unvalidated_count`, `unassigned_count`) and only count `status = 'pending' AND archived IS NULL`.
- `/admin/proposed` uses `\Skeleton\Pager\Web\Pager` with filters in the collapsible sidebar (advanced filter session flag): status (`pending` default, `approved`, `rejected`, `all`), type (`topo_upload`, `cave_edit`), free-text cave name/location, submitter, date range. Default sort: `pending` first then newest `created` first. Columns: created date, type badge, target cave link, summary, submitter, status, quick review (eye icon) as last column. Pending rows show quick Approve/Reject buttons; approved/rejected rows are read-only history.
- Detail action `?action=detail&proposal_id=<id>` followed from the list, loading via `Topo_Proposal::get_by_id()` with a catch for unknown ids redirecting back. `back=` carries the list URI so Back restores filters, sort and page.

### 5.2 Detail view

Show the target cave (name, location, country, validated badge, link to edit), submitter name/contact, note, timestamps, type badge and status. Type-specific body:

- `topo_upload`: filename, MIME, size, sha256 short, label/source/year/favorite, destination folder selector, inline preview with an authenticated download link. Pending proposals show a destination folder select (same allowed folders as admin upload) with the suggested folder preselected, or the legacy payload folder when still allowed; the select submits with the Approve form via its `form` attribute. Approved/rejected history shows the stored destination as text. Show whether a duplicate sha256 already exists for the cave (warning). If the staged file is missing, show a blocking warning and disable Approve.
- `cave_edit`: side-by-side or stacked diff of old vs new per field, with sanitized HTML rendered in a preview for description fields, and a warning for numeric/coordinate changes. Include an edit-before-apply form for the new values (optional, admin-only) so the reviewer can correct a typo before approving; this edits the proposal payload, not the cave.
- Actions: **Approve**, **Reject** (with optional reason), **Back**. All POST actions are CSRF-protected, check `return_to`, and reject anything already decided with a sticky message (no double upload/apply).

### 5.3 Approval behavior

- Only `status = 'pending' AND archived IS NULL` proposals can be approved or rejected. Use a row-level guard: update the status to approved/rejected in a guarded UPDATE (`WHERE id = ? AND status = 'pending' AND archived IS NULL`) and check affected rows before doing external work, or lock the row so two admins cannot both approve. If the guard fails, show "This proposal was already reviewed".
- `topo_upload` approval, in order:
  1. Re-verify the staged file exists, re-check size, extension/MIME and sha256 against the stored values. On mismatch, fail the approval without changing status, leave the row pending, show a sticky error.
  2. Run the existing `Topo_Upload::upload()` pipeline with the staged local path, the cave, options from the payload (`label`, `source`, `year`, `favorite`, `uploaded_by` = reviewer) plus the admin-selected `destination_folder` posted with the approve action (list quick-approve falls back to the stored legacy payload folder or the auto-generated folder). Validate the selected folder against the cave's allowed folders. The path resolver, sanitization, unique `(copy N)` naming, atomic temp upload + rename, and `Topo_Scanner::index_file()` are reused unchanged. No new NAS write code path is introduced.
  3. If the result is `duplicate`, do not upload anything. Keep the proposal pending and offer the existing duplicate `topo_file` with a "Link existing file instead" action that calls `Topo_Upload::link_existing()` and records the proposal as approved with `resulting_topo_file_id`; or the admin can reject the proposal.
  4. On success, mark the proposal `approved`, set `reviewed_by`, `reviewed_at`, `resulting_topo_file_id = file.id`, delete the staged bytes, set a sticky success with a link to the cave/file. On any failure (validation, NAS, scanner), status stays `pending`, staged bytes remain, and the error is shown; nothing half-written remains on the NAS (existing `Topo_Upload` cleanup handles this).
- `cave_edit` approval: for each field in `changes`, skip empty `new` values (do not erase data with a blank proposal), run the same validation/sanitization as the admin cave form, apply to the loaded cave in one save transaction (including `topo_cave.rigging` for the rich text rigging field), and record `reviewed_by`/`reviewed_at`/status. Submitter name/contact stay on the proposal row and the cave edit page shows an **Approved proposals** card with the submitter info (when filled in) next to the reviewer and date. Never overwrite a field another admin changed since submission without showing a warning: if the current cave value differs from the stored `old` value, display a conflict banner and require an explicit confirm checkbox before applying the `new` values. On failure leave both the cave and proposal unchanged. Descriptions sanitized through `Html_Sanitizer`. No validation status, `validated_by` or `validated_at` changes through a proposal.
- `topo_cave.validated` is never set by a proposal. Proposals target validated caves only.

### 5.4 Rejection and history

- Reject sets `status = 'rejected'`, `reviewed_by`, `reviewed_at`, `decision_note`, and deletes staged bytes after the row update. The row remains visible in history with the reason. No NAS or cave writes.
- Rejected/approved proposals are never hard-deleted by normal operation; soft delete (`archived`) is available only from a cleanup/CLI path and also removes staged bytes.
- CLI helper `util/bin/topos_proposals.php [--status=pending] [--sweep]` (dry-run by default) to list pending proposals, report storage usage and remove orphan staged directories; `--execute` actually sweeps. Optional, but useful for agent/host maintenance.

## 6. Security, privacy and failure modes

- Proposal bytes stay on the web host under `store/proposals`, never on the NAS and never under `webroot/`. `store/` is gitignored and runtime-only; the deploy sync excludes it per `DEPLOY.md`.
- All proposal text is escaped on render (Twig autoescape); descriptions and rich rigging sanitized with `Html_Sanitizer` before storage and before applying to `topo_cave`, and rendered `|raw` only after that sanitization. In admin review (`proposed_detail.twig`) the current and proposed values of HTML fields (`description`, `description_fr`, `description_nl`, `rigging`, and conflict current values) are prepared through `Html_Sanitizer::plain_to_html()` and rendered as `.cave-prose` HTML instead of code blocks; legacy plain text keeps its line breaks. The adjust form uses the rich text editor for every HTML field, including `rigging`. Notes are plain text with newlines, escaped.
- Submitter contact data is stored in the proposal table and shown only in admin; never exposed on the front, in public map JSON or in share pages.
- Front submission endpoints enforce CSRF, upload size/content validation identical to admin upload, and throttling. Cave detail submission requires the shared front password; share submissions are authorized by the validated share uuid and rate-limited per session/IP. Reject oversized bodies early. Entrance changes go through the normal `cave_edit` diff and conflict check, never directly.
- Admin preview/download checks login, proposal id and storage path containment (`local_path` is resolved below the configured root, no traversal), sets `X-Content-Type-Options: nosniff`, `X-Robots-Tag`, and serves only via echo-then-exit. Never expose the absolute storage path to the browser.
- Failure isolation: front submission failure rolls back local files and DB row; approval failure leaves proposal pending with bytes intact and no partial NAS/cave state; rejection failure leaves proposal pending.
- Anti-indexing rules from the architecture spec apply to the new admin and front actions and streamed preview responses.

## 7. Acceptance criteria

- **AC-PC01**: Review menu contains "Proposed changes" linking to `/admin/proposed` with a pending count badge; the queue lists pending proposals by default with working status/type/search filters and pager.
- **AC-PC02**: A front user on a validated cave detail page can propose a new topo upload; the file is stored only under local proposal storage and appears as pending in admin. The NAS has no new file, no `topo_file` row exists, and the cave detail still shows the old file list before approval.
- **AC-PC03**: Admin previews the staged file in the detail view; reject deletes the staged file, records the reviewer/reason and leaves NAS and catalogue unchanged.
- **AC-PC04**: Approving an upload proposal runs the existing upload pipeline: file appears on the NAS in the expected folder with a safe unique name, `topo_file` row exists with `source = 'upload'`, the file is visible on the cave detail and share pages, staged local bytes are deleted, and the proposal is marked approved with `resulting_topo_file_id`.
- **AC-PC05**: Invalid extension/MIME, oversized file, duplicate sha256 for the cave, unknown/unvalidated target cave, or path traversal attempt is rejected without NAS writes, stray files or rows; duplicate offers linking the existing file instead.
- **AC-PC06**: Approving or rejecting an already-decided proposal is refused; concurrent approval cannot upload twice.
- **AC-PC07**: A front `cave_edit` proposal shows a field diff in admin; approval applies only changed fields after sanitization, preserves validation flags, warns on conflicts, and rejection changes nothing.
- **AC-PC08**: Proposal submission and all sample/approve/reject/preview actions enforce login, CSRF and throttling; admin preview streams with anti-indexing headers; no absolute paths leak.
- **AC-PC09**: `php -l`, `php util/bin/lint-templates`, `node --check`, scoped PHPUnit tests (payload validation, path containment, proposal state transitions where DB-free) and `rm -rf tmp/twig/*` after template changes pass; `po/{nl,fr}/{front,admin}.po` contain the new strings.
- **AC-PC10**: Local storage cleanup removes staged bytes on approval/rejection and orphan directories via the sweep; storage quota and pending-per-cave limit reject new submissions with a clear message.

## 8. Decision notes and open points

Decisions made in this spec:

- Proposals are stored in a new `topo_proposal` table; no changes to existing `topo_*` structures are needed beyond optional FK/index additions described in section 3.
- Staged bytes live locally under gitignored `store/proposals`, not on the NAS and not in the database. Approval re-runs `Topo_Upload` unchanged so there is one NAS write path and one set of validations.
- One proposal per file for uploads; a multi-file selection creates several proposals.
- `topo_upload` and `cave_edit` are in the first implementation. Other change types are added as new `type` values and payload contracts later.
- Proposals only target validated caves. Unvalidated caves stay invisible on the front.
- A reviewer can edit the proposed new values before approving a `cave_edit`; conflicts with newer live cave values require explicit confirmation.
- Rejected proposals keep their row (with reason) and lose their staged upload bytes.

Open points to confirm with the owner before implementation:

1. Should front users be allowed to propose a new cave, or only changes/files for existing validated caves? This spec scopes the first implementation to existing validated caves.
2. Who can review proposals: any admin (`admin = 1`) or a stricter permission? Currently all admin users share the admin flag; this spec assumes any admin.
3. Retention: should rejected proposal rows be kept indefinitely (soft history) or purged after N days via the CLI sweep? This spec keeps rows until explicitly archived, and sweeps only orphan bytes.
4. Should stale pending proposals expire automatically (for example after 30 days) and delete their staged files? Not in the first pass; the CLI sweep can report age.
