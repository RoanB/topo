# Topos enrichment — 2026-11-12 (run 5)

Remark-handling pass over `doc/report/topos-enrichment-open-questions.md`.

## Scope
- Request: "went through the open-questions file — handle my remarks and all
  possible topics; a length difference under 10% is not something we care
  about, put that in the flow; keep only the still-open topics in the file".
- Items read: 82 open items under 40 cave headings (runs 1–4) plus the
  catalogue-wide section.
- Resolved: 73 — by the user's own remark, by a source check, or by the new
  10% materiality rule. Carried over: 16 items in the file (9 unchanged from
  it, 7 new: the Veronika row curation, the Géoportail-duplicate policy note,
  the inventory-only-figures theme, 9794's two rival totals, 5627's contested
  depth, and the two on-site checks that lived only in the cave notes —
  2621's P6 and 9793's pitch codes). The Pré au Tonneau commune came out of
  the file: the inventory settles it as Rochefort, section Jemelle (593-057z).
- Method: the user's inline remarks applied as written; for everything else
  four read-only research passes (Lesse/Han region, Tilff–Comblain group,
  small caves and their figures, history and figure details) against SC
  Avalon's De Bock tables, the Domaine des Grottes de Han, Grottocenter's
  API, the Walloon karst inventory's ArcGIS service, CWEPSS/Eco Karst PDFs,
  the UBS key pages and Spéléo-Secours. All writes went through the CLI route
  (`tmp/oq_apply.php`, `tmp/oq_apply2.php`, `tmp/oq_apply3.php`,
  `tmp/oq_apply4.php`), each dry-run first.

## Flow changes
- `doc/flow/topos-cave-enrichment.md`: a **length differences under 10% do not
  matter** ground rule added (under 10% = survey noise: keep the row's value,
  no notes line, never a reason to withhold `validated`; from 10% up prefer
  the newest dated survey and log old → new). Referenced from the web-lookup
  section and from Step 5's "do not set validated when" list, and Step 6 now
  says a notes line the user has decided is resolved gets dropped.
- Same file: a new **"where the numbers actually come from"** paragraph — a
  Grottocenter record authored by *Géoportail de la Wallonie* is an inventory
  echo (and can be a duplicate entrance for a hole GC already carries), the
  SC Avalon `cib_long.htm` tables are the speliometric reference and how to
  read their `128 | 0 | −80 | −128` columns, cartodoc's fiches answer through
  the KARST ArcGIS service, and GC's UI through `api/v1/entrances/{id}`.

