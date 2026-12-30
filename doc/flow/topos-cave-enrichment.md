# Topos cave enrichment flow

Agent workflow (run like a skill — say "enrich the topos caves" and follow this
file top to bottom). It enriches `topo_cave` rows: links the files the auto
matcher could not, writes an English rich-text description from the cave's
topos PDFs plus a web lookup, builds the rigging lists from the same sources,
sets the validated flag and reports what happened.

Spec of record: `spec/spec-architecture-grotto-index.md` (REQ-405 visibility,
REQ-501 description/validated, REQ-502/503 rigging lists, REQ-305 link
refusals). This flow only *uses* the existing endpoints and models — it
changes no schema and no module code.

---

## Ground rules

- **English only.** Every generated text (description, rigging rows, notes
  summary, report) is written in English, regardless of the source language.
- **No absolute negatives.** A single source's negative claim is never
  generalized into an absolute statement about the cave. Never write "no
  ropes required anywhere", "no other rope work", "no rigging in this cave"
  or similar anywhere — not in the rigging list, not in the description.
  Scope and attribute the claim instead: "the SC Avalon guide notes an
  optional 15 m handline for the Trompettes drop". Silence is not a
  statement: the rigging section lists what the sources document, and
  whatever they omit stays omitted, unclaimed.
- **Never invent.** Description and rigging data may contain only facts found
  in the cave's linked topos files, the Grottocenter values already stored on
  the row (coordinates, depth, length) or the web lookup. A number that no
  source states is a gap, not a guess — it goes to notes/report instead.
- **Location and coordinates are data too.** While validating a cave, fill
  `topo_cave.location` (the commune/municipality, e.g. "Rochefort") and
  `topo_cave.country` when the sources make them clear — they are what the
  filters, the map and the folder match use to tell similarly named caves
  apart. A coordinate that is **very clearly** wrong (the entrance is
  somewhere else entirely, not a rounding or datum difference) is corrected
  in the same pass; a merely approximate fix is not touched. Every
  correction goes into the run report as old → new with its source, and a
  coordinate that cannot be confirmed keeps the cave off `validated`.
- **90% rule for links.** A file is only linked to a cave when the match is
  at least 90% certain: two independent signals agree (filename/path tokens
  against the cave name, the commune or country folder, the file's own
  content naming the cave) and nothing contradicts. Anything less stays
  unassigned and is logged in the report.
- **Length differences under 10% do not matter.** Sources disagree on a
  cave's development all the time. Measure the difference against the row's
  figure: **under 10% it is survey noise, not a discrepancy** — keep the row's
  value, write no notes line about it and do not hold the cave back from
  `validated` because of it (5600 m vs 5651 m, 1000 m vs 1061 m, 3723 m vs
  3753 m are all noise). From 10% up it is a real question: prefer the newest
  dated survey, log old → new in the report when overwriting, and leave the
  cave unvalidated while the figure stays unresolved. The threshold is about
  **length**; a depth difference of a metre or two is likewise survey
  rounding, but a depth no source states at all is still a gap (see *Never
  invent*).
- **Never link across a country folder.** The catalogue is Belgian: a file
  under `Frankrijk/`, `UK/`, `Zwitserland/`, `Slovenie/`, … belongs to a cave of
  that country and can never be a topo of a Belgian cave, however well the
  names rhyme (a Swiss "Réseau de la Combe du Bryon" is not the Belgian
  "Réseau de Frênes"). A generic head ("Grotte de", "Réseau de", "Source du")
  is not a name signal either. When you find such a link, detach it with
  `util/bin/topos_detach_foreign_links.php` (preview, then `--execute`): it
  clears the link and records the refusal, so no scan or re-link run can put
  it back.
- **Nothing is destroyed.** The flow links files, writes text, creates
  rigging lists and flags caves. It never archives caves, never deletes
  rigging lists, never overwrites a substantial hand-written description
  without asking the user first.
- **One cave at a time.** The unit of work is one cave: research, write,
  verify, flag — then the next. The report is written at the end of the run.
