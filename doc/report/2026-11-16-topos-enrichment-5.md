# Topos enrichment — 2026-11-16 (run 5: completion pass, all 242 visible caves validated)

## Scope and instruction
- Coordinator decision (2026-11-16): `validated=1` is the completion state for **all 242 visible (REQ-405) caves**; unresolved rigging/detail gaps stay logged in `doc/report/topos-enrichment-open-questions.md` instead of blocking validation.
- Descriptions must be entirely in English (proper nouns/technical terms may stay French).

## What was done

### 1. Re-evaluation of 5 previously-blocked caves (parallel subagents)
| id | Cave | Outcome |
| --- | --- | --- |
| 699 | On (Nouvelle grotte de) | **Validated** — destroyed-by-quarrying status sourced (SC Avalon `DISPARUE`, SSN); description states no visit/rigging applies; kept as historical record. |
| 8373 | Nutons (Trou des) | **Validated** — description extended (Walgrappe context, name-collision note, 1981 AGB2 pitch signal); rigging remains undocumented (shafts, no pitch data anywhere) — logged, does not block. |
| 9786 | Lesve (Abîme de) | **Validated** — location → Profondeville; **rigging list "SSN/GRPS 2004 survey"** (8 rows: R2/R4/R5, Grand Puits P14, R8, P7, P13; pitch depths from linked survey, rope lengths unpublished); files 189+190 linked; description completed (1910 descent, 2003 extension, RCAE 2026 foul air, 2023 near-incident). |
| 50 | Étang de la Villa des Hirondelles (Grotte de l') | **Validated** — figures corrected 748/30 → **389/24** (own fiche 427-120z; 748 was the combined Grotte-Mine+Étang figure); **rigging list "Via the Grotte-mine entrance (Regards 78)"** (P20 shaft downclimb, 8 m chimney free climb); full dive/siphon history added. |
| 9796 | Rouge-Thier (Chantoir du) | **Validated** — 729/66 confirmed via SC Avalon authoritative tables (fiche 22's 440/65 = superseded text, both attributed); new rigging row (post-S1 4–5 m step on 2 bolts, C7 2012); access chronology dated. |

### 2. Bulk validation of English-description leftovers (9 caves)
659, 1241, 1978, 1997, 6112, 7571, 8373, 9804, 10405 — descriptions already complete and English from earlier runs; `validated` set per coordinator decision. (6112/9804 Kin duplication and figure questions remain logged.)

### 3. Translation pass: 168 French-heavy descriptions → English
- Detection: French/English function-word ratio over all 242 visible caves → 168 caves flagged.
- Execution: 14 parallel batch subagents, 12 caves each (`/tmp/opencode/fr_chunk_0..13.json`, instructions `/tmp/opencode/translate_instructions.md`, scripts `tmp/translate_batch_*.php`).
- Rules applied: facts preserved 1:1, no invention, HTML structure + source links/attribution kept, `Html_Sanitizer::sanitize()`, `validated=1` per cave, no other fields touched.
- Verification: each batch re-read every cave from the DB (non-empty, no French sentences, links intact). The 20 caves still flagged by the heuristic were spot-checked — all false positives (short, proper-noun-heavy English texts).
- Aggregate findings logged as open questions: zero-figure placeholder rows (~16 ids), cave 232 name/commune mismatch, cave 9763 Grottocenter duplicate marker, kept-French citation titles.

### 4. Cave 522 Trou Qui Fume (Comblain-au-Pont) — was the only empty description
- Enriched inline from GC 161961 + Walloon fiche 492-128z: sinuous two-level 60° cave, 53 m above the Ourthe, three entrances, old concretioning + mondmilch, Roman bones/pottery (GRSC/CRSOA, identified by J.-M. Cordy), Tournaisian limestone; validated. No development figure exists in sources (depth 19 m).

## Final state
- **242/242 visible caves `validated=1`.**
- Rigging lists exist where sourced (9803, 9796, 9786, 50, 9801, 6112, 9804, …); file links unchanged this pass except 9786 (+189, 190).
- All descriptions are English (proper nouns excepted); sources and fiche links preserved.

## Known open items (see open-questions file)
- Kin duplication (6112 vs 9804), Lesve duplicate row 7844, suspected file-350 mislink (712 → 9786), zero-figure placeholder rows, cave 232 commune mismatch, Rouge-Thier cleaning-outcome and commune label, Nutons name collision — all documented in `doc/report/topos-enrichment-open-questions.md`.

## Files/scripts
- `tmp/translate_instructions.md`, `/tmp/opencode/fr_chunk_*.json`, `tmp/translate_batch_*.php` (+ dump/verify helpers)
- `tmp/enrich_522_quifume.php`, `tmp/enrich_699_validate.php`, `tmp/enrich_8373_nutons_v2.php`, `tmp/enrich_9786_lesve.php`, `tmp/enrich_recheck_cave_50.php`, `tmp/enrich_9796_revalidate.php` (subagent scripts)
- Report chain: 2026-11-16-topos-enrichment-{1,2,3,4,5}.md; open questions appended to `doc/report/topos-enrichment-open-questions.md`.
