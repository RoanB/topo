# Topos quality — 2026-11-16 (run 1)

## Scope
- Request: "for all validated caves run `doc/flow/topos-topo-quality.md`".
- Validated caves: **241 at run start and 241 at the end** — unlike the
  2026-11-12 run, no enrichment pass was validating in parallel, so the whole
  catalogue was processed in one sweep. 317 active `topo_file` rows (304
  unique sha256), 60 caves without files at the start.
- Method: every active file was fetched locally (one per sha256) and
  identified by 9 parallel inspection batches (PDFs via text layer, scans
  rendered and read visually, footers cropped/zoomed); renames and stars
  applied through guarded narrow UPDATEs with read-back verification
  (`tmp/topo_quality_apply_3.php`, dry-run first, one transaction, undo log
  in `tmp/topo_quality_undo_20261116_120130.json`).

## Renames (195 files, 168 caves)
House scheme `<Cave display name> - <what it is> (<source>, <year>).<ext>`,
every name taken from what the file itself shows (printed title, footer
surveyor/club, legible year — illegible years left out, never guessed).
Byte-identical twins named `(copy N)` after the cleanest primary. Aliased
cave rows use the readable core as prefix (`Mantô (Trou)`, not the full
`Mantô (Trou) [Manteau] [Manthot] [SSW-M23]` chain). Non-identical renderings
of one drawing get a descriptive suffix instead of `(copy N)`:
`(scan 2)` (Veronika 17, Sainte-Anne 10525) and `(web)` (Vilaine Source
10544, the 640x451 published rendering beside the large scan).

Notable corrections found by reading the sheets:
- `Beauregard (Souffleur de) - plan et coupe du système (GRSC 2007).tif` is
  plan only → renamed `plan du système`.
- `Hôtel (Trou de l') - plan de situation (SC Cascade, 2014).pdf` is actually
  the printed **system synthesis plan** "Dolines du Thiers des Falises" —
  both rows (Hôtel 10536, Muret 10537, same sha) now carry the system name.
- `Wéron (Trou) - coupe projetée … (copy 2)` lost its suffix — the twin it
  referenced is archived, the row is the only coupe left.
