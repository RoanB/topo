# Rigging regeneration procedure

Agent workflow for auditting and regenerating every `topo_rigging_list` from all
files linked to its cave. Use this when asked to "update", "regenerate" or
"verify" the rigging of a set of caves without changing the descriptions.

Spec of record: `spec/spec-architecture-grotto-index.md` (REQ-P09). Related
flows: `doc/flow/topos-cave-enrichment.md` (how topos facts are read) and
`doc/flow/topos-topo-quality.md` (file naming and duplicate sha256 groups).

## Rules

- **Every linked file is a source.** For each cave, collect the active primary
  `topo_file` rows (`topo_file.topo_cave_id = cave.id`) plus the active
  additional links (`topo_file_cave`). Do not use only the favorite or only the
  first file.
- **Group duplicates by sha256.** Identical files are read once. An image, a
  PDF and a DOCX with different hashes can still carry the same sheet: read
  all of them and treat the clearest copy as the visual reference.
- **Read the actual content.** Fetch each file from the NAS with
  `Topo_Nas::create()->fetch_to_file()`. PDFs: `pdftotext -layout`, render pages
  with `pdftoppm -png` when the text layer is empty or hides drawings. Images:
  inspect the image and run `tesseract` for printed labels. DOCX/XLS: unzip and
  read `word/document.xml` / `xl/sharedStrings.xml` or use LibreOffice. Scanned
  topos are drawings: read them visually, zoom at the labels and rope
  annotations.
- **Never invent.** A rope length, anchor count, pitch depth or name is only
  written when a linked file or a verified web source states it. Missing
  information stays empty instead of guessed.
- **Keep specific caving vocabulary in French.** `puits`, `ressaut`, `cheminée`,
  `diaclase`, `salle`, `galerie`, `méandre`, `goujons`, `broches`, `spits`,
  `coudée`, `amarrage naturel (AN)`, `étrier`, `désescalade` and similar field
  terms stay in French inside English rows, matching the existing lists.
- **Rows are the route's rope work.** Every actual pitch/shaft/climb on the
  documented route gets a row. Free-climbable obstacles can be listed with
  `Free-climbable; no rope needed.` in the note. Extract what the source says
  about rope length, anchors/material and route caveats; do not turn a single
  guide's negative claim into a claim about the whole cave.
- **One named list per documented path/route.** Keep the existing list names
  unless a source clearly shows the name is wrong. A cave with several
  independent routes may keep several lists. Only the existing lists in scope
  are regenerated; do not create duplicate lists for the same route.
- **Confidence flag.** For every list decide how certain the regenerated result
  is, judged over the whole list:
  - **>= 75% confident**: the linked files clearly describe the route and its
    rope work, and the rows can be stated without guessing. Clear the flag
    (`auto_generated = 0`).
  - **< 75% confident**: the sources are scans without readable rigging, only a
    summarized/secondary source, conflicting lengths, missing rope/anchor
    details, or rows are inferred. Set the flag (`auto_generated = 1`) so the
    front shows the warning badge and explanation.
  - Confidence reflects correctness of the rigging, not whether a pitch has a
    documented rope length. A complete route description without rope lengths is
    still >= 75% if the source itself is clear; a guessed length is never.
- **Human-verified lists stay first.** `Topo_Rigging_List::get_all_by_cave()`
  orders by `auto_generated ASC, name ASC`; lists without the flag always show
  before auto-generated ones in admin and on `/cave/<uuid>` and `/share`.
- **No destructive side effects.** Use `set_items()` to replace rows (delete +
  insert in one transaction) and `$list->save()` for the flag. Never archive a
  list here, never touch descriptions, files, coordinates or `validated`.

## Procedure

1. **Snapshot the scope** on the shared host (`ssh ssh.ethera.be`):
   - all lists `topo_rigging_list WHERE archived IS NULL` joined to their cave,
   - every list's current items,
   - all primary and additional active files per cave with `relative_path`,
     `filename`, `mime_type`, `size_bytes`, `sha256`, `favorite`.
   Record the count of lists, caves, unique files and zero-file caves in the run
   report before writing anything.

