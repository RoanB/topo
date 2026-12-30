# Topos enrichment — 2026-11-16 (run 1)

## Scope
- Request: "start with the first one that is not validated, sort by longest first" (default visible/REQ-405, not-complete scope).
- Scope selector: `tmp/first_not_validated.php` (read-only) → **189** visible, not-complete, not-validated candidates.
- Caves in scope (ordered longest → shortest): 5806 Rostenne (Chantoir de) 1179 m, 837 Michaux 1127 m, 9769 La Merveilleuse 850 m, 699 On (Nouvelle grotte de) 832 m, 8373 Nutons 810 m, 1495 Abîme de Comblain-au-Pont 807 m, 9803 Laide Fosse 800 m, 1468 Trou des Côtes 759 m, 9786 Lesve 751 m, 50 Étang de la Villa des Hirondelles 748 m, 9796 Rouge-Thier 729 m, … (189 total).
- Caves processed: **1** (Rostenne, id 5806) — **partially** done (description written, location filled; no rigging lists, not validated).

## Per cave
| Cave | Files linked | Description | Rigging lists | Validated | Issues |
| --- | --- | --- | --- | --- | --- |
| Rostenne (Chantoir de) (5806, Onhaye, 1179 m / 81 m, GC 152845) | 0 (no 90% match) | written (h3 sections: Approach, Entrance, The cave, Rigging, Sources) | none — no rigging/equipment documented in consulted sources (entrance has a 4 m shaft per inventory, but no rope/equipment details stated) | no | no linked topo files; rigging situation unresolved; SC Avalon timeline names "Chantoire du Fond de Rostène" (Jul 2007, 300 m / −60 m, J. Simus) alongside "Chantoir de Rostène" (GRPS, Aug 2007 700 m / −81 m, >1000 m Oct 2007) — attributed in text but the relation between those two mentions could not be confirmed from the consulted sources |

## Matches rejected (90% rule)
| File | Considered for | Why rejected |
| --- | --- | --- |
| 111 `Speleo - Topo's/Belgie/Namen/110_chantoir de normont plan 2011.pdf` | Rostenne (5806) | Low/distant suggestion only (score 15, signal: filename words "chantoir de"); no cave name/commune match, different cave (Normont) — not 90% |
| 110 `Speleo - Topo's/Belgie/Namen/110_chantoir de normont plan 2011_1.pdf` | Rostenne (5806) | Same as above (Normont) |
| 4 `Speleo - Topo's/Belgie/Luik/Adseux (chantoir d') 2.jpg` | Rostenne (5806) | Generic "chantoir de" token only, different cave/region — not 90% |
| 5 `Speleo - Topo's/Belgie/Luik/Adseux (chantoir d').jpg` | Rostenne (5806) | Generic "chantoir de" token only, different cave/region — not 90% |
| 226 `Speleo - Topo's/Belgie/Bannis (chantoir des).jpg` | Rostenne (5806) | Generic "chantoir" token only, different cave — not 90% |
| 129 `Speleo - Topo's/Belgie/Namen/chantoir de normont coupe arbre -profondeville2011.pdf` | Rostenne (5806) | Generic "chantoir de" + Normont, different cave — not 90% |
| 248 `Speleo - Topo's/Belgie/Cheffosse (chantoir de).jpg` | Rostenne (5806) | Generic "chantoir de" token only, different cave — not 90% |
| 329 `Speleo - Topo's/Belgie/Malopates (chantoir des).jpg` | Rostenne (5806) | Generic "chantoir" token only, different cave — not 90% |

No linked or unassigned files carried a name/commune/content signal for Rostenne; `Topo_Suggest` returned only low-confidence generic "chantoir" matches (none linked).

## Data corrections
| Cave | Field | Old → new | Source |
| --- | --- | --- | --- |
| Rostenne (Chantoir de) (5806) | location | "" → "Onhaye" | Walloon karst inventory fiche 537-014z (ArcGIS KARST/MapServer/0, NUM_AKWA 537-014z: commune Onhaye); consistent with Grottocenter 152845 coordinates (50.273845, 4.870188) |

No coordinate changes (GC/inventory position not clearly contradicted). `country` left as stored ("BE - België"). `length_m`/`depth_m` (1179 m / 81 m) consistent across Grottocenter, the Walloon inventory and the SC Avalon progression (no change).

## Failures
- No topo files linked to this cave and no readable topo PDFs available for it in the library; description and figures rely on web/inventory sources only.
- No rigging or rope/equipment details found in consulted sources (Grottocenter API 152845, Walloon karst inventory 537-014z, SC Avalon cib_long). The 4 m entrance shaft is documented but not its equipment; rigging situation could not be resolved, so no rigging list was created and the cave was not validated.
- The relation between SC Avalon's July 2007 entry "Chantoire du Fond de Rostène" (300 m / −60 m, J. Simus) and the "Chantoir de Rostène" (GRPS, 700 m / −81 m Aug 2007, >1000 m Oct 2007) is not confirmed by the consulted sources; both are reported/attributed in the description without asserting they are the same site beyond what the inventory/GC state for 537-014z.

## User actions needed
- **Rigging / access details:** no rigging is documented in the consulted sources for this 81 m-deep cave (beyond the 4 m entrance shaft noted in the inventory). If a club/topo gives equipment, rope lengths or pitch details, add a named rigging list in the cave form and re-evaluate validation.
- **SC Avalon 2007 timeline:** confirm whether "Chantoire du Fond de Rostène" (300 m / −60 m, J. Simus, Jul 2007 on cib_long) refers to the same cave as inventory 537-014z / GC 152845 or to a nearby site (note: KARST also lists 538-584z "Chantoir temporaire du Thaleweg de Rostenne" in Dinant as a different feature).
- **Topo files:** no files in the library matched Rostenne; any future scan/import of Rostenne topos should be checked against this cave.

## Sources
- Grottocenter (API): https://api.grottocenter.org/api/v1/entrances/152845 (entrance 152845, Rostenne (Chantoir de), 1179 m / 81 m, BE, Géoportail de la Wallonie / reviewed Biboc, description citing inventory 537-014z)
- Walloon karst inventory (ArcGIS SOL_SOUS_SOL/KARST MapServer/0, NUM_AKWA 537-014z): Chantoir de Rostenne, Onhaye, 537-014z, 1179 m / 81 m — https://cartodoc.wallonie.be/fiches/?ctx=karst&srv=id&value=537-014z
- SC Avalon — The longest and deepest caves in Belgium: https://www.scavalon.be/avalonuk/cib_long.htm (2007 exploration timeline: Fond de Rostène 300 m / −60 m, J. Simus; Chantoir de Rostène 700 m / −81 m GRPS, >1000 m Oct 2007)

## Applied changes (CLI)
- `tmp/enrich_5806_rostenne.php --execute` (2026-11-16): set `location` = "Onhaye"; wrote sanitized HTML description (1992 chars). `validated` left 0; no rigging lists created; no files linked.