- The Dellieux fiche renamed to the system name `Wéron-Dellieux (Système) - fiche (Belgian Cave Guide).pdf`.
- Villers-le-Gambon route sheets named per their printed titles (bloc
  initiation / faces nord et est / faces sud et ouest / équipement /
  vue d'ensemble).

Full table: appendix A (cave id, file id, old → new).

## Stars (exactly one per cave)
151 stars set and 10 cleared by the batches + 5 set and 1 cleared in the
follow-up pass = **174 of the 186 caves that show topos carry exactly one
star**; the picks and their one-line whys are in appendix B. Rule applied:
complete modern survey > guide fiche (when surveys split or absent) > best
partial; byte-identical duplicates never share a star.

Deliberate exceptions:
- **Chawresse (Abîme de la) 9811** shows two stars — its own Vandersleyen
  1975 sheet plus the Chawresse-Veronika system fiche, whose star belongs to
  its primary cave (Veronika 9810) and shows here through the REQ-508 link.
- **12 caves stay unstarred on purpose** — every one of them holds only
  suspected-mislink files (appendix C); starring them would bless a file the
  row probably should not hold. They get their star when the files are
  re-attributed.
- Multi-star fixes: Bernard 9812 (kept the SSN montage), Charrues 9777
  (kept the SSN 1985 career plan), Église 2621 (kept the typed plan),
  Fourneau 1195 (moved to the SSN & SCUCL synthesis PDF), Sources inférieure
  9794 (moved to the WFS 1992 plan et coupe), Wéron 9793 (kept the De Bie
  plan, cleared the coupe "copy 2"), Béron Ry 6436 (moved from the small
  Briffoz sheet to the Dubois 1992-2007 synthesis), Fosse aux Ours 1210
  (kept the plan et coupe, cleared the doline situation plan).

## Data corrections
| Cave | Field | Old → new | Source |
| --- | --- | --- | --- |
| Wuinant (Trou) 10406 | latitude/longitude | NULL → 50.591944, 5.698333 | Wikipedia "Liste des cavités naturelles les plus longues de Belgique" (50°35′31″ N, 5°41′54″ E, Forêt/Trooz), corroborated by the Fond de Forêt coordinates ~50 m away (Wikimedia Commons category) |

Location and country were already complete on all 241 rows (filled by the
enrichment runs); no commune needed fixing.

## Web check (60 zero-file caves, 90% rule)
- **Grottocenter sweep over all 60 entrances** (`api.grottocenter.org/api/v1/entrances/<id>`):
  exactly one carries a downloadable `Topographic Drawing` — **Ferme du
  Trou d'Haquin A (Pertes de la) 5183**: the simplified redrawing of the
  whole Trou d'Haquin system ("Les limbrics, 1947-48 / CRS, 1964-67-69-71 /
  Coppenolle 1971-72"), downloaded, verified against the cave's own row
  (the pertes sit inside that system), placed in the inbox. The library's
  CRS sheet (file 175) is the original detailed survey, a different drawing —
  kept beside it. All other entrances: bibliography stubs or nothing
  (Han/Lorette/Belvaux/Noû Bleû class caves confirmed again as
  non-publishing).
- **Belgian Cave Guide completion** (25 fiches): the library was missing
  nine fiches — Béron Ry (n°3), Dury (n°6), Enfer-Fissures (n°8),
  Fosse aux Renards (n°9), Mantô (n°16), Ozer (n°18), Persévérance (n°19),
  Puits aux Lampes (n°20), Rouge-Thier (n°22) — all printed to PDF with the
  house chromium recipe (scripts stripped, network blocked, letter size,
  sizes 73–90 KB like the existing fiche PDFs). Ronsombeux (n°21) turned out
  to be already present under its raw name; Wéron-Dellieux (n°25) was
  already in the inbox from the 2026-11-12 run.
- **Fiche subpage survey scans** (`topoNN.htm` → `avalpict/toposgif/`):
  downloaded only for caves with no survey at all — the Trou Dury plan
  (with its rigging pitches), the Enfer-Fissures two-sheet system plan and
  the Fosse aux Renards coupe (11/92) — all verified visually.
- Cave 522 Qui Fume's two files are actually the **Furfooz** Trou Qui Fume
  (cave 1182) sheets; cave 1182's own 1963 original was renamed and starred.

## Inbox (merge-ready)
60 files total (13 from the quality pass, 22 from the deep-search pass, 25 from earlier runs), written to both mirrors per the flow — the server inbox
`util/tmp/topos-inbox/Belgie/…` and the local Synology Drive folder
`/home/roanb/Documents/Topos/SynologyDrive/Speleo - Topo's/Belgie/…`:

```
Namen/Ferme du Trou d'Haquin A (Pertes de la)/
    Ferme du Trou d'Haquin A (Pertes de la) - plan du système (Les Limbrics, CRS, Coppenolle 1947-1972).png
Namen/Dury (Trou)/
    Dury (Trou) - fiche (Belgian Cave Guide).pdf
    Dury (Trou) - plan.gif
Namen/Lampes (Puits aux)/
    Lampes (Puits aux) - fiche (Belgian Cave Guide).pdf
Luik/Béron Ry (Chantoir du)/
    Béron Ry (Chantoir du) - fiche (Belgian Cave Guide).pdf
Luik/Fissures (Grotte aux)/
    Enfer-Fissures (Système) - fiche (Belgian Cave Guide).pdf
    Enfer-Fissures (Système) - plan.gif
Luik/Mantô (Trou)/
    Mantô (Trou) - fiche (Belgian Cave Guide).pdf
Luik/Ozer (Trou)/
    Ozer (Trou) - fiche (Belgian Cave Guide).pdf
Luik/Persévérance (Grotte)/
    Persévérance (Grotte) - fiche (Belgian Cave Guide).pdf
Luik/Rouge-Thier (Chantoir du)/
    Rouge-Thier (Chantoir du) - fiche (Belgian Cave Guide).pdf
Luxemburg/Renards (Fosse aux)/
    Renards (Fosse aux) - fiche (Belgian Cave Guide).pdf
    Renards (Fosse aux) - coupe (1992).gif
```

**The NAS sync already did its job mid-run**: a scan at 12:38 indexed 11 of
the 13 (`topo_file` 10545–10553, 10556, 10557) and the folder-name match
linked them to their caves automatically; they were renamed/starred in the
follow-up pass (`tmp/topo_quality_followup.php`). The two Dury files
(10554/10555) sit in the review queue instead — see user actions.

## Archive import (user-supplied folder, 51 files)
The user provided `/home/roanb/Downloads/België-20261116T145238Z-1-001/België`
(51 files: topos, equipment fiches, training material, 3 reference books).

- All 51 copied into the Synology Drive sync tree (`Speleo - Topo's/…`) under
  the correct `Belgie/<province>/<cave>/` folders, mirrored to the server inbox.
- Scan (`util/bin/topos_scan.php`) indexed them all: **51 created, 45 matched to
  a cave** by folder-name match, 6 unmatched (the books and regulations, left
  in `nog te sorteren` for the review queue), 0 failed, 0 timed out.
- 10 files were byte-identical to existing library rows (Lesve coupe/plan,
  carrière grands malades, Haquin compil/desob, Trou Bernard montage ssn,
  charrues plan/coupe, RAC_Topo_1/2/3) — they got rows too; the
  duplicate-cleanup (REQ-306/307) retires those spares on the next run.
- **Rigging lists** created from the text-extractable equipment fiches
  (`tmp/topo_rigging_from_fiches.php`): Lesve "Plafonds (équipement, 2013)"
  (1 item), Laide Fosse "Équipement (2013)" (6 items), Wéron "Banquette
  Oblique (équipement, 2013)" (1 item), Haquin "Blokkensort/Cascades/
  Sentinelle (équipement, 2023)" (4 items) + "Trompettes-tyrolienne
  (équipement, draft)" (14 items). The image-only equipment fiches (diagrams)
  are indexed as `topo_file` rows but their content is visual and was not
  OCR-extractable (no tessdata language pack installed; Afrikaans OCR was
  tested as a fallback and is too noisy for the diagrams) — left for manual
  entry.

## User actions needed (mislinks — the quality flow reports, it does not unlink)
Same-content or same-name scans sitting on the wrong cave row; verify and
re-attribute (detach/link from the detail pages), then the unstarred caves
get their star:

| Cave row | Files | What the sheets actually show |
| --- | --- | --- |
| Abri (Grotte) 8440 | 112 | Trou Abri, Walzin/Anseremme (row says Lustin) |
| Araignées (Grotte des) 1947 | 6, 118 | Grotte aux Araignées / Grotte d'Oneux, Oneux-Comblain-au-Pont (row says Ben-Ahin) |
| Blaireaux (Trou des) 1826 | 229 | Trou des Blaireaux, commune de Vaucelles, Namur (row says Saint-Georges-sur-Meuse) |
| Carrière des Golettes 3865 | 128 | Carrière des Grands Malades / Beez article |
| Château (Trou du) 1586 | 244 | Trou du Château/Montrou/Rhinolophe, Bouffioulx (Hainaut) vs row Dréhance |
| Gatte d'Or (Grotte de la) 1163 | 252 | sheet prints "Commune de Furfooz" vs row Vieuxville |
| Mont (Chantoir de) 2541 | 304 | Chantoir de Normont, Arbre/Profondeville (SSN 1981) |
| Nutons (Trou des) 712 | 344–351 | all 8 sheets are *other* communes' Trou des Nutons (Forrières, Lustin, Sossoye, Thynes, Tohogne, Lesves, Flavion, Hamoir) — the known name-collision dump |
| Promontoire 9564 | 9307 | "Réseau du Promontoire, carrière de la Mandre, Causse de Sorèze" (France, SSCAV 2008) |
| Qui Fume (Trou) 522 | 10540, 10541 | Eco Karst 69/2007 sheet + Coen & Vandersleyen 1963 — the Furfooz cave (1182), not the Comblain-au-Pont row |
| Saint-Martin (Prise d'eau de) 5596 | 9339 | Igue de Saint-Martin, commune du Bastit (Lot, France) |
| Tassons (Trou des) 189 | 400 | sheet prints "commune de Fromelennes (Ardennes, FR)" vs row Treignes |
| Renard (Trou du) 477 | 373, 375, 376 | other communes' Trou du Renard (Ferrières/Malacord twin 889, Sprimont, Marche-en-Famenne); the row's own sheet (374, carte 54/3) is renamed + starred |
| Chien (Trou du) 1537 | 130, 131 | the Anseremme/Dinant Trou du Chien sheets — they belong to cave **9753** [SSW-C91], whose own SSN sheet (033, Courmont 1991) arrived mid-run and is renamed + starred |
| Diable (Trou du) 1410 | 271 | Trou du Diable "Malopates", commune d'Arbre (row: Falmagn(e)) |
| Dury (Trou) 2597 | 365 | Trou Pierre du Ry, Godinne |

Plus two catalogue findings:
- **Dury twin rows**: 2597 (gc 156074, location "Mont", no figures) and
  9809 (gc 10630, Yvoir, **386 m / 77 m** — exactly the guide's Dury figures)
  are the same chantoir. 2597 holds all the files; 9809 is the properly
  figured row. Merge/re-attribute as with the Dellieux twin, then the
  unlinked inbox pair (10554 fiche — near-duplicate of 2597's file 135 —
  and 10555 plan.gif, a distinct new document) can be linked.
- **Veronika 9810 name** still reads `Veronika (?)` (known open question).

## Deep-search follow-up pass (55 zero-file caves)
The quality pass above left 60 caves without files. A second pass searched them
through the club bulletin archives (Échokarst/CWEPSS, Regards/UBS, Écho de
l'Égout, SSN topotheque, SC Avalon), the Walloon AKWA karst topo layer,
Wikimedia Commons and targeted websearches, under the same 90% rule and content
verification. Grottocenter was re-verified as exhausted (no topographic
drawings at cave or entrance level for any of them).

**Result: 22 new topos downloaded and content-verified**, mirrored to both inbox
trees (now **60 files total** — 13 from the quality pass, 22 from this pass,
25 from earlier runs). Every download was opened and checked before landing.
The NAS scan will index them once synced; none has a database row yet, so no
rename/star work was done on them (that comes with the next quality pass).

Newly covered caves:
- Abîme de l'Agole 9755 — SSN 1964 coupe + Fontanari 2011 croquis (2 files)
- Chaffour (Grotte du) 1626 — AKWA plan (Polrot, 1995)
- Chalet (Grotte du) 1624 — ULg plan (1965)
- Chauvaux (Grotte de) 9739 — SSN 1961 plan + profils
- Fond des Cris (Grande Faille du) 1226 — Regards 42 (2002)
- Grotte de Rosée 9772 — 1910 plan (Van den Broeck, Martel & Rahir), Wikimedia
- Montfat (Grottes de) 9778 — Karstologia 40 (2002), plan + coupe
- Nutons (Trou des) 8373 — SSN 2004 plan + coupe (the Profondeville one)
- Piet (Perte) 9785 — AKWA plan (Boderans, Babeau & Radier, 2002)
- Ramioul (Grotte de) 512 — Regards 96 (2026) plan
- Rostenne (Chantoir de) 5806 — AKWA plan (S. Pire, GRPS, 2012)
- Surdents (Grotte des) 211 — Regards 6 (1989) plan + sections
- Tienne des Maulins (Grotte du) 9751 — AKWA plan (R. Demaret, CYRES, 1970)
- Trou du Bonheur 1780 — Spelerpes 2015-1 plan + Regards 82 (2016) fiche et plan
- Trou du Moulin 7571 — SSN 1960 coupe verticale
- Trou des Côtes 1468 — Regards 91 (2021) plan et coupe
- Vaux (Puits des) 84 — AKWA plan (Vandersleyen, 1961)
- Chantoir des Pins 6058 — AKWA plan (J. Simus, 2006)

Nothing-certain-found (33 caves, with the most useful leads):
- **Parrain (Trou du) 659** — a GRPS topography exists (myotis.be) but is not
  published; GRPS follow-up.
- **Michaux (Grotte) 837** — AKWA fiche cites "GRSC 2017 (coupes et plan)",
  club-internal, not online.
- **Isbelle (Grotte de l') 1019** — Speleo Flash n°141 (1983) carries the
  1983 dive-network topo; not online.
- **Bebronne (Grotte) 1876** — CWEPSS "Dossier scientifique" (2001c) likely
  carries a plan, not published.
- **Taureau (Trou du) 8912 / 9783** — Spéléo-Secours index lists
  `Taureau Lesve GRPS 2003`; GRPS pages are dead.
- **Chauvaux 9739** — AKWA cites a GRSC topo (2017) not published.
- **Copères (Trou des) 9749** — AKWA fiche exists but the topo layer returns 404.
- **Tienne des Maulins 9751** — AKWA fiche + Groenen paper (paywalled).
- **Turlurette 4414**, **Goffontaine 4143**, **Parrain 659**, **Grand
  Tricointe 9763**, **Tout le Monde 9764**, **Renard (Trou du) 9782**,
  **Émotions 1**, **X 12** — description-only sources, no survey.
- **Chat (Grotte du) 9741**, **Copères 9749** — AKWA topo layer dead.
- **Second Trou de l'Église 2622** — the SC Avalon fiche 07 has plan/coupe
  TIFs, but they belong to the main cave, not this chantoir.
- **On (Nouvelle grotte de) 699** — destroyed by quarrying (nothing exists).
- **Lorette-Rochefort 9752/411**, **Spy 9743**, **Goyet Supérieur 9761**,
  **Ramioul 512**, **Belle-Roche 9768**, **Merveilleuse 9769**,
  **Kanne 9754**, **Thure 9748**, **Naulette 9779** — show caves /
  archaeological sites / restricted marl caves; nothing published (quick
  search only, then stopped).
- **Étang de la Villa des Hirondelles 50** — private lake pond; nothing.
- **Pins (Chantoir des) 6058** and **Chantoir des Pins** — already covered.
- **Morville n°1 5627**, **Taureau (Trou du) 8912**, **Château (Trou du) 1586**,
  **Gatte d'Or 1163**, **Mont 2541**, **Tassons 189**, **Qui Fume 522**,
  **Saint-Martin 5596**, **Promontoire 9564**, **Parrain 659**,
  **Montfat 9778** (covered), **Palan 9757**, **Turlurette 4414**,
  **Goffontaine 4143**, **Tout le Monde 9764**, **X 12**, **Émotions 1**,
  **Rostenne 5806** (covered) — nothing published online.

Twin-row caves skipped (no search, flagged earlier):
- Bohon 10405 (twin of 1814, which has topos)
- Dury 9809 (twin of 2597, which holds the files)
- Grand Tricointe 9763 (marked as duplicate of #152686)

## Notes / honest failures
- Batch 8 initially dropped `(copy 2)` from Wéron 210 and transcribed three
  Contrastes filenames with `_` for `&` (the fetch sanitization) — caught by
  the apply script's drift/uniqueness guards and fixed before writing.
- Cave 1210's second star was caught by the post-state simulation, not by
  the batch; cave 1826's star was removed only when the follow-up inspection
  read the footer ("commune de Vaucelles").
- The "(scan 2)"/"(web)" suffixes for non-identical renderings are a naming
  convention refinement recorded in the flow doc.
- 11 footers were cut at the scan edge or faint; years/surveyors were
  omitted there, never guessed (Alexandre, Araignées 118, Bouvet, Chandelles,
  Neuville, Nys, Oneux, Picot, Ruines, Sécheval, Trotti, Steinlein,
  Vaux-sous-Olne).
- The `(copy 2)` suffix on Chat 61, Chien-withheld, Diable 269 and Dury 137
  marks visually identical re-encodes (not byte-identical) of the same
  sheet — treated as copies of one drawing.

## Scripts
`tmp/topo_quality_scope.php` (existing), `tmp/topo_quality_workload.php`,
`tmp/topo_quality_fetch.php` (existing, cached), `tmp/topo_quality_batches.php`,
`tmp/topo_quality_apply_3.php`, `tmp/topo_quality_followup.php`; batch JSONs
in `/tmp/opencode/quality_batches/` and results in
`/tmp/opencode/quality_results/` (ephemeral — the durable record is this
report's appendices).

## Appendix A — renames (cave id, file id, old → new)

| cave | file | old | new |
| --- | --- | --- | --- |
| 51 | 73 | `029_grotte de la vilaine source.pdf` | `Vilaine Source (Grotte de la) - plan (SSN, 1977).pdf` |
| 51 | 10544 | `Vilaine Source (Grotte de la) - plan (SSN, 1977).jpg` | `Vilaine Source (Grotte de la) - plan (SSN, 1977) (web).jpg` |
| 63 | 413 | `Victor (trou).jpg` | `Victor (Trou) - fiche et schéma des galeries (SC les Calcaires, 1967).jpg` |
| 83 | 412 | `Vaux-sous-olne (grotte de).jpg` | `Vaux-sous-Olne (Grotte-mine de) - plan et coupe (Leclercq).jpg` |
| 88 | 410 | `Vampire (grotte).jpg` | `Vampire (Grotte du) - plan et coupes (Desmedt, 1967).jpg` |
| 107 | 408 | `Trotti aux fosses.jpg` | `Trotti aux Fosses (Gouffre du) - plan et coupe (Vandersleyen).jpg` |
| 113 | 407 | `Trois Lumerottes (Grotte des trois).jpg` | `Trois Lumerottes (Grotte des) - plan et coupe (Van der Sleyen, 1960).jpg` |
| 131 | 404 | `Toubeau (grotte).jpg` | `Toubeau (Grotte) - plan et coupe (ESCM, 1988).jpg` |
| 194 | 399 | `Tartines (grotte des).jpg` | `Tartines (Grotte des) - plan et coupes (Desmedt, 1967).jpg` |
| 219 | 396 | `Strauss (grrotte) 2.jpg` | `Strauss (Grotte) - coupes projetées (SC Avalon, 1994).jpg` |
| 219 | 397 | `Strauss (grrotte).jpg` | `Strauss (Grotte) - plan (SC Avalon, 1994).jpg` |
| 220 | 394 | `steinlein (grotte).jpg` | `Steinlein (Grotte) - plan et coupe (Van der Sleyen).jpg` |
| 232 | 41 | `Sprimont (Grotte).jpg` | `Sprimont (Grotte) - plan et coupe (Vandersleyen, 1968).jpg` |
| 314 | 388 | `Salamandres (trou des).jpg` | `Salamandres (Trou des) - plan et coupe (Quinif, 1968-69).jpg` |
| 320 | 387 | `Sainte Marguerite Grandhand (grotte).jpg` | `Sainte-Marguerite (Grotte) - plan (Godissart J.).jpg` |
| 323 | 38 | `Sainte-Anne (Grotte) - plan, coupe et sections (SC Schaerbeek).jpg` | `Sainte-Anne (Grotte) - plan, coupe et sections (SC Schaerbeek, 1987).jpg` |
| 323 | 10525 | `Sainte-Anne (Grotte) - plan, coupe et sections (SC Schaerbeek) (scan 2).tif` | `Sainte-Anne (Grotte) - plan, coupe et sections (SC Schaerbeek, 1987) (scan 2).tif` |
| 327 | 386 | `Saint-Remacle (trou).jpg` | `Saint-Remacle (Trou) - plan et coupes (Desmedt, 1967).jpg` |
| 357 | 385 | `Ruines (Abîme des).jpg` | `Ruines (Abîme des) - plan.jpg` |
| 373 | 384 | `Rosiere (grotte de).jpg` | `Rosière (Grotte de) - plan et coupe (J. Dubois, 1965).jpg` |
| 376 | 383 | `Rosee (Grotte de).jpg` | `Rosée (Grotte de) - plan.jpg` |
| 378 | 382 | `Ronveau (trou).jpg` | `Ronveau (Trou) - plan (GSCD, 1979).jpg` |
| 414 | 381 | `Roche perdue (grotte de la).jpg` | `Roche Perdue (Gouffre de la) - coupe (GRHS).jpg` |
| 432 | 380 | `Robert (trou de ).jpg` | `Robert (Trou) - plan et profil (R. Delbrouck, 1966).jpg` |
| 460 | 378 | `Revogne (grotte de).jpg` | `Revogne (Grotte de) - plan et coupe (1956).jpg` |
| 473 | 377 | `renards (trou des).jpg` | `Renards (Trou des) - plan et projection verticale (M. Lemaire & R. Delescaille, 1970).jpg` |
| 477 | 374 | `Renard (trou du - commune de siasin).jpg` | `Renard (Trou du) - plan (P. Vandersleyen).jpg` |
| 520 | 371 | `Quinet (trou).jpg` | `Quinet (Trou) - plan et coupe (P. Vandersleyen, 1963).jpg` |
| 562 | 370 | `Porte Aïvi (grotte de la).jpg` | `Porte Aïve (Grotte de la) - plan et coupe (P. Vandersleyen).jpg` |
| 570 | 368 | `Pont d'arcole (grotte du).jpg` | `Pont d'Arcole (Grotte du) - plan et coupe (R. Vandersleyen, 1948-1955).jpg` |
| 601 | 366 | `pionnier (trou du).jpg` | `Pionnier (Trou du) - plan et coupes (De Block, 1954).jpg` |
| 610 | 364 | `picot (trou).jpg` | `Picot (Trou) - plan et coupe (R. Vandersleyen).jpg` |
| 611 | 363 | `Photophores (trou des).jpg` | `Photophores (Trou des) - plan et coupe (Franck & Suyvoet, 1970).jpg` |
| 621 | 361 | `Petit palm beach (grotte du).jpg` | `Petit Palm-Beach (Grotte du) - plan (Tasier, 1968).jpg` |
| 626 | 360 | `Petit Chalet (trou du).jpg` | `Petit Chalet (Trou du) - plan et coupes (M. Damlot & J.B. Schram, 1972).jpg` |
| 673 | 193 | `Palan (trou du).jpg` | `Palan (Trou du) - plan (J.-L. Nandancé, 1974).jpg` |
| 696 | 354 | `Oneux (grotte d').jpg` | `Oneux (Grotte d') - plan et coupes (1963).jpg` |
| 698 | 353 | `On (grotte de) - partie nord est.jpg` | `On (Grotte médiane de) - plan et coupe partie nord-est (P. Vandersleyen, 1965).jpg` |
| 700 | 352 | `Olloy sur viroin (grotte d').jpg` | `Olloy-sur-Viroin (Grotte d') - plan (A. Deau, SCFC).jpg` |
| 709 | 65 | `Nys (grotte).jpg` | `Nys (Grotte) - plan (CPL).jpg` |
| 738 | 343 | `Nouvelle carriere d'ainse (grotte de la).jpg` | `Nouvelle Carrière d'Aisne (Grotte de la) - plan et coupes (P. Vandersleyen, 1961).jpg` |
| 758 | 339 | `Neuville (grotte de).jpg` | `Neuville (Grotte de) - plan (A. Minet & R. Delbrouck).jpg` |
| 774 | 337 | `Nansnioule (Abîme de la).jpg` | `Nansnioule (Abîme de) - coupe (J. Godissart, CPL).jpg` |
| 781 | 10537 | `Muret (Trou du) - plan de situation (SC Cascade, 2014).pdf` | `Dolines du Thiers des Falises (Système) - plan de synthèse (SC Cascade, 2014).pdf` |
| 801 | 334 | `Montjardin (grotte de).jpg` | `Montjardin (Grotte de) - plan et coupes (F. Desmedt, 1967).jpg` |
| 815 | 332 | `Monceau (grotte du).jpg` | `Monceau (Grotte de) - plan et coupe (Naveau & de Batist, 1972).jpg` |
| 830 | 331 | `Mille pattes (grotte des).jpg` | `Mille-pattes (Grotte des) - plan (M. Batter, 1961).jpg` |
| 856 | 330 | `matignolle (caverne du bois de).jpg` | `Matignolle (Percée karstique inférieure de) - plan et coupe (R. Delbrouck, 1971).jpg` |
| 899 | 327 | `Mairiat (trou).jpg` | `Mairiat (Trou) - plan et coupe (Vandersleyen, 1961).jpg` |
| 913 | 324 | `Lutons (trou des).jpg` | `Lutons (Trou des) - plan et coupe (Vandersleyen, 1961).jpg` |
| 924 | 318 | `Louis (Trou) 2 .jpg` | `Louis (Trou) - plan et coupe (Hugo Gevaerts).jpg` |
| 924 | 319 | `Louis (Trou).jpg` | `Louis (Trou) - plan et coupe (Boy-scouts de Belgique, 1947).jpg` |
| 948 | 315 | `Lido (trou du).jpg` | `Lido (Trou du) - plan et coupe (Spéléo Club les Calcites, 1970).jpg` |
| 1006 | 309 | `Jeanne (Grotte).jpg` | `Jeanne (Grotte) - plan et coupe (A. Tilleux, 1966).jpg` |
| 1013 | 308 | `Jaminon (grotte).jpg` | `Jaminon (Grotte) - plan et coupe (1955).jpg` |
| 1043 | 10536 | `Hôtel (Trou de l') - plan de situation (SC Cascade, 2014).pdf` | `Dolines du Thiers des Falises (Système) - plan de synthèse (SC Cascade, 2014).pdf` |
| 1044 | 305 | `Hospice (grotte de l').jpg` | `Hospice (Grotte de l') - plan (SSSPA).jpg` |
| 1055 | 302 | `hiboux (trou des).jpg` | `Hiboux (Trou des) - plan et coupes (SCFC, 1969).jpg` |
| 1077 | 299 | `Heblon (grotte du).jpg` | `Héblon (Grotte du) - plan et coupe (Vandersleyen, 1961).jpg` |
| 1092 | 29 | `Ham (grotte de).jpg` | `Ham (Grotte de) - plan et coupe (SC Krypta, 1996).jpg` |
| 1117 | 297 | `Grande Eglise (grotte de la).jpg` | `Grande Église (Grotte de la) - plan (Vander Slagm.).jpg` |
| 1134 | 295 | `gobelet (trou).jpg` | `Gobelet (Trou) - plan et coupes (Spéléoclub Rochefortois, 1975).jpg` |
| 1138 | 294 | `Ginette (Grotte).jpg` | `Ginette (Grotte) - plan et coupes (Vander Slagm., 1960).jpg` |
| 1182 | 208 | `Trou-qui-fume (le).jpg` | `Qui Fume (Trou) - plan et coupe dessin original (M. Coen & P. Vandersleyen, 1963).jpg` |
| 1189 | 169 | `Freyr (grotte de ).jpg` | `Freyr (Grotte de) - plan et coupe.jpg` |
| 1195 | 86 | `055_abime du fourneau.pdf` | `Fourneau (Abîme du) - plan et coupe (SSN & SCUCL, 1965-1980).pdf` |
| 1215 | 286 | `Fontaine - valmont (grotte de).jpg` | `Fontaine-Valmont (Grotte de) - plan (J.C. Delaby, CSAR, 1973).jpg` |
| 1241 | 155 | `Floreffe (Grotte de).jpg` | `Floreffe (Grotte de) - plan et coupe.jpg` |
| 1243 | 284 | `Flone (Abîme de).jpg` | `Flône (Abîme de) - coupe développée.jpg` |
| 1287 | 153 | `Falmignoul (grotte de).jpg` | `Falmignoul (Grotte de) - plan et coupe (1946).jpg` |
| 1293 | 281 | `Faisan (trou du).jpg` | `Faisan (Trou du) - plan (Vandersleyen, 1956).jpg` |
| 1313 | 279 | `Espoir (Trou de l').jpg` | `Espoir (Trou de l') - plan et coupe (Quinif, 1970).jpg` |
| 1330 | 277 | `Epervier (grotte de l').jpg` | `Épervier (Grotte de l') - plan (C.S.V., 1969).jpg` |
| 1341 | 25 | `enfer (trou de l'enfer) - fiche.pdf` | `Enfer (Trou de l') - fiche (Belgian Cave Guide).pdf` |
| 1341 | 26 | `enfer (trou de l'enfer) - topo.pdf` | `Enfer (Trou de l') - plan du réseau (CRSOA, 1989-1991).pdf` |
| 1373 | 274 | `Drolenval (grotte de).jpg` | `Drolenval (Grotte de) - plan et coupe (Leclercq, 1956).jpg` |
| 1392 | 273 | `Docteur (grotte du).jpg` | `Docteur (Grotte du) - plan (Dubois, 1977).jpg` |
| 1405 | 272 | `Dieupart (grotte de).jpg` | `Dieupart (Grotte de) - plan et coupe (Desmedt, 1968).jpg` |
| 1410 | 269 | `Diable (trou du - commune de falmagne) 2.jpg` | `Diable (Trou du) - plan et coupe (Spekul, 1970) (copy 2).jpg` |
| 1410 | 270 | `Diable (trou du) 2.jpg` | `Diable (Trou du) - plan et coupe (Spekul, 1970).jpg` |
| 1448 | 264 | `Croix Gothique (grotte de la).jpg` | `Croix Gothique (Grotte de la) - plan (Paumen, 1968).jpg` |
| 1476 | 258 | `Corde (trou de la) 2.jpg` | `Corde (Trou de la) - coupe (Lecomte 1976).jpg` |
| 1476 | 259 | `Corde (trou de la).jpg` | `Corde (Trou de la) - plan et coupe (Lecomte).jpg` |
| 1482 | 24 | `Contrastes - Grotte - Luxemburg - Commune d'Izier - fiche & Topo.docx` | `Contrastes (Grotte aux) - fiche N°496-103 (SC Avalon).docx` |
| 1482 | 64 | `Contrastes (grotte aux).jpg` | `Contrastes (Grotte aux) - plan et coupe (SC Avalon 1994).jpg` |
| 1482 | 254 | `Contrastes - Grotte - Luxemburg - Commune d'Izier - fiche & Topo.docx` | `Contrastes (Grotte aux) - fiche (SC Avalon).docx` |
| 1482 | 255 | `Contrastes - Grotte - Luxemburg - Commune d'Izier - fiche & Topo.odoc` | `Contrastes (Grotte aux) - fiche (SC Avalon).odoc` |
| 1495 | 23 | `Comblain-au-pont (abîme de).jpg` | `Abîme de Comblain-au-Pont (Grotte de l') - plan (Grandjean, 1928).jpg` |
| 1510 | 253 | `Colebi (grotte du).jpg` | `Colebi (Grotte du) - plan et coupe (Vandersleyen).jpg` |
| 1537 | 22 | `chien (trou du - commune de sougne-remouchamps).jpg` | `Chien (Trou du) - plan et coupe (Desmedt, De Waen, Pesesse 1967).jpg` |
| 1564 | 249 | `chemin de fer (grotte du).jpg` | `Chemin de Fer (Grotte du) - plan et coupe (Desmedt 1967).jpg` |
| 1570 | 245 | `Chauve-souris (grotte de la).jpg` | `Chauve-Souris (Grotte de la) - plan et coupe (Quinif 1968).jpg` |
| 1592 | 60 | `Chat - trou du - Durbuy - Luxembourg.pdf` | `Chat (Trou du) - fiche (UBS).pdf` |
| 1592 | 61 | `chat (trou du - luxembourg aisne).jpg` | `Chat (Trou du) - plan (Van den Bulte 1995) (copy 2).jpg` |
| 1592 | 62 | `chat (trou du) 2.jpg` | `Chat (Trou du) - coupes projetées (Van den Bulte 1995).jpg` |
| 1592 | 63 | `chat (trou du).jpg` | `Chat (Trou du) - plan (Van den Bulte 1995).jpg` |
| 1601 | 242 | `Charles (grotte).jpg` | `Charles (Grotte) - coupe (Godissart, Courtois 1966).jpg` |
| 1615 | 240 | `Chant d'oiseaux (grotte du).jpg` | `Chant d'Oiseau (Grotte du) - plan (Demaret, Cyres 1970).jpg` |
| 1616 | 239 | `chandelles (galeries aux).jpg` | `Chandelles (Galerie aux) - plan (1960).jpg` |
| 1622 | 238 | `chaleux (grotte de).jpg` | `Chaleux (Grotte de) - plan et coupe (Vandersleyen).jpg` |
| 1638 | 236 | `Cave Vincent Xhoris (grotte de la).jpg` | `Cave Vincent (Grotte de la) - plan (Godissart).jpg` |
| 1726 | 234 | `Cafetiere (trou de la).jpg` | `Cafetière (Trou de la) - plan et coupe (Vandersleyen 1960).jpg` |
| 1747 | 232 | `brialmont (grotte de).jpg` | `Brialmont (Grotte de) - plan et coupe (Vandersleyen 1971).jpg` |
| 1757 | 231 | `Bouvet (grotte).jpg` | `Bouvet (Grotte) - plan et coupe (J. Leclercq).jpg` |
| 1814 | 49 | `Bohon (grotte de) 2.jpg` | `Bohon (Grotte de) - plan et coupe (R. Vandersleyen, 1962).jpg` |
| 1814 | 50 | `Bohon (grotte de).jpg` | `Bohon (Grotte de) - plan (G.P.G. Robinson, 1966).jpg` |
| 1837 | 228 | `Blaireau (grotte du).jpg` | `Blaireau (Grotte du) - plan et coupe (Courtois, Joris & Godissart, 1968).jpg` |
| 1877 | 11 | `Beauregard (Souffleur de) - plan et coupe du système (GRSC 2007).tif` | `Beauregard (Souffleur de) - plan du système (GRSC 2007).tif` |
| 1898 | 227 | `Baron (grotte du).jpg` | `Baron (Grotte du) - plan et coupe (J. Dubois & M. Dradon, 1977).jpg` |
| 1928 | 224 | `Aumeries (grotte d').jpg` | `Aumeries (Grotte d') - plan et coupe (P. Vandersleyen, 1961).jpg` |
| 1978 | 116 | `Alexandre (Grotte).jpg` | `Alexandre (Grotte) - plan et coupe (P. Vandersleyen).jpg` |
| 1997 | 4 | `Adseux (chantoir d') 2.jpg` | `Adzeux (Grotte-chantoir d') - plan (F. Desmedt, 1967-68).jpg` |
| 1997 | 5 | `Adseux (chantoir d').jpg` | `Adzeux (Grotte-chantoir d') - plan (P. Vandersleyen, 1961).jpg` |
| 2266 | 268 | `Deux Emiles (grotte des).jpg` | `Deux Émiles (Grotte des) - plan et coupe (C.S.V., 1974).jpg` |
| 2358 | 28 | `Grandchamps (chantoir de).jpg` | `Grandchamps (Chantoir de) - plan et coupes (Dehan et al.).jpg` |
| 2550 | 357 | `Pâtisserie (grotte de la) 2.jpg` | `Pâtisserie (Grotte de la) - coupe projetée O-Est.jpg` |
| 2550 | 358 | `Pâtisserie (grotte de la).jpg` | `Pâtisserie (Grotte de la) - plan.jpg` |
| 2597 | 135 | `dury (trou) - fiche.pdf` | `Dury (Trou) - fiche (Belgian Cave Guide).pdf` |
| 2597 | 136 | `Dury (Trou) 2.jpg` | `Dury (Trou) - plan.jpg` |
| 2597 | 137 | `Dury (Trou) 3.jpg` | `Dury (Trou) - plan et coupe (Vandersleyen, 1959) (copy 2).jpg` |
| 2597 | 138 | `Dury (trou).jpg` | `Dury (Trou) - plan et coupe (Vandersleyen, 1959).jpg` |
| 2621 | 143 | `Église (Trou de l') - coupe (Réseau du Cimetière) (copy 2).jpg` | `Église (Trou de l') - coupe.jpg` |
| 2621 | 145 | `Église (Trou de l') - plan et coupe (Vanderkerckhoven) (copy 2).jpg` | `Église (Trou de l') - plan et coupe (Vanderkerckhoven, 1953-1955).jpg` |
| 2621 | 147 | `Église (Trou de l') - plan (système).jpg` | `Église (Trou de l') - plan.jpg` |
| 3562 | 283 | `Fermine (Abîme de).jpg` | `Fermine (Abîme de) - plan et coupe.jpg` |
| 3618 | 409 | `Trou Bleu (Réseéau hydrolique du).jpg` | `Trou Bleu (Résurgence du) - plan du réseau hydrologique (CRS).jpg` |
| 5625 | 288 | `Fosse aux renards (chantoir de la) - fiche.pdf` | `Fosse aux Renards (Chantoir de la) - fiche (Belgian Cave Guide).pdf` |
| 5625 | 289 | `Fosse aux renards (chantoir de la).jpg` | `Fosse aux Renards (Chantoir de la) - plan (Philippe & Godissart, 1966).jpg` |
| 5686 | 280 | `Eugene (trou ).jpg` | `Eugène (Trou) - plan coté (Coen, 1984).jpg` |
| 5702 | 261 | `Crahay (fosse).jpg` | `Crahay (Fosse) - plan et coupe (1990-1993).jpg` |
| 5902 | 257 | `Coperes trou des.jpg` | `Coperes (Trou des) - fiche et plan (Schram, GSCD 1980).jpg` |
| 6112 | 311 | `Kin (chantoir de kin) - fiche.pdf` | `Kin (Chantoir de) - fiche (Belgian Cave Guide).pdf` |
| 6112 | 312 | `Kin (chantoir de kin) 2.jpg` | `Kin (Chantoir de) - plan (Club Aqualien).jpg` |
| 6112 | 313 | `Kin (chantoir de kin).jpg` | `Kin (Chantoir de) - coupe projetée (Club Aqualien).jpg` |
| 6119 | 250 | `Chemme (trou de).jpg` | `Chemme (Trou de) - plan et coupe (Desmedt, Demesmaeker, Thys 1967).jpg` |
| 6148 | 30 | `Hodechamps (chantoir de).jpg` | `Hodechamp N°1 (Chantoir de) - plan et coupe (1972).jpg` |
| 6257 | 391 | `Secheval (chantoir de).jpg` | `Sécheval (Chantoir de) - plan et coupe.jpg` |
| 6444 | 367 | `Piromboeuf (chantoir de).jpg` | `Piromboeuf (Chantoir de) - plan et coupe (R. Vandersleyen, 1960).jpg` |
| 6787 | 243 | `chateau (puits du).jpg` | `Château (Puits du) - plan et coupe (Delbrouck).jpg` |
| 6938 | 198 | `Pre-au-tonneau (grotte du).jpg` | `Pré au Tonneau (Grotte du) - plan et coupe (1959-1965).jpg` |
| 6947 | 223 | `Auguste Donnay (Chantoir).jpg` | `Donnay (Chantoir) - coupe projetée (GRSC, 1987).jpg` |
| 6975 | 40 | `Salamandres (La Douve aux).jpeg` | `Salamandres (Douve aux) - coupe projetée (GRSC, 2009).jpeg` |
| 7015 | 43 | `Veronika (grotte).jpg` | `Veronika (Grotte) - plan et coupe (CRS CASOA, 1973).jpg` |
| 7264 | 151 | `Eprave (Résurgence d').jpg` | `Eprave (Résurgence d') - profil (Destreille, 1968).jpg` |
| 7290 | 233 | `Bure (chantoir de).jpg` | `Bure (Chantoir de) - plan et coupe (Van Hille 1973).jpg` |
| 8067 | 222 | `Arville (grotte d').jpg` | `Arville (Grottes d') - plan (SSN, 1986).jpg` |
| 8156 | 71 | `'Arville.pdf` | `Arville (Paléokarst d') - plan (SSN, 1986).pdf` |
| 9047 | 115 | `Agouloir (grotte de l').jpg` | `Agouloir (Grotte de l') - plan et coupe (Th. Bernard, C.S.C., 1973).jpg` |
| 9753 | 75 | `033_trou du chien.pdf` | `Chien (Trou du) - plan et coupe (J.-P. Courmont, SSN 1991).pdf` |
| 9756 | 150 | `eprave (grotte d') 2.jpg` | `Éprave (Grotte d') - plan et coupe (Spéléo Club de Belgique, 1967).jpg` |
| 9766 | 369 | `Pont d'avignon (grotte du pont).jpg` | `Pont d'Avignon (Grotte du) - plan (R. Vandersleyen).jpg` |
| 9767 | 307 | `Hotton (Grotte de) - plan et coupe (Vandersleyen 1958-1961).jpg` | `Hotton (Grotte de) - plan et coupe (Vandersleyen, 1958-1961).jpg` |
| 9770 | 260 | `Couvin (Grotte Abime de).jpg` | `Abîme (Caverne de l') - plan et coupe (P. Vandersleyen, 1961).jpg` |
| 9773 | 325 | `Lyell (grotte).jpg` | `Lyell (Grotte) - plan et coupe (1935).jpg` |
| 9775 | 321 | `louve (trou de la).jpg` | `Louve (Trou de la) - plan et coupe (Vandersleyen, 1957-1971).jpg` |
| 9776 | 76 | `034_trou ernest.pdf` | `Ernest (Trou) - plan et coupe (C. Bertels, SSN).pdf` |
| 9776 | 278 | `ernest (trou).jpg` | `Ernest (Trou) - plan et coupe (1959).jpg` |
| 9777 | 104 | `Charrues (Trou des) - plan de la carrière souterraine des Grands Malades (GSN).pdf` | `Charrues (Trou des) - plan de la carrière souterraine (SSN, 1985).pdf` |
| 9786 | 81 | `036_abime de lesve - coupe.pdf` | `Lesve (Abîme de) - coupe développée (SSN & GRPS, 2004).pdf` |
| 9786 | 82 | `036_abime de lesve - plan.pdf` | `Lesve (Abîme de) - plan (SSN & GRPS, 2004).pdf` |
| 9786 | 190 | `Lesves abîmes de  (trou des nutons).jpg` | `Lesve (Abîme de) - plan et coupe (Vandersleyen, 1946-1961).jpg` |
| 9787 | 300 | `heinrichs (grotte) - fiche.pdf` | `Heinrichs (Grotte) - fiche (Belgian Cave Guide).pdf` |
| 9792 | 10528 | `Dellieux (Chantoir) - fiche (Belgian Cave Guide).pdf` | `Wéron-Dellieux (Système) - fiche (Belgian Cave Guide).pdf` |
| 9792 | 10533 | `Wéron-Dellieux (Système) - vue densemble (SC Avalon).gif` | `Wéron-Dellieux (Système) - modèle 3D du réseau.gif` |
| 9793 | 210 | `Wéron (Trou) - coupe projetée (synthèse De Bie) (copy 2).jpg` | `Wéron (Trou) - coupe projetée (synthèse De Bie).jpg` |
| 9796 | 36 | `Rouge-thier (chantoir du) 2.jpg` | `Rouge-Thier (Chantoir du) - plan.jpg` |
| 9796 | 37 | `Rouge-thier (chantoir du).jpg` | `Rouge-Thier (Chantoir du) - plan et coupe (P. Vandersleyen, 1963).jpg` |
| 9797 | 67 | `Ronsombeux-ozo (chantoir de) - fiche.pdf` | `Ronsombeux (Chantoir de) - fiche (Belgian Cave Guide).pdf` |
| 9797 | 68 | `Ronsombeux-ozo (chantoir de) 2.jpg` | `Ronsombeux (Chantoir de) - coupe développée (GRSC, 1993).jpg` |
| 9797 | 69 | `Ronsombeux-ozo (chantoir de).jpg` | `Ronsombeux (Chantoir de) - plan (GRSC, 1993).jpg` |
| 9798 | 85 | `054_puits aux lampes.pdf` | `Lampes (Puits aux) - plan et coupe (SSN, 1962).pdf` |
| 9798 | 200 | `puits-aux-lampes.jpg` | `Lampes (Puits aux) - plan et coupe (SSN).jpg` |
| 9799 | 35 | `Perseverance (grotte de la).jpg` | `Persévérance (Grotte) - plan et profil (Club Recherche Spéléo Ourthe-Ambleve, 1972).jpg` |
| 9800 | 33 | `Ozer (trou) 2.jpg` | `Ozer (Trou) - plan de l'ancien et du nouveau réseau (R. Theck, CASA, 1996).jpg` |
| 9800 | 34 | `Ozer (trou).jpg` | `Ozer (Trou) - coupe (R. Theck, CASA).jpg` |
| 9801 | 32 | `Manto (trou).jpg` | `Mantô (Trou) - plan et coupe.jpg` |
| 9803 | 178 | `laide fosse (la) (exemplaar)_1.jpg` | `Laide Fosse (Chantoir de la) - plan et coupe (Speleo Scientia, 1973).jpg` |
| 9803 | 183 | `laide fosse (la) 2 - fiche.pdf` | `Laide Fosse (Chantoir de la) - fiche (Belgian Cave Guide).pdf` |
| 9803 | 186 | `laide fosse (la) 2.jpg` | `Laide Fosse (Chantoir de la) - plan (CSARI, 1982).jpg` |
| 9807 | 27 | `Four à chaux (grotte du).jpg` | `Four à Chaux n°1 (Grotte du) - plan et coupe (GRSC, 1989).jpg` |
| 9810 | 15 | `Chawresse-Veronika (Système) - coupe (Réseau des Comblennois, GRSC 1984).jpg` | `Chawresse-Veronika (Système) - coupe projetée (GRSC, 1984).jpg` |
| 9810 | 16 | `Chawresse-Veronika (Système) - plan (Réseau des Comblennois, GRSC 1984).jpg` | `Chawresse-Veronika (Système) - plan (GRSC, 1984).jpg` |
| 9810 | 17 | `Chawresse-Veronika (Système) - plan (Réseau des Comblennois, GRSC 1984) (copy 2).jpg` | `Chawresse-Veronika (Système) - plan (GRSC, 1984) (scan 2).jpg` |
| 9811 | 18 | `Chawresse (Abîme de la) - coupe (Réseau des Anversois, SC Avalon 1997).jpg` | `Chawresse (Abîme de la) - coupe projetée (SC Avalon 1997).jpg` |
| 9811 | 19 | `Chawresse (Abîme de la) - plan (Réseau des Anversois, SC Avalon 1997).jpg` | `Chawresse (Abîme de la) - plan (SC Avalon 1997).jpg` |
| 9811 | 20 | `Chawresse (Abîme de la) - coupe (Réso B, SCUCL 1986).jpg` | `Chawresse (Abîme de la) - coupe développée (SCUCL).jpg` |
| 9812 | 88 | `066_trou bernard montage ssn.pdf` | `Bernard (Trou) - plan et coupe (SSN).pdf` |
| 9813 | 7 | `Beaumont (abime de) - fiche.pdf` | `Beaumont (Abîme de) - fiche (Belgian Cave Guide).pdf` |
| 9813 | 8 | `Beaumont (abime de).jpg` | `Beaumont (Abîme de) - coupe (Godissart & Timperman, 1976).jpg` |
| 9816 | 415 | `villers le gambon bloc d'initiation.pdf` | `Villers-le-Gambon (Carrière et ancien site d'entraînement spéléo de) - fiche voies, bloc initiation.pdf` |
| 9816 | 416 | `villers le gambon face nord.pdf` | `Villers-le-Gambon (Carrière et ancien site d'entraînement spéléo de) - fiche voies, faces nord et est.pdf` |
| 9816 | 417 | `villers le gambon face sud.pdf` | `Villers-le-Gambon (Carrière et ancien site d'entraînement spéléo de) - fiche voies, faces sud et ouest.pdf` |
| 9816 | 418 | `villers le gambon fiche.pdf` | `Villers-le-Gambon (Carrière et ancien site d'entraînement spéléo de) - fiche équipement.pdf` |
| 9816 | 419 | `villers le gambon topo.pdf` | `Villers-le-Gambon (Carrière et ancien site d'entraînement spéléo de) - vue d'ensemble.pdf` |
| 10406 | 44 | `Winant (trou).jpg` | `Wuinant (Trou) - plan et coupe (F. Desmedt, G. Jacoby et R. Dosogne).jpg` |

## Appendix B — stars applied/kept (S = set, C = cleared; cave id, file id, why)

| cave | op | file | why |
| --- | --- | --- | --- |
| 63 | S 413 | the only file — guide-style fiche with the 1967 sketch of the galleries (Trou Victor, Tilff) |
| 83 | S 412 | the only file — coupe + plan développé, dressé par J. Leclercq |
| 88 | S 410 | the only file — plan & coupes, levé par F. Desmedt, J. Demesmaeker & J. Thues, 1967 |
| 107 | S 408 | the only file — plan + coupe, levé par P. Vandersleyen |
| 113 | S 407 | the only file — plan + coupe + situation, levé par Paul Van der Sleyen I.1960 |
| 131 | S 404 | the only file — plan + coupe + sections (Quinif, Rorive — ESCM, octobre 1988) |
| 194 | S 399 | the only file — plan + coupes AB/EF/CD (F. Desmedt et al., 1967) |
| 219 | S 397 | the cave's complete plan (SC Avalon 03/1994, développement 159 m) |
| 220 | S 394 | the only file — plan + coupe, levé par Paul Van der Sleyen |
| 232 | S 41 | the only file — plan + coupe + situation, levé par P. Vandersleyen III-1968 |
| 314 | S 388 | the only file — plan (réseaux A+B) + coupe développée, Y. Quinif 1968-69 |
| 320 | S 387 | the only file — the cave's plan (levé: Godissart J.) |
| 327 | S 386 | the only file — complete plan + coupes AB/CD (F. Desmedt, 1967) |
| 357 | S 385 | the only file — the cave's developed survey plan |
| 373 | S 384 | only file — the cave's plan/coupe sheet |
| 376 | S 383 | only file — the cave's plan sheet |
| 378 | S 382 | only file — the cave's plan sheet |
| 414 | S 381 | only file — the cave's developed profile sheet |
| 432 | S 380 | only file — the cave's plan/profil sheet |
| 460 | S 378 | only file — the cave's plan/coupe sheet |
| 473 | S 377 | only file — the cave's plan + projection sheet |
| 477 | S 374 | the cave's own survey sheet (carte 54/3, Trou du Renard at Le Fourneau near Barvaux/Tohogne); the other three files are different caves |
| 520 | S 371 | only file — the cave's plan/coupe sheet |
| 562 | S 370 | only file — the cave's plan and coupe sheet |
| 570 | S 368 | only file — the cave's plan/coupe sheet |
| 601 | S 366 | only file — the cave's own plan and coupes sheet |
| 610 | S 364 | only file — plan et coupe of the cave (levé R. Vandersleyen) |
| 611 | S 363 | only file — plan + coupe of the cave (levé 4-3-1970, Franck J.C. & Suyvoet M.) |
| 621 | S 361 | only file — the cave's vue en plan (levé 8-10 juin 1968, dressé par Tasier) |
| 626 | S 360 | only file — plan et coupes of the cave (levé M. Damlot & J.B. Schram, 1972) |
| 673 | S 193 | only file — the cave's plan (levé J.-L. Nandancé, 16-03-1974) |
| 696 | S 354 | only file — plan et coupes of the Grotte des Araignées part of the Oneux system |
| 698 | S 353 | only file — plan et coupe of the cave (levé P. Vandersleyen, avril 1965) |
| 700 | S 352 | only file — the cave's plan (croquis d'après A. Deau, SCFC) |
| 709 | S 65 | only file — the cave's complete plan (nouveau levé CPL, Godissart et al.) |
| 738 | S 343 | only file — the cave's survey sheet (plan et coupes, P. Vandersleyen, 17.VII.1961) |
| 739 | S 10523 | only file — synthesis sheet (plan, coupe et vue 3D, Collectif NB 2012-2014) |
| 758 | S 339 | only file — the cave's plan (A. Minet & R. Delbrouck) |
| 774 | S 337 | only file — the cave's survey (coupe 1/200, Godissart + CPL) |
| 781 | S 10537 | only file — SC Cascade situation plan of the Muret siphon system (version 20/12/2014), verified footer |
| 801 | S 334 | only file — the cave's complete survey sheet (plan + coupes, F. Desmedt 1967) |
| 815 | S 332 | the only file — the cave's printed plans+coupes sheet (levé par E. Naveau & P. de Batist 1972) |
| 830 | S 331 | the only file — the cave's printed plan sheet (levé par M. Batter 10-VIII-1961), Éprave |
| 856 | S 330 | the only file — the printed plan+profil+coupes sheet of the Caverne du bois de Matignolle (entrées sup. et inf.) |
| 899 | S 327 | the only file — the cave's printed plan+coupe sheet (Levé par Paul Vander Sleyen, 13.VI.1961), Celles |
| 913 | S 324 | the only file — the cave's printed plan+coupe sheet (Levé par Paul Vandersleyen IX.1961) |
| 924 | S 318 | later and richer survey: coupe + plan of the two levels (niveau supérieur/inférieur), levé par Hugo Gevaerts |
| 948 | S 315 | the only file — the cave's printed plan+coupe sheet (levé 8-3-1970, stages ADEPS) |
| 1006 | S 309 | the only file — the cave's printed plan+profil sheet, Jemelle |
| 1013 | S 308 | the only file — the cave's printed plan+coupe sheet, Cornesse |
| 1043 | S 10536 | complete modern synthesis plan of the whole Thiers des Falises doline system, including the Trou de l'Hôtel network |
| 1044 | S 305 | the only file — the cave's printed plan (levé par S.S.S.P.A.), Raeren |
| 1055 | S 302 | the only file — printed plan + coupes sheet, 'Trou des Hiboux ou Trou Tatasse', levé Delbrouck-Lemaire-Vandericht (SCFC), 5-VII-69 |
| 1077 | S 299 | the only file — printed plan + coupe, 'Grotte du Hiblon (Grotte Édouard, Trou des Lutoms)', levé par Paul Vandersleyen, IX.1961 |
| 1092 | S 29 | the only file — modern plan + coupe projetée, 'Topo: SC KRYPTA 1996 (De Geest, Ponsaerts, Janssens)' |
| 1117 | S 297 | the only file — printed plan of Grotte de la Grande Église / Trou des Nutons, levé par Rul Vander Slagm. |
| 1134 | S 295 | the only file — printed plan & coupes sheet, 'levé par le spéléoclub rochefortois 1975' |
| 1138 | S 294 | the only file — printed plan + coupes sheet (Grotte Ginette / Trou de la Cafetière), levé par Rul Vander Slagm., I.1960 |
| 1182 | S 208 | only file — the original 1963 Coen & Vandersleyen plan/coupe drawing |
| 1189 | S 169 | the only file — printed plan+coupe sheet, 'Grotte de Freyr', Commune de Waulsort |
| 1195 | S 86 | modern synthesis covering the whole network (réseau SSN 1965-66 + galerie du SCUCL 1980), while 290 is the older SSN sheet without the SCUCL extension |
| 1195 | C 290 | CLEAR |
| 1210 | C 10534 | CLEAR |
| 1210 | S 10535 | complete modern plan + coupe projetée of the cave (SC Cascade, version 20/12/2014); the other PDF is the situation plan of the surrounding dolines |
| 1215 | S 286 | the only file — plan 'levé par JC Delaby - 1973 - C.S.A.R.' |
| 1241 | S 155 | the only file — printed plan+coupe sheet, 'Grotte de Floreffe', Commune de Floreffe |
| 1243 | S 284 | the only file — printed longitudinal profile (développée) of the shaft |
| 1248 | S 10547 |  |
| 1287 | S 153 | the only file — coupe + two-level plan of the cave, levée en 1946 |
| 1293 | S 281 | the only file — the cave's plan sheet, levé par P. Vandersleyen avril 1956 |
| 1313 | S 279 | the only file — plan + coupe sheet, levé par Y. Quinif le 30-VIII-70 |
| 1330 | S 277 | the only file — the cave's own plan sheet, levé le 19/1/1969 by Fr. Mathieu (C.S.V.) |
| 1341 | S 26 | the cave's own survey sheet — the complete plan of the Jonction Enfer–Fissures network (CRSOA 1989-1991), beats the guide text |
| 1373 | S 274 | the only file — plan + coupe sheet, levé par J. Leclercq le 1.X.1956 |
| 1392 | S 273 | the only file — the cave's own plan sheet, J. Dubois 1-5-1977 |
| 1405 | S 272 | the only file — plan + coupe AB sheet, levé par F. Desmedt 1968 |
| 1410 | S 270 | complete plan + coupe of the cave (Spekul, 1970); the third file is another cave's survey |
| 1448 | S 264 | the only file — the cave's own plan sheet, levé par Paumen 1968 |
| 1476 | S 259 | complete sheet: plan + coupe (levé par J. Lecomte) — the redraw 258 shows the coupe only |
| 1482 | S 64 | the only actual topo — plan + coupe projetée sheet (SC Avalon topo 1994, dessin Paul De Bie); the docx/odoc files are Dutch access fiches with location maps |
| 1495 | S 23 | the cave's only file — the 1928 Grandjean plan of the abîme |
| 1510 | S 253 | only file — complete plan et coupe with situation inset (Anseremme/Falmignoul), levé par P. Vandersleyen |
| 1537 | S 22 | best complete sheet (plan et coupe, Desmedt e.a. 1967) of the Liège-region cave — see note: the row mixes two different Trou du Chien |
| 1564 | S 249 | only file — plan + coupes A-B/C-D, levé par F. Desmedt 1967 |
| 1570 | S 245 | only file — complete plan et coupe, levé par Y. Quinif 10.11.1968 |
| 1592 | S 63 | plan sheet (dessin P. Van den Bulte, désob 14/8/95) — the cave's survey; twin scan 61 shares no star |
| 1601 | S 242 | only file — coupe sheet (no plan on it), levé par Godissart J. & Courtois V. 12+19/6/1966 |
| 1615 | S 240 | only file — plan sheet, levé par R. Demaret (Cyres) 7.8–9.9.1970 |
| 1616 | S 239 | only file — plan sheet dated 1960 (surveyor name illegible in the faint footer) |
| 1622 | S 238 | only file — complete plan + coupe + situation inset, levé par P. Vandersleyen |
| 1638 | S 236 | only file — plan sheet, levé par J. Godissart (year not printed) |
| 1726 | S 234 | only file — sheet covers both Grotte Ginette and Trou de la Cafetière (plan + coupes), levé 1960 |
| 1747 | S 232 | only file — complete plan et coupe sheet, levé par P. Vandersleyen 14/4/1971 |
| 1757 | S 231 | the cave's only file — plan + coupes 1-2 and 3-4, dressé par J. Leclercq |
| 1814 | S 49 | the complete plan et coupe (Vandersleyen 1962) over the 1966 plan only |
| 1826 | S 229 | the cave's only file — plan of the Trou des Blaireaux (Quinif & Boucq) |
| 1826 | C 229 |  |
| 1837 | S 228 | the cave's only file — plan with coupes A-G, 27-8-1968 |
| 1898 | S 227 | the cave's only file — the 1977 plan et coupe |
| 1928 | S 224 | the cave's only file — Vandersleyen's plan et coupe with situation sketch |
| 1978 | S 116 | the cave's only file — the Vandersleyen plan et coupe |
| 1997 | S 4 | the more detailed and recent plan (Desmedt 1967-68, with entrances) over the 1961 Vandersleyen plan |
| 2266 | S 268 | the only file — plan + coupe sheet, levé le 2/2/1974 by Fr. Mathieu (C.S.V.) |
| 2358 | S 28 | the only file — printed plan + coupes synthesis, 'Relevé par Jean Dehan, Yvette Jouant, Guy Kvietkauskos, Jean-Claude Lardinois' |
| 2550 | S 358 | the plan is the better entry point; 357 is its projected coupe |
| 2597 | S 136 | modern typed plan of the cave whose passage labels match the guide fiche (Bouchon Raisonnable, Puits du Couteau, Chantoir de l'Ecole); the Vandersleyen plan+coupe is old and duplicated, and file 365 is another cave |
| 2621 | C 143 | CLEAR |
| 2621 | S 147 | modern typed plan of the whole cave incl. Réseau du Cimetière — the complete synthesis plan |
| 3562 | S 283 | the only file — printed survey sheet (plan + coupe), Levé en juin 1968/1960 partly illegible |
| 3618 | S 409 | the only file — the cave's plan, levé par le CRS Ourthe & Amblève |
| 5183 | S 10556 |  |
| 5625 | S 289 | the printed plan of the cave (levé Philippe M. & Godissart J., 4/9/66) is the best entry point; the other file is the guide fiche |
| 5686 | S 280 | the only file — plan coté, levé et dressé par Michel Coen, mars-octobre 1984 |
| 5702 | S 261 | the only file — the cave's own plan + projected coupe sheet (survey dates 1990-1993) |
| 5902 | S 257 | only file — bilingual fiche + plan on one sheet (topo J. Schram 22/4/80, fiche J.-B. Schram 24/9/1982, GSCD Dinant) |
| 6112 | S 312 | the cave's own plan (Club Aqualien de spéléo et alpinisme) — best single entry point over the fiche and the lone projected coupe |
| 6119 | S 250 | only file — complete plan et coupe, levé par Desmedt, Demesmaeker & Thys 1967 |
| 6148 | S 30 | the cave's only survey sheet — printed plan + coupe of Chantoir de Hodechamps (Trou le 600) |
| 6257 | S 391 | the only file — the cave's plan et coupe |
| 6436 | C 13 | CLEAR |
| 6436 | S 10520 | the modern synthesis plan (Dubois et al., 1992-2007, dév 3089 m) over the small 1970s sheets |
| 6444 | S 367 | only file — the cave's plan/coupe sheet |
| 6787 | S 243 | only file — two plans + coupe verticale, levé par R. Delbrouck |
| 6938 | S 198 | only file — the cave's plan/coupe sheet |
| 6947 | S 223 | the only file — coupe projetée (AZ=90gr) sheet by the Groupe de Recherches Spéléologiques de Comblain-au-Pont, août 87 |
| 6975 | S 40 | the only file — GRSC coupe projetée, avril 2009 |
| 7015 | S 43 | the only file — the cave's own plan + profil (levé par CRS CASOA, avril 1973) |
| 7264 | S 151 | the only file — the cave's own profile sheet, levé par B. Destreille (S.Spéléo. de Namur) 26-05-68 |
| 7290 | S 233 | only file — complete plan et coupe sheet, levé par M. Van Hille 1973 |
| 8067 | S 222 | the cave's only file — the SSN 1986 plan of the Grottes d'Arville |
| 8156 | S 71 | the cave's only file — the same SSN 1986 Arville plan, clean PDF copy |
| 9047 | S 115 | the cave's only file — the 1973 plan et coupe with levels and situation sketch |
| 9753 | S 75 |  |
| 9756 | S 150 | the only file — the cave's plan + coupe sheet (Spéléo Club de Belgique, 1967) |
| 9766 | S 369 | only file — the cave's plan with sections |
| 9770 | S 260 |  |
| 9773 | S 325 | the only file — the cave's printed plan+coupe sheet ('Levé en décembre 1935', Grande Caverne d'Engihoul) |
| 9775 | S 321 | the only file — the cave's printed plan+coupe sheet (Levé par Paul Vandersleyen VI.1957 et IX.1971), Sinsin |
| 9776 | S 278 | the only file — plan + coupe of the Abîme de Nettinne system, levé en mai 1959 |
| 9777 | C 103 | CLEAR |
| 9777 | S 104 | complete modern plan of the underground quarry with the Trou des Charrues marked (SSN 1985, levé Fanuel e.a. 1984) — best single entry point of the site |
| 9786 | S 82 | the full detailed plan (S.S.N. 1996/99, G.R.P.S. 2004) — the most complete single entry point |
| 9787 | S 300 | the only file — the guide fiche of Grotte Heinrichs (Heyd) |
| 9788 | S 10553 |  |
| 9792 | S 10528 | system guide fiche — the plan/coupe series splits over four half-system sheets (a/b), so the fiche is the single best entry point |
| 9793 | S 209 | the synthesis plan of the whole network (De Bie, Réseau Noir SC Avalon 04/93) — complete modern survey |
| 9793 | C 210 | CLEAR |
| 9794 | C 202 | CLEAR |
| 9794 | C 205 | CLEAR |
| 9794 | S 10543 | the complete modern survey: WFS 1992 plan + coupe of the whole system (BCRA 5D), single file |
| 9796 | S 37 | the drawn, legible plan+coupe sheet; the other file is a rougher extended sketch plan |
| 9797 | S 67 | guide fiche — the survey is split over separate plan and coupe files |
| 9798 | S 85 | the complete digitized SSN survey (plan + coupes longitudinale/transversale) — cleanest version of the sheet 200 is a scan of |
| 9799 | S 35 | only file — plan + profil W-E of the cave (découverte CRS Ourthe-Ambleve, novembre 1972) |
| 9800 | S 33 | the complete modern network plan (ancien + nouveau réseau, R. Theck CASA mars 96) beats the coupe sheet |
| 9801 | S 32 | the only file — the cave's printed plan+coupe sheet (Trou Manto et Grotte Saint-Etienne, Ben-Ahin) |
| 9807 | S 27 | the only file — GRSC bulletin page with photos, text and the plan+coupe of Grotte n°1 du Four à Chaux |
| 9812 | S 88 | the SSN montage plan et coupe — the most complete entry point of the six files |
| 9812 | C 123 | CLEAR |
| 9816 | S 419 | the perspective overview of the whole training site with all route numbers — the single best entry point |
| 10406 | S 10526 | the printed blue survey sheet 'Trou Winant' (plan + coupe, 1968) — the cleanest complete document |

## Appendix C — final star state per cave (cave — starred file(s))

- **Abîme (Caverne de l') [9770]** — 260 Abîme (Caverne de l') - plan et coupe (P. Vandersleyen, 1961).jpg
- **Abîme de Comblain-au-Pont (Grotte de l') [1495]** — 23 Abîme de Comblain-au-Pont (Grotte de l') - plan (Grandjean, 1928).jpg
- **Adugeoir (Grotte de l') [1998]** — 114 Adugeoir (Grotte de l') - plan et coupe (1953).jpg
- **Adzeux (Grotte-chantoir d') [1997]** — 4 Adzeux (Grotte-chantoir d') - plan (F. Desmedt, 1967-68).jpg
- **Agouloir (Grotte de l') [9047]** — 115 Agouloir (Grotte de l') - plan et coupe (Th. Bernard, C.S.C., 1973).jpg
- **Alexandre (Grotte) [1978]** — 116 Alexandre (Grotte) - plan et coupe (P. Vandersleyen).jpg
- **Arville (Grottes d') [8067]** — 222 Arville (Grottes d') - plan (SSN, 1986).jpg
- **Arville (Paléokarst d') [8156]** — 71 Arville (Paléokarst d') - plan (SSN, 1986).pdf
- **Aumeries (Grotte d') [1928]** — 224 Aumeries (Grotte d') - plan et coupe (P. Vandersleyen, 1961).jpg
- **Baron (Grotte du) [1898]** — 227 Baron (Grotte du) - plan et coupe (J. Dubois & M. Dradon, 1977).jpg
- **Beaumont (Abîme de) [9813]** — 8 Beaumont (Abîme de) - coupe (Godissart & Timperman, 1976).jpg
- **Beauregard (Souffleur de) [1877]** — 11 Beauregard (Souffleur de) - plan du système (GRSC 2007).tif
- **Belvaux (Gouffre de) [SSW-B24] [9814]** — 172 Han (Grotte de) - plan du réseau (Vandersleyen).jpg
- **Bernard (Trou) [9812]** — 88 Bernard (Trou) - plan et coupe (SSN).pdf
- **Béron Ry (Chantoir du) [6436]** — 10520 Béron Ry (Chantoir du) - plan (Y. Dubois et al., 1992-2007).jpeg
- **Blaireau (Grotte du) [1837]** — 228 Blaireau (Grotte du) - plan et coupe (Courtois, Joris & Godissart, 1968).jpg
- **Bohon (Grotte de) [1814]** — 49 Bohon (Grotte de) - plan et coupe (R. Vandersleyen, 1962).jpg
- **Bois de Waerimont (Réseau du) [3]** — 421 Bois de Waerimont (Réseau du) - plan (Vandersleyen, 1956).jpg
- **Bouvet (Grotte) [1757]** — 231 Bouvet (Grotte) - plan et coupe (J. Leclercq).jpg
- **Bretaye (Système de) [3291]** — 58 Bretaye (Système de) - plan de synthèse (SC Avalon).jpg
- **Brialmont (Grotte de) [1747]** — 232 Brialmont (Grotte de) - plan et coupe (Vandersleyen 1971).jpg
- **Bure (Chantoir de) [7290]** — 233 Bure (Chantoir de) - plan et coupe (Van Hille 1973).jpg
- **Cafetière (Trou de la) [1726]** — 234 Cafetière (Trou de la) - plan et coupe (Vandersleyen 1960).jpg
- **Cave Vincent (Grotte de la) [1638]** — 236 Cave Vincent (Grotte de la) - plan (Godissart).jpg
- **Chaleux (Grotte de) [1622]** — 238 Chaleux (Grotte de) - plan et coupe (Vandersleyen).jpg
- **Chandelles (Galerie aux) [1616]** — 239 Chandelles (Galerie aux) - plan (1960).jpg
- **Chant d'Oiseau (Grotte du) [1615]** — 240 Chant d'Oiseau (Grotte du) - plan (Demaret, Cyres 1970).jpg
- **Charles (Grotte) [1601]** — 242 Charles (Grotte) - coupe (Godissart, Courtois 1966).jpg
- **Charrues (Trou des) [Carrière des Grands Malades] [9777]** — 104 Charrues (Trou des) - plan de la carrière souterraine (SSN, 1985).pdf
- **Chat (Trou du) [1592]** — 63 Chat (Trou du) - plan (Van den Bulte 1995).jpg
- **Château (Puits du) [6787]** — 243 Château (Puits du) - plan et coupe (Delbrouck).jpg
- **Chauve-Souris (Grotte de la) [1570]** — 245 Chauve-Souris (Grotte de la) - plan et coupe (Quinif 1968).jpg
- **Chawresse (Abîme de la) [9811]** — 14 Chawresse-Veronika (Système) - fiche (Belgian Cave Guide).pdf | 21 Chawresse (Abîme de la) - plan et coupe (Vandersleyen 1975).jpg
- **Chemin de Fer (Grotte du) [1564]** — 249 Chemin de Fer (Grotte du) - plan et coupe (Desmedt 1967).jpg
- **Chemme (Trou de) [6119]** — 250 Chemme (Trou de) - plan et coupe (Desmedt, Demesmaeker, Thys 1967).jpg
- **Chien (Trou du) [1537]** — 22 Chien (Trou du) - plan et coupe (Desmedt, De Waen, Pesesse 1967).jpg
- **Chien (Trou du) [SSW-C91] [9753]** — 75 Chien (Trou du) - plan et coupe (J.-P. Courmont, SSN 1991).pdf
- **Colébi (Grotte du) [1510]** — 253 Colebi (Grotte du) - plan et coupe (Vandersleyen).jpg
- **Contrastes (Grotte aux) [1482]** — 64 Contrastes (Grotte aux) - plan et coupe (SC Avalon 1994).jpg
- **Copères (Trou des) [5902]** — 257 Coperes (Trou des) - fiche et plan (Schram, GSCD 1980).jpg
- **Corde (Trou de la) [1476]** — 259 Corde (Trou de la) - plan et coupe (Lecomte).jpg
- **Crahay (Fosse) [5702]** — 261 Crahay (Fosse) - plan et coupe (1990-1993).jpg
- **Crevés (Trou des) [1453]** — 262 Crevés (Trou des) - plan et coupe (Vandersleyen, 1961-1962).jpg
- **Croix Gothique (Grotte de la) [1448]** — 264 Croix Gothique (Grotte de la) - plan (Paumen, 1968).jpg
- **Dellieux (Chantoir) [9792]** — 10528 Wéron-Dellieux (Système) - fiche (Belgian Cave Guide).pdf
- **Deux Émiles (Grotte des) [2 Émiles] [2266]** — 268 Deux Émiles (Grotte des) - plan et coupe (C.S.V., 1974).jpg
- **Diable (Trou du) [1410]** — 270 Diable (Trou du) - plan et coupe (Spekul, 1970).jpg
- **Dieupart (Grotte de) [1405]** — 272 Dieupart (Grotte de) - plan et coupe (Desmedt, 1968).jpg
- **Docteur (Grotte du) [1392]** — 273 Docteur (Grotte du) - plan (Dubois, 1977).jpg
- **Donnay (Chantoir) [6947]** — 223 Donnay (Chantoir) - coupe projetée (GRSC, 1987).jpg
- **Drolenval (Grotte de) [1373]** — 274 Drolenval (Grotte de) - plan et coupe (Leclercq, 1956).jpg
- **Dury (Trou) [2597]** — 136 Dury (Trou) - plan.jpg
- **Église (Trou de l') [2621]** — 147 Église (Trou de l') - plan.jpg
- **Enfer (Trou de l') [1341]** — 26 Enfer (Trou de l') - plan du réseau (CRSOA, 1989-1991).pdf
- **Épervier (Grotte de l') [1330]** — 277 Épervier (Grotte de l') - plan (C.S.V., 1969).jpg
- **Éprave (Grotte d') [9756]** — 150 Éprave (Grotte d') - plan et coupe (Spéléo Club de Belgique, 1967).jpg
- **Eprave (Résurgence d') [7264]** — 151 Eprave (Résurgence d') - profil (Destreille, 1968).jpg
- **Ernest (Trou) [9776]** — 278 Ernest (Trou) - plan et coupe (1959).jpg
- **Espoir (Trou de l') [1313]** — 279 Espoir (Trou de l') - plan et coupe (Quinif, 1970).jpg
- **Eugène (Trou) [5686]** — 280 Eugène (Trou) - plan coté (Coen, 1984).jpg
- **Faisan (Trou du) [1293]** — 281 Faisan (Trou du) - plan (Vandersleyen, 1956).jpg
- **Falmignoul (Grotte de) [1287]** — 153 Falmignoul (Grotte de) - plan et coupe (1946).jpg
- **Fayt (Grotte du) [1278]** — 154 Fayt (Grotte du) - plan et coupe (Vandersleyen, 1961).jpg
- **Ferme du Trou d'Haquin A (Pertes de la) [5183]** — 10556 Ferme du Trou d'Haquin A (Pertes de la) - plan du système (Les Limbrics, CRS, Coppenolle 1947-1972).png
- **Fermine (Abîme de) [3562]** — 283 Fermine (Abîme de) - plan et coupe.jpg
- **Fissures (Grotte aux) [1248]** — 10547 Enfer-Fissures (Système) - plan.gif
- **Flône (Abîme de) [1243]** — 284 Flône (Abîme de) - coupe développée.jpg
- **Floreffe (Grotte de) [1241]** — 155 Floreffe (Grotte de) - plan et coupe.jpg
- **Fontaine de Rivire (Grotte de la) [1216]** — 287 Fontaine de Rivire (Grotte de la) - plan et coupe (1968).jpg
- **Fontaine-Valmont (Grotte de) [1215]** — 286 Fontaine-Valmont (Grotte de) - plan (J.C. Delaby, CSAR, 1973).jpg
- **Fosse aux Ours (Grotte de la) [1210]** — 10535 Fosse aux Ours (Grotte de la) - plan et coupe (SC Cascade, 2014).pdf
- **Fosse aux Renards (Chantoir de la) [5625]** — 289 Fosse aux Renards (Chantoir de la) - plan (Philippe & Godissart, 1966).jpg
- **Four à Chaux n°1 (Grotte du) [9807]** — 27 Four à Chaux n°1 (Grotte du) - plan et coupe (GRSC, 1989).jpg
- **Fourneau (Abîme du) [1195]** — 86 Fourneau (Abîme du) - plan et coupe (SSN & SCUCL, 1965-1980).pdf
- **Freyr (Grotte de) [1189]** — 169 Freyr (Grotte de) - plan et coupe.jpg
- **Ginette (Grotte) [1138]** — 294 Ginette (Grotte) - plan et coupes (Vander Slagm., 1960).jpg
- **Gobelet (Trou) [1134]** — 295 Gobelet (Trou) - plan et coupes (Spéléoclub Rochefortois, 1975).jpg
- **Goyet (Grottes de) [1123]** — 296 Goyet (Grottes de) - plan des étages supérieur et inférieur.jpg
- **Grandchamps (Chantoir de) [SSW-G24] [Chantoire de Hotonpuche] [2358]** — 28 Grandchamps (Chantoir de) - plan et coupes (Dehan et al.).jpg
- **Grande Église (Grotte de la) [1117]** — 297 Grande Église (Grotte de la) - plan (Vander Slagm.).jpg
- **Ham (Grotte de) [1092]** — 29 Ham (Grotte de) - plan et coupe (SC Krypta, 1996).jpg
- **Han (Grotte de) [SSW-H5] [9815]** — 172 Han (Grotte de) - plan du réseau (Vandersleyen).jpg
- **Haquin (Trou d') [Grotte du Fond d'Hestroy] [9805]** — 95 Haquin (Trou d') - plan de synthèse (SSN 2010).pdf
- **Héblon (Grotte du) [1077]** — 299 Héblon (Grotte du) - plan et coupe (Vandersleyen, 1961).jpg
- **Heinrichs (Grotte) [9787]** — 300 Heinrichs (Grotte) - fiche (Belgian Cave Guide).pdf
- **Hiboux (Trou des) [1055]** — 302 Hiboux (Trou des) - plan et coupes (SCFC, 1969).jpg
- **Hodechamp N°1 (Chantoir de) [6148]** — 30 Hodechamp N°1 (Chantoir de) - plan et coupe (1972).jpg
- **Hospice (Grotte de l') [1044]** — 305 Hospice (Grotte de l') - plan (SSSPA).jpg
- **Hôtel (Trou de l') [1043]** — 10536 Dolines du Thiers des Falises (Système) - plan de synthèse (SC Cascade, 2014).pdf
- **Hotton (Grotte de) [9767]** — 307 Hotton (Grotte de) - plan et coupe (Vandersleyen, 1958-1961).jpg
- **Jaminon (Grotte) [1013]** — 308 Jaminon (Grotte) - plan et coupe (1955).jpg
- **Jeanne (Grotte) [1006]** — 309 Jeanne (Grotte) - plan et coupe (A. Tilleux, 1966).jpg
- **Kin (Chantoir de) [6112]** — 312 Kin (Chantoir de) - plan (Club Aqualien).jpg
- **Laide Fosse (Chantoir de la) [9803]** — 178 Laide Fosse (Chantoir de la) - plan et coupe (Speleo Scientia, 1973).jpg
- **Lampes (Puits aux) [9798]** — 85 Lampes (Puits aux) - plan et coupe (SSN, 1962).pdf
- **Lesve (Abîme de) [9786]** — 82 Lesve (Abîme de) - plan (SSN & GRPS, 2004).pdf
- **Lido (Trou du) [948]** — 315 Lido (Trou du) - plan et coupe (Spéléo Club les Calcites, 1970).jpg
- **Louis (Trou) [924]** — 318 Louis (Trou) - plan et coupe (Hugo Gevaerts).jpg
- **Louve (Trou de la) [9775]** — 321 Louve (Trou de la) - plan et coupe (Vandersleyen, 1957-1971).jpg
- **Lutons (Trou des) [913]** — 324 Lutons (Trou des) - plan et coupe (Vandersleyen, 1961).jpg
- **Lyell (Grotte) [9773]** — 325 Lyell (Grotte) - plan et coupe (1935).jpg
- **Mairiat (Trou) [899]** — 327 Mairiat (Trou) - plan et coupe (Vandersleyen, 1961).jpg
- **Malacord (Grotte de) [889]** — 328 Malacord (Grotte de) - Trou du Renard - plan et coupe (Avalon).jpg
- **Manants (Trou des) [885]** — 42 Manants (Trou des) - plan et coupe (SC Avalon, 2012-2013).jpg
- **Mantô (Trou) [Manteau] [Manthot] [SSW-M23] [9801]** — 32 Mantô (Trou) - plan et coupe.jpg
- **Matignolle (Percée karstique inférieure de) [856]** — 330 Matignolle (Percée karstique inférieure de) - plan et coupe (R. Delbrouck, 1971).jpg
- **Mille-pattes (Grotte des) [830]** — 331 Mille-pattes (Grotte des) - plan (M. Batter, 1961).jpg
- **Monceau (Grotte de) [815]** — 332 Monceau (Grotte de) - plan et coupe (Naveau & de Batist, 1972).jpg
- **Montjardin (Grotte de) [801]** — 334 Montjardin (Grotte de) - plan et coupes (F. Desmedt, 1967).jpg
- **Muret (Trou du) [781]** — 10537 Dolines du Thiers des Falises (Système) - plan de synthèse (SC Cascade, 2014).pdf
- **Nansnioule (Abîme de) [774]** — 337 Nansnioule (Abîme de) - coupe (J. Godissart, CPL).jpg
- **Neuville (Grotte de) [758]** — 339 Neuville (Grotte de) - plan (A. Minet & R. Delbrouck).jpg
- **Noû Bleû (Grotte du) [739]** — 10523 Noû Bleû (Grotte du) - plan, coupe et vue 3D (Collectif NB, 2012-2014).jpg
- **Nou Maulin (Trou du) [6773]** — 191 Nou Maulin (Trou du) - plan.jpg
- **Nouvelle Carrière d'Aisne (Grotte de la) [738]** — 343 Nouvelle Carrière d'Aisne (Grotte de la) - plan et coupes (P. Vandersleyen, 1961).jpg
- **Nys (Grotte) [709]** — 65 Nys (Grotte) - plan (CPL).jpg
- **Olloy-sur-Viroin (Grotte d') [700]** — 352 Olloy-sur-Viroin (Grotte d') - plan (A. Deau, SCFC).jpg
- **On (Grotte médiane de) [698]** — 353 On (Grotte médiane de) - plan et coupe partie nord-est (P. Vandersleyen, 1965).jpg
- **Oneux (Grotte d') [696]** — 354 Oneux (Grotte d') - plan et coupes (1963).jpg
- **Ozer (Trou) [9800]** — 33 Ozer (Trou) - plan de l'ancien et du nouveau réseau (R. Theck, CASA, 1996).jpg
- **Palan (Trou du) [673]** — 193 Palan (Trou du) - plan (J.-L. Nandancé, 1974).jpg
- **Pâtisserie (Grotte de la) [2550]** — 358 Pâtisserie (Grotte de la) - plan.jpg
- **Père Noël (Grotte du) [633]** — 195 Père Noël (Grotte du) - plan et coupe.jpg
- **Persévérance (Grotte) [9799]** — 35 Persévérance (Grotte) - plan et profil (Club Recherche Spéléo Ourthe-Ambleve, 1972).jpg
- **Petit Chalet (Trou du) [626]** — 360 Petit Chalet (Trou du) - plan et coupes (M. Damlot & J.B. Schram, 1972).jpg
- **Petit Palm-Beach (Grotte du) [621]** — 361 Petit Palm-Beach (Grotte du) - plan (Tasier, 1968).jpg
- **Photophores (Trou des) [611]** — 363 Photophores (Trou des) - plan et coupe (Franck & Suyvoet, 1970).jpg
- **Picot (Trou) [610]** — 364 Picot (Trou) - plan et coupe (R. Vandersleyen).jpg
- **Pionnier (Trou du) [601]** — 366 Pionnier (Trou du) - plan et coupes (De Block, 1954).jpg
- **Piromboeuf (Chantoir de) [6444]** — 367 Piromboeuf (Chantoir de) - plan et coupe (R. Vandersleyen, 1960).jpg
- **Pont d'Arcole (Grotte du) [570]** — 368 Pont d'Arcole (Grotte du) - plan et coupe (R. Vandersleyen, 1948-1955).jpg
- **Pont d'Avignon (Grotte du) [Grotte de Nismes] [9766]** — 369 Pont d'Avignon (Grotte du) - plan (R. Vandersleyen).jpg
- **Porte Aïve (Grotte de la) [562]** — 370 Porte Aïve (Grotte de la) - plan et coupe (P. Vandersleyen).jpg
- **Pré au Tonneau (Grotte du) [6938]** — 198 Pré au Tonneau (Grotte du) - plan et coupe (1959-1965).jpg
- **Qui Fume (Trou) [TQF] [1182]** — 208 Qui Fume (Trou) - plan et coupe dessin original (M. Coen & P. Vandersleyen, 1963).jpg
- **Quinet (Trou) [520]** — 371 Quinet (Trou) - plan et coupe (P. Vandersleyen, 1963).jpg
- **Remouchamps (Grotte de) [9780]** — 372 Remouchamps (Grotte de) - plan (Vandersleyen).jpg
- **Renard (Trou du) [477]** — 374 Renard (Trou du) - plan (P. Vandersleyen).jpg
- **Renards (Fosse aux) [9788]** — 10553 Renards (Fosse aux) - fiche (Belgian Cave Guide).pdf
- **Renards (Trou des) [473]** — 377 Renards (Trou des) - plan et projection verticale (M. Lemaire & R. Delescaille, 1970).jpg
- **Réseau de Frênes (Résurgence du) [Résurgence Lucienne] [Puits Roger] [Grotte du Solitaire] [Trou de la Belle Casquette] [9806]** — 157 Frênes (Réseau de) - fiche (Belgian Cave Guide).pdf
- **Revogne (Grotte de) [460]** — 378 Revogne (Grotte de) - plan et coupe (1956).jpg
- **Robert (Trou) [432]** — 380 Robert (Trou) - plan et profil (R. Delbrouck, 1966).jpg
- **Roche Perdue (Gouffre de la) [414]** — 381 Roche Perdue (Gouffre de la) - coupe (GRHS).jpg
- **Ronsombeux (Chantoir de) [9797]** — 67 Ronsombeux (Chantoir de) - fiche (Belgian Cave Guide).pdf
- **Ronveau (Trou) [378]** — 382 Ronveau (Trou) - plan (GSCD, 1979).jpg
- **Rosée (Grotte de) [376]** — 383 Rosée (Grotte de) - plan.jpg
- **Rosière (Grotte de) [373]** — 384 Rosière (Grotte de) - plan et coupe (J. Dubois, 1965).jpg
- **Rouge-Thier (Chantoir du) [9796]** — 37 Rouge-Thier (Chantoir du) - plan et coupe (P. Vandersleyen, 1963).jpg
- **Ruines (Abîme des) [357]** — 385 Ruines (Abîme des) - plan.jpg
- **Saint-Remacle (Trou) [327]** — 386 Saint-Remacle (Trou) - plan et coupes (Desmedt, 1967).jpg
- **Sainte-Anne (Grotte) [323]** — 38 Sainte-Anne (Grotte) - plan, coupe et sections (SC Schaerbeek, 1987).jpg
- **Sainte-Marguerite (Grotte) [320]** — 387 Sainte-Marguerite (Grotte) - plan (Godissart J.).jpg
- **Salamandres (Douve aux) [6975]** — 40 Salamandres (Douve aux) - coupe projetée (GRSC, 2009).jpeg
- **Salamandres (Trou des) [314]** — 388 Salamandres (Trou des) - plan et coupe (Quinif, 1968-69).jpg
- **Sécheval (Chantoir de) [6257]** — 391 Sécheval (Chantoir de) - plan et coupe.jpg
- **Sources inférieure (Galerie des) [9794]** — 10543 Sources inférieure (Galerie des) - plan et coupe (WFS, 1992).gif
- **Sprimont (Grotte) [232]** — 41 Sprimont (Grotte) - plan et coupe (Vandersleyen, 1968).jpg
- **Steinlein (Grotte) [220]** — 394 Steinlein (Grotte) - plan et coupe (Van der Sleyen).jpg
- **Strauss (Grotte) [219]** — 397 Strauss (Grotte) - plan (SC Avalon, 1994).jpg
- **Tartines (Grotte des) [194]** — 399 Tartines (Grotte des) - plan et coupes (Desmedt, 1967).jpg
- **Toubeau (Grotte) [131]** — 404 Toubeau (Grotte) - plan et coupe (ESCM, 1988).jpg
- **Trois Lumerottes (Grotte des) [3 Lumerottes] [113]** — 407 Trois Lumerottes (Grotte des) - plan et coupe (Van der Sleyen, 1960).jpg
- **Trotti aux Fosses (Gouffre du) [107]** — 408 Trotti aux Fosses (Gouffre du) - plan et coupe (Vandersleyen).jpg
- **Trou Bleu (Résurgence du) [Lac Bleu] [Résurgence de Chanxhe] [Carte VMR-PLXIV N°117] [Carte VMR-PL XV N°44] [N° 492-078z] [3618]** — 409 Trou Bleu (Résurgence du) - plan du réseau hydrologique (CRS).jpg
- **Vampire (Grotte du) [88]** — 410 Vampire (Grotte du) - plan et coupes (Desmedt, 1967).jpg
- **Vaux-sous-Olne (Grotte-mine de) [83]** — 412 Vaux-sous-Olne (Grotte-mine de) - plan et coupe (Leclercq).jpg
- **Veronika (?) [9810]** — 14 Chawresse-Veronika (Système) - fiche (Belgian Cave Guide).pdf
- **Veronika (Grotte) [7015]** — 43 Veronika (Grotte) - plan et coupe (CRS CASOA, 1973).jpg
- **Victor (Trou) [63]** — 413 Victor (Trou) - fiche et schéma des galeries (SC les Calcaires, 1967).jpg
- **Vilaine Source (Grotte de la) [51]** — 414 Vilaine Source (Grotte de la) - plan (SSN, 1977).jpg
- **Villers-le-Gambon (Carrière et ancien site d'entraînement spéléo de) [Carrière les Wayons] [9816]** — 419 Villers-le-Gambon (Carrière et ancien site d'entraînement spéléo de) - vue d'ensemble.pdf
- **Wéron (Trou) [9793]** — 209 Wéron (Trou) - plan (synthèse De Bie).jpg
- **Wuinant (Trou) [10406]** — 10526 Wuinant (Trou) - plan et coupe (F. Desmedt et al., 1968).jpg
