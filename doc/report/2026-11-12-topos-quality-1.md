# Topos quality — 2026-11-12 (run 1)

## Scope
- Request: "go through all the validated caves; rename the topos where a more
  logical name is logical; add a favorite field and star the best/clear ones;
  check the web for better topos (certain ones only, into a merge-ready
  folder); write the flow doc."
- Validated caves: 13 at run start, **21 at the end** — the enrichment run
  (`doc/flow/topos-cave-enrichment.md`, run 4) kept validating in parallel
  (Dellieux and Noû Bleû landed at 13:57, Frênes at 13:46, Sainte-Anne /
  Béron Ry at 14:02, Muret / Hôtel / Fosse aux Ours at 14:11). All 21
  processed; caves that appeared mid-run got the same pass after their
  validation completed.
- Renames touch `topo_file.filename` only — the NAS files and
  `relative_path` were never touched, per the user's instruction.

## Renames (61 files)
House scheme: `<Cave display name> - <what it is> (<source>, <year>).<ext>`;
byte-identical duplicates named like the primary plus `(copy N)`, primary =
the cleanest existing name. Duplicates confirmed by sha256 before naming.

| Cave | Files renamed | Example |
| --- | --- | --- |
| Haquin (Trou d') 9805 | 12 (4 unique + 8 copies) | `074_haquin compil.pdf` → `Haquin (Trou d') - plan de synthèse (SSN 2010).pdf` |
| Église (Trou de l') 2621 | 10 (5 + 5 copies) | `Eglise (Trou de l') - fiche.pdf` → `Église (Trou de l') - fiche (Belgian Cave Guide).pdf` |
| Wéron (Trou) 9793 | 5 (3 + 2 copies) | `Weron (Trou ) 2.jpg` → `Wéron (Trou) - plan (synthèse De Bie).jpg` |
| Chawresse-Veronika 9810 | 4 | `Chawresse -veronika (systeme …) - fiche.pdf` → `Chawresse-Veronika (Système) - fiche (Belgian Cave Guide).pdf` |
| Chawresse (Abîme de la) 9811 | 4 | `…anversois ) 4.jpg` → `Chawresse (Abîme de la) - plan (Réseau des Anversois, SC Avalon 1997).jpg` |
| Frênes (Réseau de) 9806 | 16 (10 + 6 copies) | `Fresnes (reseau de) plan 1 - zie ook Lucienne.png` → `Frênes (Réseau de) - planche I - plan.png` |
| Beauregard (Souffleur de) 1877 | 3 | `Beauregard Soufleur.TIF` → `Beauregard (Souffleur de) - plan et coupe du système (GRSC 2007).tif` |
| Han (Grotte de) 9815 | 1 | `Han (grottes de).jpg` → `Han (Grotte de) - plan du réseau (Vandersleyen).jpg` |
| Hotton (Grotte de) 9767 | 1 | `Hotton (grotte de).jpg` → `Hotton (Grotte de) - plan et coupe (Vandersleyen 1958-1961).jpg` |
| Remouchamps (Grotte de) 9780 | 1 | `Remouchamps (grotte de).jpg` → `Remouchamps (Grotte de) - plan (Vandersleyen).jpg` |
| Sainte-Anne (Grotte) 323 | 2 | `sainte-Anne (grotte) 2.jpg` → `Sainte-Anne (Grotte) - plan, coupe et sections (SC Schaerbeek).jpg` |
| Béron Ry (Chantoir du) 6436 | 2 | `Béron Ry (Chantoir).jpg` → `Béron Ry (Chantoir du) - plan et coupe en long (Briffoz).jpg` |
| 0-file caves (Belvaux, Lorette ×2, Waerimont, Noû Bleû) | 0 | nothing to rename |

Every rename identified from the file's own content (read every one of the
28 unique files locally: pdftotext for the fiche PDFs, visual reads for the
scans). Surveyor/years taken from the printed footers only; where the year
could not be read with certainty it was left out (`Wéron (Trou) - plan et
coupe (Vandersleyen).jpg` — the footer line is cut at the scan edge).

## Stars (favorite = 1, exactly one per cave with files)

| Cave | Starred file | Why |
| --- | --- | --- |
| Haquin 9805 | `Haquin (Trou d') - plan de synthèse (SSN 2010).pdf` | complete modern synthesis of the whole system (same file Grottocenter hosts — sha-identical) |
| Église 2621 | `Église (Trou de l') - fiche (Belgian Cave Guide).pdf` | fiche = the single best entry point (surveys split over plan/coupe sheets) |
| Wéron 9793 | `Wéron (Trou) - plan (synthèse De Bie).jpg` | the De Bie synthesis plan |
| Veronika 9810 | `Chawresse-Veronika (Système) - fiche (Belgian Cave Guide).pdf` | fiche covers the whole system |
| Chawresse 9811 | `Chawresse (Abîme de la) - plan et coupe (Vandersleyen 1975).jpg` | classic part, plan+coupe on one sheet (footer verified: 2/4/1975) |
| Frênes 9806 | `Frênes (Réseau de) - fiche (Belgian Cave Guide).pdf` | surveys split amont/aval; the fiche covers all of it |
| Beauregard 1877 | `Beauregard (Souffleur de) - plan et coupe du système (GRSC 2007).tif` | the 3573 m full-system survey |
| Han 9815 | `Han (Grotte de) - plan du réseau (Vandersleyen).jpg` | the only file |
| Hotton 9767 | `Hotton (Grotte de) - plan et coupe (Vandersleyen 1958-1961).jpg` | the only file |
| Remouchamps 9780 | `Remouchamps (Grotte de) - plan (Vandersleyen).jpg` | the only file |
| Sainte-Anne 323 | `Sainte-Anne (Grotte) - plan, coupe et sections (SC Schaerbeek).jpg` | the complete modern survey (plan + sections + coupe idéale, all four réseaux) over the 1953-60 Vandersleyen |
| Béron Ry 6436 | `Béron Ry (Chantoir du) - plan et coupe en long (Briffoz).jpg` | the global sketch (plan + coupe) over the loose profile sketch |

Also shipped (code, not data):
- migration `20261112_000003_topo_file_favorite.php` (narrow ALTER, applied),
- star + toggle on the detail page (`?action=favorite_toggle`, set-not-
  toggled, `return_to` prefix-checked), read-only star on the share page,
- favorites sort first in `Topo_Cave::get_files()` / `Topo_File::get_by_cave()`,
- spec REQ-507 + REQ-002 display-name semantics + AC-507, AGENTS.md topos
  sections updated.

## Web check (per cave, certain downloads only)

| Cave | Finding |
| --- | --- |
| Belvaux (Gouffre de) 9814 | no public topo (site in the animal park domain; GC entrance 363 has no documents) |
| Lorette-Rochefort 9752 / 411 | no public topo (show cave, Domaine des Grottes de Han; GC only bibliography stubs) |
| Han 9815 | newer official surveys not published; Vandersleyen plan stays the best available |
| Bois de Waerimont 3 | **downloaded**: `BDW_Topo_CaveX.jpg` (3D model render of the network, SC Avalon discovery page — the only survey-like image published for it) |
| Veronika / Chawresse 9810/9811 | library already holds the GRSC 1984 + SC Avalon 1997 sheets — nothing better public |
| Hotton 9767 | GC holds 21 bibliography articles (incl. "La nouvelle topographie de Hotton", Écho de l'égout 40), no downloadable survey — noted, not downloaded |
| Remouchamps 9780 | nothing better public |
| Haquin 9805 | GC hosts `haquin.pdf` (doc 15857, SSN) — **sha256-identical to the starred library file**, skipped |
| Frênes 9806 | library holds the full SSN set — nothing better public |
| Noû Bleû 739 | no public topo (restricted access; GC/api + collectif pages have none) |
| Dellieux 9792 | **downloaded**: the complete Belgian Cave Guide fiche n°25 topo set — plan a+b, coupe projetée a+b, coloured system overview (`werdel.gif`, names DELLIEUX and WERON), plus fiche n°25 printed to PDF (letter, like the library's other fiches) |

All downloads verified visually after download (content shows the cave or
its system). Sources: `api.grottocenter.org/api/v1/entrances/<id>`,
`scavalon.be/avalonnl/fiches/fich25.htm` + `topo25*.htm`,
`scavalon.be/avalonnl/discov/bdw.htm`.

## Inbox (merge-ready)

The flow now writes verified downloads to **two** mirrored trees (added on
the user's request after this run): the server inbox below, and the local
Synology Drive folder `/home/roanb/Documents/Topos/SynologyDrive/Speleo -
Topo's/` — which syncs straight into `Speleo - Topo's` on the NAS, so the
manual NAS copy step is no longer needed. This run's 7 files were copied to
the local sync folder as well; the scan will index them once they arrive.

The server inbox (`util/tmp/topos-inbox/`) was deleted by the concurrent
enrichment run mid-session and has been rebuilt from the local originals —
same tree, same 7 files. Copy the `Belgie/` folder over `Speleo - Topo's/`
and merge; the scan then indexes the files and the folder-name match (exact
cave name) links them automatically:

```
Belgie/Namen/Dellieux (Chantoir)/
    Dellieux (Chantoir) - fiche (Belgian Cave Guide).pdf
    Wéron-Dellieux (Système) - plan a.gif
    Wéron-Dellieux (Système) - plan b.gif
    Wéron-Dellieux (Système) - coupe projetée a.gif
    Wéron-Dellieux (Système) - coupe projetée b.gif
    Wéron-Dellieux (Système) - vue densemble (SC Avalon).gif
Belgie/Namen/Bois de Waerimont (Réseau du)/
    Bois de Waerimont (Réseau du) - modèle 3D du réseau (SC Avalon).jpg
```

7 files, none indexed in the database yet (deliberately — the scan does that
after the copy). The Dellieux images are the source site's web-resolution
GIFs (≈ 600×445): the only published digital surveys of that system.

## Failures / notes
- `save()` on the skeleton models rewrites the whole row; with the enrichment
  run active the renames/stars therefore went through guarded narrow UPDATEs
  (`WHERE id = ? AND filename = <expected>`), zero skips. The apply script is
  the reference: `tmp/topo_quality_apply.php` (dry-run default, `--execute`).
- Headless chromium hung printing fich25 until the page's live scripts were
  stripped and the network blocked (`--host-resolver-rules="MAP * ~NOTFOUND"`)
  — the recipe is in the flow doc.
- Concurrent enrichment run validated 8 caves during this pass; all were
  folded in. The pass is idempotent — re-running it picks up later-validated
  caves (name-drift guard + star re-set).
- Frênes duplicates: two `_1` twins per published plate were confirmed
  sha-identical before the `(copy N)` names were assigned.