- **Ask before destructiveness.** If a decision would archive something,
  unlink a file another cave owns or replace curated text, stop and ask. A
  row that looks like a duplicate is not yet one: two rows a few dozen metres
  apart with similar names can be two inventoried features (the Trou Wéron and
  its *Chantoir amont*, the Chawresse system's Veronika entrance and the
  *Veronika* cave in its own right). Count the cave's fiches in the Walloon
  karst inventory before proposing a retirement — one fiche means a twin, two
  mean two features — and check what files the row carries, so retiring it
  never requeues a topo.

## How the agent acts

Two routes, both allowed; use the CLI route for the writes (no web session
needed) and the web URLs to verify the result the way the user sees it.

**Subagents are allowed.** The main agent owns the decisions and the writes;
delegate the read-heavy fan-out to subagents (`explore`/`general`) — e.g.
scanning unassigned-file candidates against cave names, reading the fetched
PDF text layers and extracting candidate rigging/description facts, or web
lookups per cave. Every subagent gets the ground rules verbatim (English only,
never invent, 90% rule) and returns notes; the main agent still performs every
write through the CLI route itself. One cave at a time still applies: parallel
subagents may research *different caves*, never share the same cave.

**CLI (preferred for writes).** Small one-off PHP scripts under `tmp/`
following the house bootstrap pattern:

```php
<?php
require_once __DIR__ . '/../lib/base/Bootstrap.php';
Bootstrap::boot();
```

Then use the models directly:

| Action | Call |
| --- | --- |
| Load a cave | `Topo_Cave::get_by_id($id)` |
| Caves in scope | validated / triage filters (see `/admin/unvalidated`), plain `SELECT` on `topo_cave` |
| Link a file | `$file->topo_cave_id = $cave->id; $file->save();` + `Topo_Link_Archive::remove($file->id, $cave->id)` |
| Link a file to an extra cave | `Topo_File_Cave::link($file_id, $cave_id)` (remove: `Topo_File_Cave::unlink($file_id, $cave_id)`) |
| Save description | `$cave->description = Html_Sanitizer::sanitize($html); $cave->save();` |
| Create rigging list | `new Topo_Rigging_List()` → `topo_cave_id`, `name`, `auto_generated = 1`, `save()` (name unique per cave) |
| Fill rigging rows | `$list->set_items($rows)` — delete + insert in one transaction |
| Fill location / country | `$cave->location = 'Rochefort'; $cave->country = 'Belgium'; $cave->save();` |
| Correct wrong coordinates | `$cave->latitude = 50.1667; $cave->longitude = 5.2167; $cave->save();` |
| Flag validated | `$cave->validated = 1; $cave->validated_at = date('Y-m-d H:i:s'); $cave->save();` (or use Approve on `/admin/unvalidated`) |

Sanitize every description through `Html_Sanitizer::sanitize()` exactly like
the web form does — the field renders `|raw` on the public share page.

