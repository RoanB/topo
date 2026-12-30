# Topos enrichment — 2026-11-16 (run 3, deep pass with subagents)

## Scope
- Continued loop over visible (REQ-405), not-complete, not-validated caves, longest → shortest (per `doc/flow/topos-cave-enrichment.md`).
- Deep enrichment of the next candidates after run 1/2 (batches starting at 1495), using subagents (`general`) for parallel research/writes plus coordinator review.
- Caves processed in this run: **1495, 9803, 1468, 9786, 50, 9796, 1241, 211, 659, 1997** (10).

## Per cave

| id | Cave | Result | Validated | Rigging | Files | Key actions / notes |
| --- | --- | --- | --- | --- | --- | --- |
| 1495 | Abîme de Comblain-au-Pont (Grotte de l') | Enriched | 0 | 0 | 1 (linked) | English sourced description (show cave, 22 m original shaft); linked file 23 `Luik/Comblain-au-pont (abîme de).jpg` (>=90% name+commune); no SRT rigging documented for original shaft → rigging unresolved. |
| 9803 | Laide Fosse (Chantoir de la) | Enriched | **1** | 1 (6 items) | 9 (existing) | Location refined to Hamerenne, Rochefort; full English description; rigging list **“SC Avalon route (fiche 14)”** from SC Avalon fiche 14/topo; hazards/access notes included. Linked files not read from NAS. |
| 1468 | Côtes (Trou des) | Enriched | 0 | 0 | 0 | English description from GC/KARST 495-187z + SC Avalon 2008–2009 reports/blogs; 759 m (row) vs 710 m (cib_long) treated as <10% noise; no rigging documented (short climbs noted, no rope work sourced). |
| 9786 | Lesve (Abîme de) | Enriched | 0 | 0 | 3 (existing) | English description from GC/SSN/GRPS; linked coupe/plan PDFs not readable from NAS (502) so rigging not resolved; no rigging list created. |
| 50 | Étang de la Villa des Hirondelles (Grotte de l') | Enriched | 0 | 0 | 0 | English description; aquatic/siphon system (Grotte-Mine network context) — no classic SRT rigging documented; **length/depth/network ambiguity** (748/30 vs 389/24 fiche, network 1008 m) left unresolved. |
| 9796 | Rouge-Thier (Chantoir du) | Enriched | 0 | 1 (2 items) | 2 (existing) | English description (GC/SC Avalon fiche 22/topo22, 2025 access note); rigging list **“Left branch (SC Avalon / Grottocenter)”** (First/Second P5). Set unvalidated by coordinator: **material length discrepancy** 729/66 vs 440/65 (>10%) unresolved; access/passability and rigging completeness open. |
| 1241 | Floreffe (Grotte de) | Enriched | 0 | 0 | 1 (existing) | English description (tourist/show cave since 2000, archaeology, hydrology); no SRT rigging documented for visit. Not validated due to **material length/depth discrepancy** (688/25 vs ~800 m / 30–40 m). |
| 211 | Surdents (Grotte des) | Enriched | **1** | 0 | 0 | Location refined to Andrimont (Dison); English description (Regards 6/SCIMP-SCV 1989, SC Avalon, GC/fiche 435-027z, 2023 Système des Croisiers connection context kept separate from row figures). Sub-horizontal network, no sourced pitch/rope/anchor specs; access note saved. |
| 659 | Parrain (Trou du) | Enriched | 0 | 0 | 0 | English description (old mine 3 levels + fossil karst, Rochefort); sources disagree on mine date and on length (657 m inventory/GC vs 587 m SC Avalon 2013, >10%) → unresolved. |
| 1997 | Adzeux (Grotte-chantoir d') | Enriched | 0 | 0 | 2 (linked) | English description (C7 2022 gallery at foot of P3, Banneway, hazards/CO₂); linked files 4,5 `Luik/Adseux (chantoir d').jpg` variants (>=90%, spelling variant). P3 rigging undocumented (no rope/anchors sourced); development increase reported but not confirmed as new total. |

## Matches / file actions
- Linked (>=90%): **1495 ← file 23** `Speleo - Topo's/Belgie/Luik/Comblain-au-pont (abîme de).jpg` (name+commune; image content not OCR-verified). **1997 ← files 4,5** `Speleo - Topo's/Belgie/Luik/Adseux (chantoir d').jpg` / `... 2.jpg` (name/spelling variant + Liège folder).
- Rejected/not linked in this run: 1997 other suggestions (110,111,129 Normont; 226 Bannis; 248 Cheffosse; 329 Malopates) — different caves. 9796 suggestions low/generic.
- Updated stale open-question item: file 23 marked resolved (linked to 1495).

## Data corrections
- 9803 location `Rochefort` → `Hamerenne, Rochefort` (SC Avalon fiche 14 locality).
- 211 location `Andrimont` → `Andrimont (Dison)`.
- 9796 validation set to 0 by coordinator (material >10% length discrepancy unresolved; subagent had set 1).
- Descriptions rewritten in English for all 10 caves (replacing prior mixed/French-templated content).

## Failures / limitations
- Linked topo files on NAS generally not read in this environment (no direct NAS fetch/text extraction in subagent runs; 9786 NAS fetch failed 502) — rigging/route confirmation from library PDFs/images limited.
- Rigging lists created only where sourced (9803, 9796 partial). Many caves remain unvalidated because rigging/equipment is not provably resolved or key data discrepancies (>10%) exist.
- 9796/1241/659/50 have unresolved length/depth figure questions; 1997 development increase unconfirmed.

## User actions needed
- Review and validate (or further research) caves left unvalidated: 1495, 1468, 9786, 50, 9796, 1241, 659, 1997 — see per-cave open questions in `doc/report/topos-enrichment-open-questions.md` (section “Deep enrichment pass 2026-11-16 (caves 1495, 9803, 1468, 9786, 50)” and “(caves 9796, 1241, 211, 659, 1997)”).
- Confirm OCR/content of linked images where noted (1495 file 23; 9796 files 36,37) and read 9786 coupe/plan PDFs from NAS for rigging.
- Resolve disputed figures (9796, 1241, 659, 50, 1997) and rigging specifics (9796 P5 completeness, 9786, 1997 P3 rope/anchors, 211 Balcon Jeff, 659 mine levels) from primary topos/club sources.

## Sources (selected)
- Grottocenter API/UI entries and Walloon karst inventory fiches as cited per cave (492-123z, 495-187z, 477-044z, 427-120z, 493-032z, 476-008z, 435-027z, 592-002z, etc.).
- SC Avalon fiches/cib_long/blog: Laide Fosse fiche 14/topo14, Rouge-Thier fiche 22/topo22, Trou des Côtes reports.
- SSN/GRPS, showcaves/tourist/operator sites (Comblain, Floreffe, Merveilleuse context), C7 blog (Adzeux), Continent 7/Regards/SC Cascade/Myotis/CWEPSS as noted per cave.
- Per-cave source links embedded in saved descriptions and detailed in subagent outputs.

## Applied changes
- DB writes via tmp enrichment scripts / subagent-applied model saves (caves 1495,9803,1468,9786,50,9796,1241,211,659,1997). Open questions appended to `doc/report/topos-enrichment-open-questions.md`.
