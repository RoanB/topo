# Topos enrichment — 2026-11-12 (run 2)

## Scope
- Request: "run a test for this one as well, use the whole flow" → cave
  **2621 — Église (Trou de l') (Mont)**, full flow.
- Caves processed: 1 — fully done 1.

## Per cave
| Cave | Files linked | Description | Rigging lists | Validated | Issues |
| --- | --- | --- | --- | --- | --- |
| Église (Trou de l') (Mont) | 10 (already linked by the auto matcher; 0 new, 0 rejected candidates) | written (h3 sections, sanitized) | Normal route (3 rows) + Optional rope lines (5 rows) | yes | coordinate mirror discrepancy and unexplained P6 noted to the user |

## Matches rejected (90% rule)
| File | Considered for | Why rejected |
| --- | --- | --- |
| — | — | No suggest candidates and no unassigned file naming "eglise" (filename or path). All 10 cave-owned files were already linked. |

## Notes (cave 2621) — what went where
- **Cave notes (to-check only, per the Step 6 bar):** the coordinate mirror
  discrepancy (stored/GC 156050 vs Grotto Map's GC 10631, ~150 m apart), the
  survey datum (Niveau 0 = seuil de déversement 199.24 m vs entrance
  193.34 m), and the unexplained P6 on the Van de Voorde surveys.
- **Kept out of the notes (run-report only):** the 1948 vs 1950 discovery-date
  tension, the 2017 rescue incident, the sewer history and pollution detail
  (in the description where relevant), the vandalised Étroiture du Babydoll,
  and the file duplicates below.

## Data notes
- **Duplicates:** the 10 linked files are 5 distinct documents; the fiche
  (×4) and two of the JPG surveys (×2 each) are byte-identical copies. Left
  untouched per the ground rules.
- **Length/depth match:** 1065 m / 78 m confirmed by the Avalon guide, the
  Avalon system article (78.1 m re-measured from the seuil de déversement)
  and the Grotto Map mirror. The Grottocenter API row itself has empty
  length/depth fields and a null altitude — the stored values come from the
  Avalon/Grotto Map figures.
- **Rigging:** fully documented in the sources this time — the guide's
  normal route (fixed steel ladder on the 7 m entrance pitch, optional 15 m
  rope, beginner belay spots from the system article) plus four optional
  lines on fixed P-hangers (15/35/15/20 m) and the Galerie Infernale
  traverse (15 m, 5 broches). No absolute negatives were written; the
  "needs no ropes" claim is scoped to the guide's normal route.
- **Validated justification:** description written, rigging resolved from
  documented sources, file matching decided, no guess-based choices.

## Failures
- None this run. The reusable scripts from run 1 worked as-is
  (`tmp/enrich_cave_state.php`, `tmp/enrich_fetch_cave.php`); local
  `pdftotext` handled the fiche, the survey JPGs were read visually.

## User actions needed
- Review the cave form: `/topos/settings?action=cave_edit&topo_cave_id=2621`
  (description, rigging cards) and the public page `/topos/share?uuid=…`.
- The three to-check items in the cave notes (coordinates, datum, P6).
- Decide whether the duplicate files should be archived (human call).

## Sources
- Linked topos (fetched from the NAS): Van de Voorde plan + coupe (P7/P6,
  datum notes, IGN benchmark 206.30 m), coupe redraw by Paul De Bie & SC
  Avalon (1993), SC Avalon fiche printout (guide no. 07).
- Web: SC Avalon guide no. 07 (scavalon.be); SC Avalon Eglise–Dury system
  article; Grottocenter API entrance 156050 (incl. Géoportail fiche
  53/4-040); Grotto Map mirror; UBS keys page; Mont-Village chronicle; GSC
  Charleroi trip reports (2016, 2021); quefaire.be (2016 discovery event);
  Sudinfo (2017 rescue).