**Web (verification + the user's own review).** All of the above exists as
endpoints, useful to eyeball the result: admin cave form
`/admin/cave?action=edit&topo_cave_id=X` (description WYSIWYG,
validated checkbox, rigging card, files/suggestions), triage page
`/admin/unvalidated`, review queue `/admin/unassigned`, cave detail
`/cave/<uuid>` (suggested files card, `?action=suggest_link`), share page
`/share?uuid=…`. Upload new topos via `/admin/upload` or
`php util/bin/topos_upload.php --cave=<id> --file=<path> --execute`.

**Reading the topos files.** `Topo_Nas::create()` gives a client with
`fetch_to_file($relative_path, $destination)` (credentials from the gitignored
`config/environment.php` `nas` block). Fetch a file to `tmp/`, then
`pdftotext -layout file.pdf -` for the text layer. Scans without a text layer
cannot be read — fall back to the web lookup and note the gap.

**Web lookup.** Web search on the cave name (+ commune, + "grotte"/"cave"/
"grot", + "rigging"/"topo"). Good sources: Grottocenter, club pages, regional
caving sites. Cross-check depth/length against the row's values; a mismatch is
worth a notes entry, not a silent overwrite. Harvest the commune (and the
country, when the row has none) and the entrance position in the same lookup:
a clear commune is written to `location`, and coordinates the sources place
clearly elsewhere are corrected — every correction old → new in the report.
Cross-checks follow the 10% materiality rule: a length difference under 10%
is survey noise and gets no notes line at all.

**Where the numbers actually come from.** A Grottocenter record authored by
the account *Géoportail de la Wallonie* is an echo of the Walloon karst
inventory, not an observation — and it can be a **duplicate entrance** for a
hole Grottocenter already carries (this pass found two: a 2026 Géoportail
point 150 m off the surveyed Trou de l'Église entrance, and one 10 m off the
Chantoir Dellieux). Never treat such a record as a second source, and check
which entrance a row really points at before trusting its coordinates. The
reference for speleometry is the club's own table — SC Avalon's *langste /
diepste grotten van België* (`scavalon.be/avalonnl/cib_long.htm`, maintained
by Paul De Bie after J.-L. De Bock), which gives each network's development
and dénivellation with the survey and the divers named; the deepest table
splits dry bottom from diving (`128 | 0 | −80 | −128` reads total, above
entrance, dry, with diving). For the inventory itself, the `cartodoc.wallonie.be`
fiche pages render as an empty JavaScript shell — the public ArcGIS service
behind them (`geoservices.wallonie.be/arcgis/rest/services/SOL_SOUS_SOL/KARST/MapServer`)
answers, and it also holds the hydrology (loss → resurgence, traced or
`hypothétique (pas de traçage)`). Grottocenter's UI is a shell too: use
`api.grottocenter.org/api/v1/entrances/{id}`. A figure whose only source is
the inventory is *sourced*, not *confirmed* — say so in the notes.

**Re-read before you write.** Anything that reaches a row through a research
pass (a subagent, a summary, a note from an earlier run) is confirmed at the
page or fiche it claims before it is stored: a depth, a date, a name or a
quote that no opened source states is a fabrication, and one invented number
in a curated row costs more than the gap it filled. This pass had to withdraw
four such claims — a 5 m depth nobody states, a "minimum 600 l/s" no source
publishes, a discovery year the discovering club contradicts, and an
inventory record that does not exist.

---

## Step 1 — Choose the caves

Default scope: the **unvalidated active caves** on `/admin/unvalidated`
(priority ordered: files first, then length ≥ 20 m, data quality > 35, then
name). Narrow or expand with the triage filters (free text, country, files,
likely-interesting).

- The user may narrow the scope in the request ("only the Caves of Rochefort")
  — the user's list wins.
- Skip caves already carrying the full result of this flow: a non-empty
  description **and** at least one rigging list **and** `validated = 1`.
  Those are done; re-doing them wastes the run. Unless the user explicitly
  asks for a refresh.
- A cave whose description already holds substantial curated text is handled,
  but **ask before replacing it** (ground rule).
- Write the final scope into the report (count + names) before touching data.

## Step 2 — Match the unassigned files (≥ 90%)

For the caves in scope, work the files the auto matcher left behind:

1. List the unassigned rows: `topo_file WHERE archived IS NULL AND
   topo_cave_id IS NULL` (`Topo_File::count_unassigned()` for the size). The
   review queue `/admin/unassigned` shows the same rows with
   country filters.
2. For each cave, get the tolerant candidate ranking from
   `Topo_Suggest::suggest_for($cave)` — it proposes far beyond the strict
   matcher, with a very likely / possible / distant badge.
3. Judge each candidate with the 90% rule. Strong signals: the cave name (or
   a clear alias) as a path or filename token, the commune/country folder
   matching the cave's location, the cave appearing inside the file's text
   (open the file and check when the name is generic like "Topo", "Plan" or
   a number). Weak-but-usable: date or surveyor correspondence with other
   files already linked to the cave.
4. Link what passes: set `topo_file.topo_cave_id` and lift any earlier
   refusal of the pair (`Topo_Link_Archive::remove`), mirroring the web
   actions `/admin/unassigned?action=save` / cave detail `?action=suggest_link`.
5. Never move a file that already belongs to another cave; never link an
   archived file. A proposal is never worth a steal.
6. **A file can cover several caves.** The primary link stays single-cave
   (`topo_file.topo_cave_id` — the scanner and the matcher work on it), but
   a file documenting a system that spans several catalogued caves (a
   synthesis plan, a fiche covering both entrances, a system survey) is
   linked to the other caves with an additional manual link:
   `Topo_File_Cave::link($file_id, $cave_id)` (unique per pair, manual
   only — the scanner never writes there). Judge those links with the same
   90% certainty; a file covering a whole system is the normal case, a
   stray extra link is not.
7. Files that stay unlinked are **not refused** (refusals are only recorded
   on unlink); just leave them and list them in the report with the reason
   ("name too generic", "contradicts commune folder", …). The scan and the
   re-link sweep keep respecting manual assignments, so nothing is undone by
   leaving a file alone.

## Step 3 + 4 — Description, rigging lists and the location fields (same pass)

Do it in one research pass per cave: read, then write the description *and*
the rigging lists — plus the location fields — from the same notes.
Splitting them means reading the PDFs twice.

1. **Read** every file now linked to the cave (`pdftotext -layout` after
   `fetch_to_file`). Also open one file of a nearby commune when the cave's
   own files are scans without text — context beats silence.
2. **Web lookup** on the cave name + commune; harvest only facts: access
   roads/parking, entrance location and altitude, the cave itself (galleries,
   siphons, decorations, special hazards), depth/length, rigging.
3. **Fill the location fields.** Set `location` (the commune/municipality,
   e.g. "Rochefort") and `country` when they are empty or clearly wrong —
   sources name the commune plainly ("Grotte de Han, commune de Rochefort"),
   so this needs no guessing. Correct `latitude`/`longitude` **only** when the
   sources put the entrance very clearly somewhere else — a rounding
   difference, a datum shift or a source that merely disagrees is not a
   correction. Record every location/coordinate change in the run report
   (old → new, source); an uncertain coordinate stays untouched and the cave
   stays unvalidated.
4. **Write the description** in English, as HTML the WYSIWYG allowlist
   accepts (`p, br, strong, em, b, i, u, s, small, sub, sup, ul, ol, li,
   h2, h3, h4, blockquote, a, code, pre` — no tables, no images, no
   inline styles):

   - `h3` sections in a stable order: *Approach*, *Entrance*, *The cave*,
     *Rigging*, *Sources*.
   - Short paragraphs; `ul`/`ol` for enumerable facts (waypoints, pitches);
     `strong` for hazards (siphon, flooding, loose rock).
   - *Sources* lists the origin documents/websites as `a href` links.
   - Attribute claims from a single source, and never generalize a
     negative into an absolute (see ground rules).
   - Keep the tone of a survey description, not a travel blog.
   - Descriptions are published on the public share page and must never
     reference the catalogue or its storage: no "the row", "this row",
     "row N", "catalogue row/entry", "stored records", "kept on the row",
     or internal ids (topo_cave ids, Grottocenter entrance ids only as
     external source links). State facts and sources; when a retained
     figure must be named, write "X is kept" / "the catalogue carries X",
     never "the row keeps X".

   Save through `Html_Sanitizer::sanitize()`. The old plain-text value is
   replaced by this write — that is the point of the flow, but see the ask
   first rule for curated text.

5. **Write the rigging lists** (named, never versioned; one list per
   path/route the sources describe — "Central Part", "Number One", …):

   - Row fields: `section` (grouping text, e.g. a chamber name), `title`
     (the pitch, e.g. `C25`; the height is encoded in the pitch name — there
     is no `height_m` column), `rope_length` (free text,
     the real-world `2x35 m dynamic rope + all gear for artificial climbing`
     style), `material` (the source's `S`/`BR`/`An`-style codes), `note`.
     Optional `*_fr` / `*_nl` counterparts exist for every field.
   - **`rope_length` describes the rope only.** Lengths, diameter, type,
     doubling — never equipment or instructions: a fixed ladder, "rigged
     with", "advisable for beginners" and the like go in `note`, not here.
     When a source mentions a rope at a spot, write just the rope
     (`15 m`) and let the note say why it is used.
   - **Row notes hold route and context, not sources.** Do not repeat
     "per guide X" on every row — the source is named once, in the list
     name or the description's Sources section. The note says what the
     row's situation is (what is rigged, why, caveats).
   - Only what a source states. A cave whose sources give no rigging gets
     no lists — say so in the report, never fabricate a pitch.
   - **A rigging list holds the cave's pitches and rope work.** Every
     pitch/shaft the route passes (puits, P-labels) gets a row, even when
     it is free-climbable — the note then says so ("Free-climbable; no
     rope needed"). Non-vertical obstacles walked or squeezed without
     exposure (boulder slopes, rifts, crawls, narrowings) belong in the
     description, not in rows. A row without a pitch and without sourced
     rope is noise — don't create it.
   - **A negative rigging claim is a claim about one source's audience, not
     about the cave.** "No ropes are required" in a novice/tourist guide
     describes that guide's route, not the cave's rigging. It only counts
     as *provably absent* when every source consulted says so **and** the
     cave's usage evidence agrees. A cave that is described as an
     initiation/practice site (guided groups, club practice site, commercial
     guiding with harnesses) carries real-world rigging that no topo sheet
     documents — handlines, belays, rope lengths the sources will not list.
     In that case: no confident list, the rigging gap goes to the cave
     notes, and the user is asked for their knowledge before anything is
     written or validated.
   - Multiple sources disagreeing: prefer the topos PDF over the web page,
     note the discrepancy.
   - **Material stays terse.** Write anchors as `<count> <code>` with the
     expansion in parentheses: `5 BR (broches)`, `4 S (spits)`,
     `3 AN (amarrage naturel)`; `AS` is written as-is. When the count is
     unknown, write the bare code (`BR (broches)`). Never invent a count or
     a code expansion the source does not give.
   - Store via `Topo_Rigging_List` (`set_items($rows)`; create the list
     first with a per-cave-unique name). A list written by this flow sets
     `auto_generated = 1`, so the front shows the auto-generated warning
     until a human reviews it and clears the flag in the admin form.

## Step 5 — Set validated

`validated = 1` means *a human-checked mark*: this flow sets it when, for
that cave, the description is written, the rigging situation is resolved
(written, or provably absent from all sources), the file matching for the
cave is decided and the row's location fields are filled or checked — the
commune (`location`), the country and the entrance position, corrected on
the spot when a source clearly puts the cave elsewhere. It is the flow's
statement "nothing obviously missing for this cave".

Do **not** set it when: the topos files were unreadable scans with no web
coverage, a source contradicted another and the choice was a guess, the
entrance position is clearly wrong and no source pins it down (a
confidently corrected coordinate is fine — it is logged in the report),
depth/length disagree with every source and were left untouched (a length
difference under 10% is survey noise and never blocks validation, see the
ground rule), or the rigging "provably absent" rests on a single guide's negative claim while the
cave's usage evidence (initiation/practice site, guided visits, harnesses
provided) points at real rigging no topo documents. In those cases the cave
stays unvalidated and the reason goes to notes and report.

## Step 6 — Notes summary

`topo_cave.notes` is sanitized HTML edited in the same WYSIWYG as the
description (shown on the cave detail page only, never on the share page).
Append (never wipe what is there) **short one-line bullets in a list**, no
title and no date stamp — nothing like "2026-11-12 enrichment run:". Save
through `Html_Sanitizer::sanitize()`. The notes are **not a report of the
enrichment run**: only what is really important — contradictions between
sources, unverified statuses, questionable values on the row, access or
safety facts the user must act on. What was done, which sources were read,
the tooling and "interesting extras" belong to the run report only.

```
- Length/depth: row holds 4321 m / 75 m (Grottocenter), older guides give 1704 m / 56 m — kept the Grottocenter values.
- State of the mud blockage to the Nouveau Réseau: reported blocked in 2002; the 2022 UBS dig targeted reopening it; no source confirms the outcome.
```

Only real to-check findings, and only the important ones, kept as short as
the content allows. No restatement of what is already in the description,
no "Done" list, no narration of the run. When in doubt whether an item is
important enough: it goes in the run report, not in the notes. A length
difference under 10% is never a notes item (see the materiality rule), and a
notes line the user has since decided is *resolved*: the decision goes into
the description or the row, and the line is dropped.

The run **never stops on an issue**: open questions and remarks (contradicting
sources, unconfirmed values, data-model doubts, mislinks found) are logged
to `doc/report/topos-enrichment-open-questions.md` and the run continues.
The cave notes stay limited to really important items; everything else
lands in the open-questions file or the run report.

## Step 7 — The run report

Write one report per run in `doc/report/`, named
`YYYY-MM-DD-topos-enrichment-<n>.md` (`<n>` = 1, 2, … when the same day has
several runs). It is the record the user reads when the run is over — honest
about failures, never a highlight reel:

```markdown
# Topos enrichment — 2026-11-12 (run 1)

## Scope
- Request: "enrich the topos caves" → default scope
- Caves in scope: 41 (listed: …) — skipped 3 already complete (…)
- Caves processed: 9 — fully done 6, partially 3

## Per cave
| Cave | Files linked | Description | Rigging lists | Validated | Issues |
| --- | --- | --- | --- | --- | --- |
| Grotte du Petit Rosay | 2 (from 3 candidates) | written (h3 sections) | Central Part (5 rows) | yes | — |
| Trou du Renard | 0 | written | none — no rigging in any source | no | 1 unreadable scan |

## Matches rejected (90% rule)
| File | Considered for | Why rejected |

## Data corrections
| Cave | Field | Old → new | Source |
| --- | --- | --- | --- |
| Grotte du Petit Rosay | location | "" → "Rochefort" | SC Avalon topo title |
| Grotte du Petit Rosay | latitude / longitude | 50.2000, 5.1000 → 50.1873, 5.2341 | Grottocenter fiche |

Location and coordinate corrections made during the run live here (the
commune, the country, the entrance position); a coordinate that looks wrong
but could not be pinned down goes under *User actions needed* instead, and
keeps the cave unvalidated.

## Failures
- pdftotext on topo_2007_scan.pdf → no text layer (scanned images), OCR unavailable
- web lookup for "Trou du Renard" returned no independent source

## User actions needed
- Check the entrance altitude discrepancy on Grotte du Petit Rosay (notes updated; value in `topo_cave.elevation_m`)
- 3 unassigned files in review queue need a human eye (filenames too generic)

## Sources
- …
```

`Failures` lists what *failed* (tooling, sources, contradictions) — matches
the flow decided *not* to make live under their own heading, and cave-specific
issues repeat in the per-cave table so the row is self-contained.

---

## Run order (recap)

1. Ask/scope → the interesting caves by default; skip completed ones.
2. Match unassigned files per cave, ≥ 90% certainty, never steal.
3. Per cave: read topos + web lookup → description (English, HTML, sanitized),
   rigging lists and the location fields (commune, country, entrance
   position — a clearly wrong coordinate is corrected and logged) from the
   same research pass.
4. Flag `validated` only when the cave's picture is complete or provably
   sparse.
5. Append the notes summary (sanitized HTML list, dated, to-check items).
6. Write the run report in `doc/report/` — failures included, every rejected
   match justified.
7. Point the user at the report and at the cave forms worth reviewing.
