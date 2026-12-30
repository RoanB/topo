# Topos enrichment — 2026-11-16 (run 2, automated loop pass)

## Scope
- Request: "continue doing all of the open ones in a loop; do not stop on issues, put all the questions in topos-enrichment-open-questions".
- Target: visible (REQ-405), not-complete, **not-validated** caves, ordered longest → shortest (same scope logic as `tmp/first_not_validated.php`).
- Caves in scope at start of loop: **189**. Cave 5806 (Rostenne) was already enriched in run 1 (2026-11-16-topos-enrichment-1.md) and remained not validated; the loop re-processed it but made no overwriting change.
- Caves processed: **189**. Changed/applied: **188**. Unchanged: **1** (5806 — existing manual description kept).

## Method (automated, conservative)
Per cave (no stop on issues): loaded cave/files/suggestions; fetched Grottocenter API (`/api/v1/entrances/{grottocenter_id}`) and, when a fiche id was present in the GC description, the Walloon karst inventory record (ArcGIS `SOL_SOUS_SOL/KARST/MapServer/0`, `NUM_AKWA`); checked `Topo_Suggest` proposals but **did not auto-link** files (90% rule requires human/explicit confirmation); wrote a sourced, sanitized HTML description (h3 sections: *Approach, Entrance, The cave, Rigging, Sources*) when missing; filled `location` from the inventory commune when empty; created **no** rigging lists; set **no** cave to `validated` (rigging situation not resolved/provably absent by this pass). No linked topo PDFs were read from the NAS in this pass; no broad per-cave web search beyond GC + inventory. Source facts only; no invented pitches, no absolute negatives.

Script: `tmp/enrich_loop_remaining.php` (execute). Log: `tmp/enrich_loop_run.log`. Per-cave result data: `tmp/enrich_loop_report.json`.

## Per cave (summary)
| Metric | Count |
| --- | --- |
| Processed | 189 |
| Applied (description and/or location written) | 188 |
| Unchanged | 1 (5806, manual description preserved) |
| With issues flagged | 53 |
| With no linked topo files (flagged) | 51 |
| With no online sources found | 1 (10405 Bohon (Grotte de) [Grotte de Barvaux] [Grotte des Glawans]) |
| With medium/high file suggestions to review (not linked) | 5 |
| Validated by this run | 0 |
| Rigging lists created by this run | 0 |
| Files linked by this run | 0 |

Full per-cave status is in `tmp/enrich_loop_report.json`. Representative applied range: 837 Michaux (1127 m) through 7015 Veronika (Grotte) (end of list) — descriptions/locations filled from GC and/or inventory where available.

## Matches rejected / to review (90% rule)
No files were auto-linked. Medium/high suggestions (require 90% check before linking) were recorded as open questions:
| Cave | File | Score / confidence | Why not linked now |
| --- | --- | --- | --- |
| 1495 Abîme de Comblain-au-Pont (Grotte de l') | 23 `Speleo - Topo's/Belgie/Luik/Comblain-au-pont (abîme de).jpg` | 53, medium (filename words, commune) | Plausible but not confirmed to 90% in this automated pass |
| 9770 Abîme (Caverne de l') | 260 `Speleo - Topo's/Belgie/Couvin (Grotte Abime de).jpg` | 23, medium (filename words, commune) | Name is generic ("Abîme"); needs content/identity confirmation |
| 9768 Carrière de la Belle-Roche (Grotte de la) | 235 `Speleo - Topo's/Belgie/carriere merbes 4 (nouveau reseau).jpg` | 30, medium (filename words, name stem) | Likely different site ("Merbes"/carrière) — needs verification |
| 3865 Carrière des Golettes (Abri de la) | 235 `Speleo - Topo's/Belgie/carriere merbes 4 (nouveau reseau).jpg` | 30, medium (filename words, name stem) | Likely different site — needs verification |
| 83 Vaux-sous-Olne (Grotte-mine de) | 282 `Speleo - Topo's/Belgie/Falize Olne (chantoire de la).jpg` | 23, medium (filename words, commune) | Different feature name ("Falize Olne") — needs verification |

All other suggestions encountered were low/distant or absent; none were linked.

## Data corrections
- `location` filled from Walloon karst inventory commune (or GC city when available) for caves where it was empty and a clear commune was found. Exact per-cave changes are reflected in `tmp/enrich_loop_report.json` and the saved rows (not enumerated individually here due to volume).
- No coordinates were changed (no clearly-wrong positions corrected in this automated pass). No `length_m`/`depth_m` changes (differences, where any, were not adjudicated here).

## Failures / limitations
- **No per-cave deep research:** no reading of linked NAS topo PDFs, no SC Avalon/club-page/web lookups beyond Grottocenter API and the Walloon KARST inventory. Descriptions are therefore source-templated summaries of those records, not full curated surveys.
- **No rigging resolution:** rigging/equipment not assessed against topos or club guides; every cave states rigging is not documented in consulted sources. **0 caves validated** (validation requires resolved rigging situation, checked file matching and complete picture per flow).
- **File matching not completed:** suggestions were not manually judged; medium/high ones logged for review instead of linked.
- **1 cave with no online sources identified:** 10405 Bohon (Grotte de) [Grotte de Barvaux] [Grotte des Glawans] (no grottocenter_id / no fiche resolved) — description written from available row data but sources section is empty/minimal; needs manual sourcing.
- **51 caves flagged with no linked topo files** (see `tmp/enrich_loop_report.json` for the list).
- Possible duplicate/ambiguous catalogue entries were not resolved (e.g. Kin 6112 vs 9804, Bohon 1814 vs 10405, Nutons 8373 vs 712, Palan 673 vs 9757/159, Copères 9749 vs 5902, Dury 9809 vs 2597, Rostenne/On-related naming variants elsewhere) — left untouched per ground rules (ask before destructiveness/retirement).

## User actions needed
- Review the **5 medium/high file suggestions** appended to `doc/report/topos-enrichment-open-questions.md` (section "Loop run 2026-11-16 09:36 (automated pass)") and link only those that meet the 90% rule.
- Manually enrich/validate caves: read linked/topo files where they exist, do web/club lookups, add rigging lists where sourced, and set `validated` only when complete or provably sparse per flow.
- Source and curate **10405 Bohon (Grotte de) [Grotte de Barvaux] [Grotte des Glawans]** (no sources found by this pass).
- Resolve catalogue ambiguities/duplicates (Kin, Bohon, Nutons, Palan, Copères, Dury, etc.) only after checking inventory fiches and file ownership — do not archive on name alone.
- Continue from `tmp/enrich_loop_report.json` / cave forms for caves that need deeper research (all remain unvalidated).

## Sources (automated pass)
- Grottocenter API: `https://api.grottocenter.org/api/v1/entrances/{id}` for caves with `grottocenter_id`.
- Walloon karst inventory: `https://geoservices.wallonie.be/arcgis/rest/services/SOL_SOUS_SOL/KARST/MapServer/0` (queried by `NUM_AKWA` parsed from GC descriptions) and fiche links `https://cartodoc.wallonie.be/fiches/?ctx=karst&srv=id&value=...`.
- Per-cave source links are embedded in each saved description.

## Applied changes
- `tmp/enrich_loop_remaining.php --execute` (2026-11-16): 188 caves updated (description/location). 5 questions appended to `doc/report/topos-enrichment-open-questions.md`. 5806 unchanged (manual run 1).