2. **Fetch the sources** to a host-local directory (`/tmp/rigging_fetch/`).
   Fetch one copy per `sha256`, keeping the original extension. The NAS client
   only exists in the shared-host PHP environment, so run the fetch script
   there via `ssh`, then copy the fetched directory locally or run extraction
   on the host. Skip existing files so an interrupted fetch resumes.

3. **Extract and read per cave.** Produce a per-cave reading pack: one text dump
   per unique file (PDF text, OCR text, DOCX/XLS text) plus rendered page images
   for visual inspection. Read every file for the cave before deciding rows.
   Cross-check duplicate byte-identical groups and near-duplicates. For large
   surveys, crop/zoom the route labels and anchor annotations; for Belgian Cave
   Guide fiches read the equipment paragraph and pitch table; for `équipé` /
   `equipeerfiche` docx/xls sheets read the rope list, anchors and notes.

4. **Draft the regenerated rows per list.** Use the existing row schema:
   `section` (grouping text), `title` (pitch/obstacle), `rope_length` (rope
   only, free text, e.g. `15 m`, `C25`, `2x35 m dynamic`), `material` (anchors,
   e.g. `5 BR (broches)`, `2 S (goujons)`, `AN`), `note` (route context,
   caveats, source attribution when sources disagree). Put caveats and
   uncertainties in the note. Write English rows; keep French caving vocabulary.
   Each file's facts must be traceable; if two sources conflict, keep the more
   reliable/topo source and note the conflict.
   **Translate every row into French and Dutch as well.** The database columns
   are trilingual (`section` plus `section_fr`/`section_nl`, `title` plus
   `title_fr`/`title_nl`, `material` plus `material_fr`/`material_nl`, `note`
   plus `note_fr`/`note_nl`); `rope_length` stays the same in every language.
   `set_items()` replaces the whole row, so a regeneration that writes only the
   English columns silently wipes existing translations and makes the front
   fall back to English. Translate every non-empty English field, keep empty
   fields empty, and reuse old `*_fr`/`*_nl` wording as a style reference when
   the English row is unchanged.

5. **Decide confidence per list and write.** Apply the 75% rule above. Write
   with a dry-run first:
   - dry-run prints list id, cave, list name, proposed rows, old rows and new
     `auto_generated` value;
   - `--execute` runs `$list->set_items($rows)`, sets `$list->auto_generated`,
     saves the list, and prints the old -> new row count and flag;
   - work list by list, or in small batches per cave; verify with a read-back
     query that rows, order and flag match the plan.
   Use guarded writes in date/flag updates where practical; the model methods
   are acceptable for item replacement because `set_items()` is transactional.

6. **Verify and report.** After the run:
   - re-read every list and assert non-empty rows where intended, correct
     ordering by `auto_generated ASC, name ASC`, and correct flags;
   - lint PHP/Twig and run the DB-free test suite when code changed;
   - write a run report under `doc/report/` listing per list: cave, list,
     files read, change summary, confidence and flag, gaps/conflicts, and any
     cave whose linked files alone were insufficient (zero-file caves).

## Zero-file caves and unscannable sources

A list whose cave has no linked files cannot be regenerated from files. Do not
invent content from memory: keep or minimally clean what exists, set
`auto_generated = 1` (confidence < 75%) and list the gap in the report. If a
web source is verified for such a cave, cite it in the note as in the
enrichment flow; otherwise the warning flag is the honest state.

## Common pitfalls

- `pdftotext` sometimes returns only a title on a scanned/drawn topo; render
  pages and read the drawing instead of concluding "no rigging".
- Layered PDFs often contain labels in vector text that `pdftotext -layout`
  preserves; search the whole dump for `P`, `C`, `R`, `S`, `BR`, `AN`, `spit`,
  `broche`, `corde`, `longueur`.
- DOCX/XLS equipment sheets (e.g. `equipeerfiche`) are often the only source
  of rope counts and anchor inventories; do not skip `application/octet-stream`,
  `application/vnd.ms-excel` or `.docx` rows.
- Belgian Cave Guide fiches are secondary summaries; use them as a cross-check,
  prefer the survey/equipment sheet for rope lengths and mark guesses low.
- Do not mark a clear, directly sourced list as auto-generated just because a
  source omits a rope length; only mark it when certainty is below 75%.