## Data corrections
| Cave | Field | Old → new | Source |
| --- | --- | --- | --- |
| 9805 Haquin (Trou d') | location | "Assesse" → **"Lustin"** | user remark (entrance lies on the Lustin side of the Fond d'Hestroy) |
| 739 Noû Bleû | length_m | 3723 → **3753** | user remark; SC Avalon 2025 table |
| 323 Sainte-Anne | depth_m | 35 → **38** | user remark; Walloon inventory fiche 426-050z gives 37.8 m with the 2715 m of the 2019 SC Nederland revision |
| 51 Vilaine Source | depth_m | (blank) → **14** | Walloon register sheet (linked as files 72/73) |
| 9794 Sources inférieure | length_m / depth_m | 2500 / 56 → **2224 / 52** | Speleo Nederland topo via the SC Avalon/De Bock tables (mirrored by Wikipedia); GC/inventory gave 2500/56, the old guide 1890/53 |
| 2621 Église (Trou de l') | latitude / longitude | 50.353320 / 4.901100 → **50.354144 / 4.902633** | the stored point came from GC 156050, a 2026 *Géoportail* duplicate 150 m off; GC 10631 is the surveyed entrance (1065 m / 78 m, UBS training cave) |
| 2621 Église (Trou de l') | grottocenter_id / url | 156050 → **10631** | as above; the key was freed by nulling the id on the already-archived twin 9808 (its url is left as the breadcrumb) |
| 709 Nys | depth_m | (blank) → **5** | Grottocenter record (Géoportail-sourced; now flagged as such in the notes) |
| 6938 Pré au Tonneau | location | "" → **"Rochefort"** | Grottocenter's own record + the Lhomme phasing (Quinif, Regards 81); the Andenne alternative is flagged in the notes and the open questions |

## Rows retired
- **6873** "Ours (Fosse aux) [SSW-o17] [SGB 186W-119]" (GC 151774) archived —
  the legacy Grottocenter twin of 1210 Fosse aux Ours, asked for by the user
  ("clear up legacy"). It held no description and no files; its point sits
  30 m from 1210's.
- **2596** "Dellieux (Chantoir)" (GC 156075) archived as the Géoportail twin
  of 9792 — verified, not assumed: the Walloon karst inventory holds exactly
  one *Dellieux* fiche (534-043z, Chantoir, X 188.194 / Y 116.059) and the two
  Grottocenter records sit 16 m apart, the second authored by the 2026
  Géoportail import on an empty cave record.
- **9781** "Neptune (Grottes de) [ex Grottes de l'Adugeoir]" (GC 20255)
  archived as the name-twin of 1998, on the user's decision — the merge the
  Vilaine pair (51/9765) already got. Its single additional link (file 114,
  whose primary cave is 1998) was retired with it, so the 1953 plan stays on
  the surviving row.
- **Two twin claims withdrawn after checking.** The pass had flagged 5063
  "Wéron (Trou) [Chantoir U] [SSW-W8] …" and 7015 "Veronika (Grotte)" as thin
  duplicates too; the inventory says otherwise — 534-137z is the *Chantoir
  amont du Wéron* (the upstream swallow, a separate feature) and 426-056z is
  the *Veronika* cave in its own right (1100 m / 22 m, Lambert 236.745 /
  139.300), and 7015 is the row holding the Veronika topo. Both stay; the
  Veronika row-curation question is in the open-questions file. Nothing is
  archived on a name-and-distance guess.

## Description corrections
- **9815 Han** — the Salle du Dôme untangled: 62 m floor-to-dome (the cave
  now says 64 m) and **145 m along the diagonal**, which tourism texts crossed
  into "145 m high"; the system's 110 m vertical range sourced (+65 above the
  entrance, −45 at the Belvaux dives, and the Salle d'Armes 110 m under the
  summit).
- **633 Père Noël** — the 128 m depth the row carries is now in the text with
  its split (−80 m dry, −128 m on the Pauwels 1991 dive).
- **9812 Bernard** — the fatal flood pulse dated: **1963** (Spéléo-Secours
  archives, Regards 84), not "the 1960s".
- **1182 Qui Fume** — CSIS designation dated **7 January 1999** (near-
  contemporary Echo de l'Égout 41, the EEA register also reads January 1999;
  Eco Karst 69's 13 February 1999 kept as the variant), and the status
  explained as a per-cave ministerial decree under the 1995 government order.
  The "3 Oct 1962 / 30 m entry shaft" meta-note rewritten: the shaft belongs
  to the Puits des Vaux.
- **1876 Bebronne** — the unsourced "Bebronne proper is nearly 700 m (SGIB)"
  claim removed; 1262 m stands as the Bebronne–Clisore system total.
- **889 Malacord** — the linked "Trou du Renard" sheet explained: a separate
  small cave of the property with its own inventory fiche (496-087z, 145 m /
  14 m), so it never contradicted the Grande Grotte's 1229 m.
- **9767 Hotton** — "the sister cave Isbelle reaches the same underground
  river" scoped to what the fiches support: separate karst circuits,
  resurgences 300–400 m apart (inventory: Isbelle → Fontaine de Thôt, Hotton
  → the Ourthe at Hampteau, ≈380 m apart).
- **323 Sainte-Anne** — 38 m as the row's figure with the guide's 35 m
  attributed, and the March 2025 sump dive added: Sainte-Anne and Manants are
  one 4340 m system (Nicky Kuijpers, Speleo NL).
- **51 Vilaine Source** — the "the row's province field says Liège" aside
  removed from the text; the commune and province stand on their own
  (Epu-Karst, Wikipedia, the heritage register all agree).
- **1453 Crevés** — 27 m labelled as the inventory's, and the 1959 rescue
  attributed: the Domaine's 41 h, the 48 h variant untraceable.
- **1625 Chaise** — discovery year on the discoverers' own account (1997,
  which GC and GrottoMap echo); the "1999" claim was found nowhere.
- **5627 Morville n°1** — "also listed as the Chantoir de Valentin" softened:
  the fiche knows only "1 de Morville" and Valentin is a place-name 400 m off.
- **9756 Éprave** — discharge phrased as ~800 l/s with 600 l/s as the
  low-water minimum (they were never rivals).
- **2622 Second Trou de l'Église** — the row is not a twin: the Walloon
  inventory (fiche 53/4-039z) files it as the flood-overflow chantoir of the
  Trou de l'Église.
- **9794 Sources inférieure** — the figure sentence follows the new row
  values with the older ones attributed.

## Notes cleaned
37 notes lines dropped as decided, 14 replaced with the decided statement and
6 added (Han-system cross-references on 633/1453, the Manants–Sainte-Anne
system on 323/885, the entrance re-point on 2621, the Vilaine depth
provenance, the Pré au Tonneau commune conflict). Nothing was wiped wholesale:
every line went because the row, the description or a source now settles it —
and the to-check items that remain are in the open-questions file.

## Closed by the 10% rule (no data change)
9811 Chawresse 5600 vs 5651/5654 · 9793 Wéron 3600 vs 3610 · 739 Noû Bleû
3723 vs 3753 · 3291 Bretaye 1715/1721/1726 · 9812 Bernard 960 vs 1010 · 51
Vilaine 1000 vs 1061 · 1998 Adugeoir 1502 vs 1627 · 1 Émotions 2092 with ~90 m
estimated · 1019 Isbelle ">1000" vs 1200 · and the sub-metre depth pairs 1210
(80 vs 81.3), 6773 (61 vs 62), 3291 (30 vs 31), 1278 (38 vs 39), 1998 (24 vs
25), 885 (66.7 vs 67).

## Also settled this pass
- 1624 Chalet: named **"Chalet (Grotte du) [Grotte d'Aywaille] [Fontaine
  d'Aywaille]"** on Dubois (1982) and UBS Regards 57, with a note separating
  it from the Remouchamps show cave in the same commune.
- 9811 Chawresse: junction dates on the guide (Bétonnière November 2006,
  Anversois 1995) and **Boubou is P30** in text and rigging row, per the user.
- 9814 Belvaux: siphon **45 m**, per the user.
- 10406 Wuinant: depth **56 m** kept, per the user.
- 9792 Dellieux: GC entrance **11615** confirmed as the surveyed one; 156075
  is a 2026 Géoportail duplicate 10 m off.
- 9793 Wéron: UBS gating confirmed as current (sport-guiding only, Rue du
  Centre servitude, cemetery parking, keys at the Maison de la Spéléologie) —
  the description already said so; the Avalon "not gated" text is ~1999.
- 633 Père Noël: 26 December 1964 (Domaine, Le Soir, La Libre; RTBF alone
  says 24 December).
- 1216 Fontaine de Rivire, 1624 Chalet, 6938 Pré au Tonneau, 709 Nys, 9756
  Éprave, 5627 Morville: figures traced to the inventory/GC and confirmed
  against the Wikipedia lists that cite them.
- 512 Ramioul (GC's `isTouristic=false`) and the GC fragmentation records at
  3291/1123/9810: Grottocenter-side, nothing to do here.

## Verification corrections
Before trusting them, every inventory- or fiche-derived claim was re-read at
the Walloon karst inventory (the KARST ArcGIS service) and the sources
themselves. Four did not survive and were withdrawn — three of them had
already reached a row:
- **709 Nys** — a 5 m depth had been stored; the inventory's dénivellation is
  empty, Wikipedia prints "NC" and Grottocenter stores 0. The field is back to
  blank and the note says it is a gap.
- **1625 Chaise** — a "1997" discovery year (attributed to the discoverers)
  and a "Trou Mouteriau, 1400 m / 110 m" record used to explain the 110 m in
  Echo Karst 59: the club's own archived discoveries page and Echo Karst 59
  both say **1999** (the kilometre of development by 2003), and no *Mouteriau*
  cave exists in the inventory at all. The 110 m is the system's drop — the
  chantoir d'Evrehailles down to the Résurgence de la Gare — as the quoted
  passage shows.
- **9756 Éprave** — "600 l/s minimum" appears in no reachable source; the
  discharge is now 800 l/s average (showcaves) with the 650 l/s gauged in the
  July 2011 tracing campaign (Eco Karst 85).
- **5627 Morville n°1** — "Chantoir de Valentin" had been called a place-name
  rather than an alias: the spéléometric lists title the row *Chantoir de
  Valentin ou Chantoir n°1 de Morville* and SC Avalon lists it as such, so the
  alias stands (with the inventory's 551-115z "Perte amont de Valentin" as a
  separate nearby site). The row's 94 m is now flagged against the inventory's
  90 m and the Spelerpes 2015/1 rectification to −76 m.
The rest checked out at the inventory: Sainte-Anne **37.8 m** with the 2715 m
(426-050z, the user's 38 m stands on the same revision), Bebronne's 1262 m as
*Grotte Bebronne* with the 315 m *Chantoir de Clisore* (428-032z / 428-030z),
the Vilaine Source's **1061 m / 14 m** (533-010z — the depth is the
inventory's, not just the register sheet's), the Trou du Renard as its own
fiche 496-087z at **145 m / 14 m**, Éprave 885/41 (592-021z, commune
Rochefort, section Éprave), the Chalet 998/18 (493-088z, Aywaille), Fontaine
de Rivire 1101/30 (495-034z), Morville 950 m (551-029z) and Pré au Tonneau's
commune **Rochefort, section Jemelle** (593-057z, which also carries 948 m
against the circulated 928 m — inside the 10% rule). The Géoportail authorship
of a long list of these rows is why they read as confirmations of themselves.

## Failures
- Grottocenter's UI and `cartodoc.wallonie.be` render as empty JavaScript
  shells: worked around with `api.grottocenter.org/api/v1/entrances/{id}` and
  the KARST ArcGIS service, but the fiche printouts themselves were never
  seen — several "the inventory says X" values stay single-sourced.
- `grottes-remouchamps.be` and `ubs-fspe.be` do not resolve (the live sites
  are `lesgrottes.be` and `speleoubs.be`).
- **One research pass reported inventory claims that did not exist** — see
  *Verification corrections*. It reached the catalogue before the check, so
  the flow now demands a re-read at the source before a figure is stored.
- The printed Echo Karst 59 became reachable in the end (its 1999 and 110 m
  sentences are quoted above), but the ESB club site itself is dead DNS and
  its page survives only in the Wayback snapshot of 2009.
- Mini-Ardenne's Trou des Crevés POI never surfaced, so the 48 h variant stays
  an unquoted claim.
- One research subagent hit a provider rate limit and was retried with a
  tighter budget; its Bebronne/Malacord items came back complete.

## User actions needed
See `topos-enrichment-open-questions.md`: the keyholder calls (9792, 9810),
the access questions (889, 1210, 1248), the on-site checks (9794's ropes,
9793's pitch codes, 2621's P6), Remouchamps' unexplained +1000 m, Nou Maulin's
flood threshold, which total 9794 should carry (club 2224 m against the
inventory's 2500 m), the contested 5627 depth (94 / 90 / −76 m), whether 2622
keeps the imported figures, and which row should carry the Grotte Veronika.
The Pré au Tonneau commune is settled (Rochefort, section Jemelle), and the
Adugeoir / Neptune pair and the Dellieux Géoportail twin are retired.

## Follow-up decisions taken during the pass
- The user asked, before anything was archived, whether the twins were really
  twins rather than separate entrances — that check saved two rows (see *Rows
  retired*) and is now the rule for this class of candidate.
- The Adugeoir / Neptune merge and the Dellieux twin retirement, as above.

## Sources
- SC Avalon — *De langste / diepste grotten van België*
  (https://www.scavalon.be/avalonnl/cib_long.htm) and the Belgian Cave Guide
  fiches 02, 05, 07, 08, 15, 23, 24, 25.
- Domaine des Grottes de Han — Explorations, Hydrologie, the Père Noël
  expedition page.
- Grottocenter API (entrances 362, 363, 10627, 10628, 10629, 10631, 11613,
  11614, 11615, 151709, 151774, 153605, 156049, 156050, 156075, 160850,
  161024, 161262, 161297, 161774, 161850, 162436, 20286).
- Walloon karst inventory via `geoservices.wallonie.be` (KARST MapServer,
  fiches 53/4-039z, 53/4-040z, 426-050z, 428-032z, 496-087z, 496-088z,
  496-173z, 555-007z, 555-011z, 555-028z).
- UBS — Clés d'accès aux cavités UBS (https://www.speleoubs.be) and ROI Livre 3.
- Spéléo-Secours Belgique — statistical article (Regards 84, 2017).
- CWEPSS — Echo de l'Égout 41, Eco Karst 69 and 102; Epu-Karst (Furfooz,
  Lesve/Vilaine).
- Wikipedia FR — longest/deepest cave lists, Spéléologie en Belgique,
  Grottes de Goyet, Ferrières (Belgique); EEA EUNIS (TQF 333424);
  Peeters & Ek, *Landscapes and Landforms of Belgium & Luxembourg*.
