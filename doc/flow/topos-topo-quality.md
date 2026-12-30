# Topos quality flow (renames, favorites, web sourcing)

Agent workflow (run like a skill — say "quality-check the topos of the validated
caves" or "go through the validated caves" and follow this file top to bottom).
It walks the caves that carry the validated flag and makes their topos lists
readable: renames files whose display name is worse than what the file actually
is, stars the best/clearest file per cave (the favorite), fills or fixes the
cave's commune and entrance position where a source settles them, then checks
the web for topos the library is missing and parks certain ones in a
merge-ready inbox.

It complements `doc/flow/topos-cave-enrichment.md` (which creates the validated
caves); this flow polishes what those caves hold. Spec of record:
`spec/spec-architecture-grotto-index.md` — favorite flag + star and the
`filename` display semantics.

---

## Ground rules

- **Renames are DB-only.** Only `topo_file.filename` (the display name) is
  ever changed. The NAS file and `relative_path` — the stable identity the
  scan keys on — are never touched (new files enter the NAS through the
  separate upload pipeline: `/admin/upload` or
  `php util/bin/topos_upload.php`, which writes a new path and indexes it;
  it never renames an existing NAS binary). The relative path stays visible
  under the name on the detail page as the NAS truth.
- **The scan is the fallback.** A skipped scan never rewrites the display
  name; a re-hashed file (size or mtime changed on the NAS) does — the name
  falls back to the NAS truth exactly when the file itself changed, so the
  display name never lies about a file that has been replaced.
- **Never invent.** A rename may use only what the file itself shows (its
  printed title, surveyor, year, network names) or what the cave row states
  (the cave name as display name). An illegible year is left out, never
  guessed — "plan et coupe (Vandersleyen)" beats a wrong "(1972)".
- **The cave's location is part of the pass.** While a cave is open for the
  web check, verify its commune (`topo_cave.location`), its country and its
  entrance position: fill an empty or clearly wrong commune and country, and
  correct `latitude`/`longitude` **only** when a source puts the entrance
  very clearly elsewhere — a rounding or datum difference is not a
  correction. Writes are guarded narrow UPDATEs like the renames (a
  concurrent enrichment pass may hold the row; never `$cave->save()`), and
  every change is listed in the report with old → new and its source.
- **One star per cave.** `topo_file.favorite` marks the single best entry
  point of a cave: prefer the complete modern survey (a synthesis plan, a
  plan+coupe sheet); fall back to the Belgian Cave Guide fiche when the
  surveys split over several files or the cave has none. Byte-identical
  duplicates never share a star — only the primary gets it. The star is a
  file property, so with multi-cave links (REQ-508) a starred system fiche
  is starred on every cave it is listed on.
- **Copies get "(copy N)".** Files that are byte-identical to another file of
  the same cave (same sha256 — check before naming!) are named like the
  primary plus ` (copy 2)`, ` (copy 3)`, …. The primary is the row with the
  cleanest existing name. Two *non-identical* renderings of the same drawing
  (a re-encode, a published web rendering, a second scan) are not copies:
  name each independently, with a short descriptive suffix where the names
  would otherwise collide — `(scan 2)` for a second scan, `(web)` for a
  published web rendering.
- **90% rule for downloads.** A web file is only downloaded when its source
  page is unambiguously about the exact cave (the cave's own fiche or
  discovery page on the source site, or a Grottocenter document attached to
  that entrance). A name similarity is never enough. After download, verify
  the content shows the cave (or its system) before it enters the inbox;
  anything less is reported, not downloaded.
- **Nothing is destroyed.** Renames are reversible UPDATEs guarded on the
  expected old name; stars are per-file flags. No NAS file is ever moved,
  renamed or deleted.

## How the agent acts

**CLI route (the only route for writes).** One-off PHP scripts under `tmp/`
following the house bootstrap pattern:

```php
<?php
require_once __DIR__ . '/../lib/base/Bootstrap.php';
Bootstrap::boot();
```

Read state with plain SELECTs; write with **narrow atomic UPDATEs** —
`UPDATE topo_file SET filename = ?, updated = NOW() WHERE id = ? AND
filename = <expected>` — never with `$file->save()`: model save rewrites the
whole row, and the enrichment flow may be running concurrently (it validates
caves all day); a full-row save could clobber its `topo_cave_id` between your
load and write. A guarded UPDATE answers 0 affected rows when the name
drifted — report that, never force it. The location fields take the same
route: `UPDATE topo_cave SET location = ?, updated = NOW() WHERE id = ? AND
(location = ? OR location IS NULL)` — a `$cave->save()` here would race the
other run's description, notes or validated flag.

Dry-run by default, `--execute` flag to write (the `cleanup_*` house pattern).
See `tmp/topo_quality_apply.php` for the reference implementation: a mapping
of `file id => [expected current name, new name]` plus the star list.

**Reading the files.** Fetch with `Topo_Nas::create()` +
`fetch_to_file()` (one file per sha256 — duplicates are byte-identical, no
need to fetch twice; see `tmp/topo_quality_fetch.php`). Then locally:
`pdftotext -layout` for PDF text layers, `pdftoppm -png` + an image viewer for
scans (the scans have no text layer — read them visually), `pdfinfo` for page
geometry, `sha256sum` for duplicate checks, ImageMagick crops for sheet
footers (surveyor + year lines sit at the bottom edge).

**Concurrent enrichment runs.** The validated set is a moving target: the
enrichment flow (`doc/flow/topos-cave-enrichment.md`) keeps validating caves
while this flow works. That is fine — this flow is idempotent and
re-runnable. Re-check `validated = 1` at the start of a run and once more
before finishing; process caves that appeared in between with the same pass.
Never race the other run on the same cave's rows: a cave shows `validated = 1`
only after its enrichment finished, so its files are stable.

## Step 1 — Scope

Default scope: every `topo_cave` with `validated = 1` and `archived IS NULL`,
with their active files (`topo_file WHERE topo_cave_id = c.id AND archived IS
NULL`). Skip caves already processed by a previous run of this flow (their
files carry the house naming scheme and their star is set — the apply script's
name-drift guard makes re-running harmless anyway).

Caves without files contribute nothing here; they are exactly the ones the
web pass (step 4) looks at.

## Step 2 — Identify every file

Fetch one file per sha256 per cave and actually look at every one. For each
file decide what it *is*: a printed survey sheet (note its exact printed
title, the surveyor/club and the year — crop and zoom the footer if needed),
a guide fiche (the Belgian Cave Guide prints "CAVING IN BELGIUM: THE BELGIAN
CAVE GUIDE" + the cave name), a photo, a 3D model render. Group
byte-identical duplicates by sha256 and pick the primary of each group.

## Step 3 — Rename and star

**Naming scheme** (display names only, accents welcome — the NAS keeps its
ASCII-ish truth):

```
<Cave display name> - <what it is> (<source>, <year>).<ext>
<Cave display name> - <what it is> (<source>, <year>) (copy N).<ext>
```

- `<what it is>`: `fiche`, `plan`, `coupe`, `plan et coupe`, `plan de
  synthèse`, `coupe projetée`, `planche I - plan` (published sheet series
  keep their Roman numbering), `plan du réseau`, `vue d'ensemble`,
  `modèle 3D du réseau` — whatever the sheet itself says.
- `<source>`: the club/surveyor printed on the sheet (`SSN`, `GRSC`,
  `SC Avalon`, `CRS`) or `Belgian Cave Guide` for the fiches. Years only
  when legible.
- The extension stays the file's real extension; keep display names within
  one line and readable.
- Keep the cave's own display name as the prefix (`Wéron (Trou)`,
  `Église (Trou de l')`); a file that covers a *system* spanning several
  caves uses the system name as printed on the sheet
  (`Chawresse-Veronika (Système) - …`).

**Stars**: exactly one favorite per cave that has files. Prefer the complete
modern survey; the fiche when the surveys split or are absent. Set via
`UPDATE topo_file SET favorite = 1, updated = NOW() WHERE id = ? AND archived
IS NULL`; clear first (`favorite = 0 WHERE favorite = 1`) so a re-run stays
exact.

The star shows on the cave detail page and the public share page (yellow
star before the name, favorites sort first); the cave detail page has the
AJAX toggle button (`?action=favorite_toggle`, set-not-toggled like the
validated checkbox; admin also has the live validated toggle on
`/admin/cave` and the triage page `/admin/unvalidated`) — humans adjust by
hand from there.

## Step 4 — Web check for better topos

Per cave, especially the ones with **no files** or **only an old scan**:

1. **The cave's own fields first.** The same lookup answers the location
   question: Grottocenter's entrance record carries the commune (`city`),
   country and coordinates, and a club page names the commune in its opening
   line. Fill `topo_cave.location` (the commune/municipality) and `country`
   when they are empty or clearly wrong, and correct a coordinate only when a
   source puts the entrance very clearly elsewhere — not a rounding or datum
   difference. Guarded narrow UPDATEs, never `$cave->save()`; an uncertain
   coordinate is left untouched and noted, not guessed.
2. **Grottocenter first.** `https://api.grottocenter.org/api/v1/entrances/<gc_id>`
   (the entrance id is on the row) — its `documents[]` lists attached
   documents; `type: "Topographic Drawing"` entries with a
   `files[0].completePath` are downloadable topos. A download from GC is
   certain by construction (attached to that exact entrance). Compare the
   sha256 against the library's files — GC often hosts the *same* PDF a club
   published elsewhere; skip when identical, otherwise it is a candidate.
3. **The Belgian Cave Guide** (`scavalon.be/avalonnl/cib_tabel.htm` →
   `fiches/fichNN.htm`, 25 fiches). A fiche the cave lacks is a gain: print
   it to PDF with headless chromium (`--headless=new --no-sandbox
   --host-resolver-rules="MAP * ~NOTFOUND" --no-pdf-header-footer
   --print-to-pdf=…` after stripping `<script>` tags — the page's live
   scripts otherwise hang the print; letter-size output matches the
   library's existing fiche PDFs). Many fiches link `topoNN.htm` /
   `_pl.htm` / `_cp.htm` subpages with the survey scans as GIFs — download
   those when the cave has no survey at all.
4. **Club discovery pages** (scavalon `discov/*.htm`, SSN topotheque,
   club sites) for the specific cave; grab a topo image only when the page
   is dedicated to that cave.
5. Show caves (Han, Lorette-Rochefort, Remouchamps, Hotton) and
   restricted-access caves (Noû Bleû, Belvaux) rarely publish survey topos;
   a quick search each, then stop. Bibliography articles are not topos —
   note them in the report instead of downloading.

**Upload or inbox.** Verified downloads can now go through the write-capable
upload path (`/admin/upload` or `php util/bin/topos_upload.php --cave=<id>
--file=<path> --execute`) which writes `<root>/<Country>/<Province>/<Cave
display name>/<file name>` on the NAS and indexes the `topo_file` row
(`source = 'upload'`) linked to the chosen cave. Without NAS write access,
park them in **two places**, both mirroring the NAS tree
(`<Country>/<Province>/<Cave display name>/<logical file name>`), and do not
create `topo_file` rows — the NAS scan indexes them once they are on the
NAS:

1. **The server inbox** `util/tmp/topos-inbox/` — the run's merge-ready
   record, listed in the report (when using the upload flow instead, record
   the uploaded `topo_file` ids and paths in the report).
2. **The local Synology Drive folder**
   `/home/roanb/Documents/Topos/SynologyDrive/Speleo - Topo's/` (the agent
   runs on the user's machine, so the path is a plain local directory) —
   Synology Drive syncs it straight into `Speleo - Topo's` on the NAS,
   which makes the manual NAS copy step unnecessary. Copy the same relative
   tree there (`Belgie/<province>/<Cave name>/…`).

With the inbox route do NOT create `topo_file` rows for them: the NAS scan
does that after the sync. With the upload route the row is created by
`Topo_Scanner::index_file()`.

## Step 5 — The run report

One report per run in `doc/report/`, `YYYY-MM-DD-topos-quality-<n>.md`:
scope (validated count at start and end — the set grows while you work),
the rename table (old → new), the stars with the one-line why, the data
corrections (commune, country, entrance position — old → new with the
source; a coordinate that looked wrong but could not be settled goes under
"user actions needed"), the web findings per cave
(found-and-downloaded / found-but-already-in-library / nothing-certain-found
and why), and the inbox contents with the copy instruction. Honest failures
included (chromium hangs, unreadable footers, sources without files).

## Run order (recap)

1. Scope = validated caves + their active files; re-check mid-run.
2. Fetch one file per sha256; identify every file visually.
3. Rename via guarded narrow UPDATEs (dry run → execute); star one file
   per cave.
4. Web check per cave — the cave's own fields first (commune, country,
   entrance position; corrections via guarded UPDATEs and logged), then
   GC API → Belgian Cave Guide → club pages, 90% certainty, verified
   content, into the merge-ready inbox.
5. Run report; point the user at the report and the inbox folder — the
   files are already syncing to the NAS through the local Synology Drive
   copy, so no manual NAS step remains.
