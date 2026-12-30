# Topos enrichment — open questions

Collected during the enrichment runs. Each item is a remark the user (or a
future run) should handle; the enrichment run itself does not stop on them.
Checked boxes are resolved. Newest items on top per section.

The 2026-11-12 remark-handling pass decided or sourced everything else that
was listed here: those choices are in the rows, the cave notes and
`2026-11-12-topos-enrichment-5.md`. What is left below needs a human answer,
a phone call or a pair of boots — a web check will not settle it.

## Data model / catalogue-wide

- [~] **Which row carries the Grotte Veronika?** (new, 2026-11-12) — two rows
  describe it: **9810** "Veronika (?)" (GC 10629) sits on the Grottocenter
  *Chawresse - Veronika (système)* record and therefore carries the system's
  5600 m / 85 m, while **7015** "Veronika (Grotte)" (GC 151632) mirrors the
  Walloon inventory's own Veronika fiche (426-056z: **1100 m / 22 m** at
  Lambert 236.745/139.300) and is the row holding the topo file 43
  "Veronika (grotte).jpg". They are not twins — the inventory knows one
  Veronika, so one of the two rows should be the cave (with the cave's own
  figures) and the other should either retire or become the entrance record.
- [~] **Géoportail duplicates — what was done and what is not one** (2026-11-12)
  — the CSV section of the Grottocenter import carries thin rows authored by
  the *Géoportail de la Wallonie* account next to the older surveyed record.
  Checked against the karst inventory before retiring anything:
  **2596** "Dellieux (Chantoir)" (GC 156075) *was* a twin — the inventory
  holds exactly one Dellieux fiche (534-043z) and the two records sit 16 m
  apart — and is archived; **9781** Neptune is archived as the name-twin of
  1998 Adugeoir, its one additional link retired with it. **5063** "Wéron
  (Trou) [Chantoir U] [SSW-W8] …" is *not* a twin: it is the inventory's
  *Chantoir amont du Wéron* (534-137z), the upstream swallow, so it stays. If
  more candidates turn up, compare against the inventory's fiches first — the
  name-normalising dedupe (`util/bin/topos_dedupe_caves.php`) cannot see any
  of these, since both rows carry a `grottocenter_id`.
- [~] **Inventory-only figures on the row** (new, 2026-11-12) — Grottocenter
  records authored by *Géoportail de la Wallonie* mirror the Walloon karst
  inventory rather than observing the cave; several rows carry their numbers
  with no club survey behind them (Goyet 20 m, Crevés 27 m, Nys 918/5, the
  Vilaine depth). They are sourced, not confirmed, and each says so in its
  cave notes.

## Per cave

### 9794 Sources inférieure (Galerie des)
- [~] Which total the row carries (new, 2026-11-12): it now holds **2224 m /
  52 m** — the Speleo Nederland topo as summed on the SC Avalon / De Bock
  table — while the Walloon inventory (538-245b) and Grottocenter say
  **2500 m / 56 m**, and the inventory carries that same 2500/56 for the
  *Sources sup* record too, which reads as the whole Galerie rather than this
  level. The old guide says 1890/53. The difference is over the 10% threshold,
  so it is a real choice: club survey or official inventory.
- [~] Fixed ropes: the guide contradicts itself ("could be in place" vs
  "none present", 1990s text). On-site check — the 2021 report found the two
  pitches unequipped that day.

### 5627 Morville n°1 (Chantoir de)
- [~] Depth is contested (new, 2026-11-12): the row's **94 m** (Grottocenter,
  the spéléometric lists, SC Avalon) against the inventory's **90 m** and its
  own text "−90 m", and the Spelerpes 2015/1 rectification to **−76 m** on
  Eric Walch's reading. The club's own note is the tiebreaker.

### 9780 Remouchamps (Grotte de)
- [~] Length: the row keeps 3883 m (Grottocenter, the Avalon/De Bock table,
  Peeters & Ek ~3900 m, the show cave's school dossier ~3.5 km) but the
  surveys on the Avalon sheet sum to 2883 m and its compilers write that the
  origin of the extra 1000 m is unknown to them. Only the club (or J.-L. De
  Bock's archive) can say what was added.

### 6773 Nou Maulin (Trou du)
- [~] Flood threshold: 14–15 m³/s (club blog/Scavalon) vs >30 m³/s
  (Géoportail fiche). Nothing online settles it; this decides whether a wet-
  weather visit is sensible, so a local answer is worth having.

### 9792 Dellieux (Chantoir)
- [~] Keyholder for the UBS R.O.I. padlock: the guide names Y. Dubois with
  1999 contact details. Needs a call, not a lookup.

### 9810 Veronika (?)
- [~] Keyholder for the tunnel door: the guide (2006) names Pol Xhaard, a
  2011 note describes a door that opens from the inside without a key. The
  water company owns the works — verify the current arrangement.

### 1210 Fosse aux Ours (Grotte de la)
- [~] Access runs through SC Cascade (guided visits only, e-mail request);
  no winter visits (bat roost). Confirm the contact is still the right one.

### 889 Malacord (Grotte de)
- [~] Access: the owner banned even the exploring club in the 1990s and the
  entrance is reportedly used as a shed; no current arrangement is
  documented anywhere. Needs an owner contact before anyone plans a visit.

### 1248 Fissures (Grotte aux)
- [~] Access: quarry-controlled; no agreement between the quarry and the
  CRSOA since 2003, and the Noû Bleû convention (2013) covers only the wider
  site. Current permission unknown.

### 2622 Second Trou de l'Église (Chantoir du)
- [~] The row carries 1065 m / 78 m, which are the Trou de l'Église's own
  surveyed figures (2621) — the inventory records no speleometry for this
  flood-overflow entrance. Decide: blank the two fields, or keep them with
  the attribution the description now gives.

### 9793 Wéron (Trou)
- [~] The 1993 synthesis prints R6/R4 on the Chauve-souris/Etincelles shafts
  where the guide writes P6/P4 — the code mapping still needs checking
  against a visit.

### 2621 Église (Trou de l')
- [~] P6 on the Van de Voorde surveys (Réseau du Cimetière) is unexplained —
  on-site check.

## Loop run 2026-11-16 09:36 (automated pass)

### Abîme de Comblain-au-Pont (Grotte de l') (1495)
- [x] Possible file match (resolved 2026-11-16, deep pass): file 23 `Speleo - Topo's/Belgie/Luik/Comblain-au-pont (abîme de).jpg` linked to cave 1495 (>=90%, name+commune). Image content not OCR-verified (see cave 1495 notes).
### Abîme (Caverne de l') (9770)
- [~] Possible file match (needs 90% check): file 260 `Speleo - Topo's/Belgie/Couvin (Grotte Abime de).jpg` (score 23, medium: filename words, commune)
### Carrière de la Belle-Roche (Grotte de la) (9768)
- [~] Possible file match (needs 90% check): file 235 `Speleo - Topo's/Belgie/carriere merbes 4 (nouveau reseau).jpg` (score 30, medium: filename words, name stem)
### Carrière des Golettes (Abri de la) (3865)
- [~] Possible file match (needs 90% check): file 235 `Speleo - Topo's/Belgie/carriere merbes 4 (nouveau reseau).jpg` (score 30, medium: filename words, name stem)
### Vaux-sous-Olne (Grotte-mine de) (83)
- [~] Possible file match (needs 90% check): file 282 `Speleo - Topo's/Belgie/Falize Olne (chantoire de la).jpg` (score 23, medium: filename words, commune)

## Deep enrichment pass 2026-11-16 (caves 1495, 9803, 1468, 9786, 50)

### Abîme de Comblain-au-Pont (Grotte de l') — topo_cave 1495 (Comblain-au-Pont, BE, GC 160981)
- [~] **Rigging / wild access unresolved**: show cave with fixed paths/stairs via artificial entrance (640 steps stated by operator). Original natural entrance is a 22 m vertical shaft leading into the tourist network, but consulted sources (GC/karst fiche 492-123z, Wikipedia fr/nl, showcaves.com, grottedecomblain.be) do not document SRT/caving rigging, rope lengths or anchors for descent/ascent of that shaft. No rigging list created and cave left unvalidated; needs a caver-source/topo confirming whether/how the original shaft is rigged for non-tourist access (or that no rigging is required/installed) before validation.
- [~] **Depth figure provenance**: D=72 m taken from Grottocenter/Walloon karst inventory records; other consulted public sources (showcaves.com, Wikipedia) state length 807 m and shaft 22 m but do not independently state total depth 72 m. Kept as-is; not independently confirmed beyond those records.
- [~] **File 23 content not text-read**: linked `Speleo - Topo's/Belgie/Luik/Comblain-au-pont (abîme de).jpg` (id 23) on path/name/commune signals (>=90%). Image not OCR/read; confirm it is indeed a topo/plan of this cave (not a photo/mislabel) when convenient.
- [~] **Other "abîme" suggestions not reviewed in detail**: only file 23 evaluated/linked in this pass; other low/generic "abîme" candidates not assessed.

### Laide Fosse (Chantoir de la) — topo_cave 9803 (Hamerenne, Rochefort, BE, GC 11603)
- [~] **Access/keyholder status may be dated**: SC Avalon states "cave closed with a UBS-door and UBS-padlock". Current access conditions, keyholder/authorization and lock status not independently confirmed.
- [~] **CO₂ hazard**: included as reported hazard (Grottocenter/reported observations); severity/timing can vary, no continuous monitoring data asserted.
- [~] **Linked files not visually inspected**: 9 linked files (jpgs/fiche pdfs) not opened from NAS in this environment; description/rigging based on external sources aligning with cave character. Human pass over linked fiches/topos could confirm route variants.
- [~] **Rigging completeness nuance**: P2.5/P4 have no rope lengths documented in consulted source and recorded accordingly; material/anchors not specified by source and left blank. Other route variants in linked topos not added.

### Côtes (Trou des) — topo_cave 1468 (Hamoir, BE, GC 161009)
- [~] **Rigging not provably absent**: sources do not mention SRT rigging, pitches or rope lengths for this 29 m multi-level labyrinth (blogs note short climbs in places but no rope work); absence cannot be proven from available material. Cave left unvalidated.
- [~] **Length figure**: row 759 m (inventory/GC) vs SC Avalon cib_long 710 m (SC Avalon 2009-2010, topographed) — <10% difference, treated as survey noise and not altered.
- [~] **No topo files available** in library; enrichment relies on web/inventory/club sources.

### Lesve (Abîme de) — topo_cave 9786 (Lesve, Profondeville, BE, GC 11628)
- [~] **Rigging/topo content in linked PDFs**: fetch/read `topo_file` 80/81/82 text layers from NAS when available; if coupe/plan contains sourced pitch/rope/anchor data, create a named rigging list and reassess validation.
- [~] **Access status**: GC's 2016 hunting restriction is dated; confirm current access conditions from authoritative/current source.
- [~] **Walloon inventory details**: retrieve fiche 477-044z content directly if needed for finer entrance/karst description.
- [~] **PDF duplicates**: files 80 and 81 share identical sha256/size (coupe + "exemplaar" copy) — left linked; dedupe/curation would be separate user-confirmed action.

### Étang de la Villa des Hirondelles (Grotte de l') — topo_cave 50 (Olne, BE, GC 162437)
- [~] **Length/depth discrepancy (>10%, unresolved)**: catalogue/GC keep 748 m / 30 m while Walloon karst inventory fiche 427-120z reports 389 m / 24 m ("284 m + 105 m post-siphon discovered by divers"). DB values not changed; cave left unvalidated in part because of unresolved figure.
- [~] **Network attribution**: connects with Grotte-mine (427-034 / cave 83) to form Grotte-Mine network (~1008 m total). Relation of 748 m vs 389 m vs 1008 m figures remains ambiguous.
- [~] **No topo files / no file match**: 0 linked files and 0 suggestions; rigging/equipment resolution would require reading topo/club sources beyond GC and inventory fiche.

## Deep enrichment pass 2026-11-16 (caves 9796, 1241, 211, 659, 1997)

### Rouge-Thier (Chantoir du) — topo_cave 9796 (Aywaille, BE, GC 11611)
- [~] **Length/depth discrepancy (material)**: stored/GC cave record 729 m / 66 m vs SC Avalon fiche 22 and GC "General description" body 440 m / 65 m (>10% on length). Sources not reconciled; stored values kept.
- [~] **Access & current passability**: 2025 GC access note reports controlled access via Continent 7 (procedure not finalised) and flood-borne sediment possibly blocking main gallery/left-branch connections; current passability not confirmed.
- [~] **Rigging completeness**: only left-branch First/Second P5 documented with rigging detail by SC Avalon/GC; other route elements described as traverses/crawls/climbs without sourced rope/anchor specs. No additional rope work fabricated.
- [~] **Topos are JPG scans**: linked files (ids 36, 37) not text-readable; survey details beyond fiche/topo title could not be read from file content.

### Floreffe (Grotte de) — topo_cave 1241 (Floreffe, BE, GC 161236)
- [~] **Development/depth discrepancy**: Grottocenter/inventory give 688 m/25 m, while multiple tourist sources describe ~800 m of galleries/tour and tourist/press figures mention ~30 m ("Trou du Diable") to ~40 m depth; length gap >=10% and depth figures conflict. Row values retained pending authoritative survey confirmation.
- [~] **Topo content**: linked file is an image (.jpg) only; no text layer to confirm dimensions/rigging from the document itself.

### Surdents (Grotte des) — topo_cave 211 (Andrimont/Dison, BE, GC 162273)
- [~] **Access/permission**: current regime for Surdents entrance specifically unclear (system-level "LIBRE/PERMISSION" vs historical "CSIS sous protection"; managed access implied but not definitive public rule in consulted sources).
- [~] **Rigging detail for Balcon Jeff**: Regards 6 reports "équipement d'une voie" (06/1989) to access Balcon Jeff above Salle Tonké's Plage, but gives no rope/anchor specifics; current fixed aids or rope requirements undocumented.
- [~] **System vs cave record**: row represents "Surdents (Grotte des)" (665 m / 30 m). Since 2023 diving connections it is part of Système des Croisiers (2725 m / 40 m); catalogue/linking of system/other entrances is a data-model question.

### Parrain (Trou du) — topo_cave 659 (Rochefort, BE, GC 161824)
- [~] **Length/depth reconciliation**: 657 m / 37 m (Grottocenter / Walloon inventory, fiche 592-002z) vs 587 m (SC Avalon, Aug 2013, ~10.7% difference). Figures not reconciled; Lebeau 2016, *Regards* 82 likely contains survey/topo but unavailable to read.
- [~] **Mine exploitation date**: 18th century, galena/ferric dolomite (Grottocenter/inventory) vs probably 2nd half 19th century, limonite/galena (Myotis) — sources disagree.
- [~] **Rigging/equipment**: no ropes/pitches documented in consulted sources and cave largely described as horizontal/fossil galleries with mine levels, but confirmation that no rope work is used on any route would require topo (*Regards* 82) or direct club knowledge.
- [~] **Access details**: visits said to be organised via GSC (Myotis) and site restricted; precise access/permission conditions not verified from primary access source.

### Adzeux (Grotte-chantoir d') — topo_cave 1997 (Sprimont, BE, GC 160477)
- [~] **Rigging of P 3**: pitch reported (foot of P 3 reached by 2022 gallery per GC/Walloon inventory) — required rope length(s) and anchors undocumented in consulted sources. Topo/survey or first-hand rigging info needed.
- [~] **Current development**: C7 reports >=64 m added by 2022 loop; GC/Walloon inventory states "a few hundred metres" added — confirm whether updated total development (>656 m) is officially surveyed/published. Row kept at 656 m pending confirmation.
- [~] **Survey/topo documents**: CWEPS lists several historical topos (ASCO 1975 etc.); none present in NAS-linked files for this cave. Linking a topo plan/survey would strengthen description/rigging validation.

## Deep enrichment pass 2026-11-16 (caves 7571, 9801, 6112, 9804, 1978)

### Moulin (Trou du) — topo_cave 7571 (Hotton, BE, GC 151076)
- [~] **Rigging undocumented**: shafts/diaclases reported (SCB digging, complex network) but no pitch/rope/anchor details found in consulted sources (SCB topo unpublished per SC Avalon). Needs SCB survey or on-the-ground knowledge to resolve rigging situation.
- [~] **No linked topo files** in the library for this cave.
- [~] **Flooding/instability**: galleries reported to refill regularly (inventory/GC); access condition noted from source but not independently verified.
- [~] **Location granularity**: commune Hotton correct; sources also place it at Marenne (section of Hotton).

### Mantô (Trou) — topo_cave 9801 (Ben-Ahin, Huy, BE, GC 11605)
- [~] **Linked topo readability**: `Speleo - Topo's/Belgie/Luik/Manto (trou).jpg` is an image scan (no text layer extracted); enrichment relied on Grottocenter and SC Avalon fiche 16. Human review against scan/topo may add detail.
- [~] **Minor source differences**: depth 52 m (row/Grottocenter) vs 48 m (SC Avalon fiche 16) (<10%, survey noise, kept). Main pitch described as ~10 m/20 m rope in SC Avalon vs P8 or P12/C25 in Grottocenter 2017 rigging; both attributed.
- [~] **Access status time-sensitive**: keyholder, seasonal closure dates and CSIS/UBS arrangements reported from sources but must be confirmed with UBS/local managers before a visit.
- [~] **Cheminée Paradis in-place rope/anchors**: source reports rope may be in place but unverified; anchors to check.

### Kin (Chantoir de) — topo_cave 6112 (Aywaille, BE, GC 152539)
- [~] **Likely catalogue duplication (important)**: cave 6112 (GC 152539, 3 linked Kin topos) and cave 9804 (GC 11602, no linked files) share name/location and identical L/D (604/74) with very close coordinates (~10-13 m apart). GC 152539 may be duplicate entrance record for same feature as GC 11602 (fiche 13). No merge/archive performed; 6112 enriched as file-bearing record. Human should confirm and decide on consolidation without losing topos on 6112.
- [~] **Depth figure discrepancy**: SC Avalon fiche 13 reports 53 m, while SC Avalon/Wikipedia reference tables and row give 74 m (material difference). Row kept at 74 m and noted; authoritative survey clarification needed.
- [~] **Access status currency**: fiche 13 states door + UBS padlock and older access pages mention CASA permission; current access/ownership not re-verified.
- [~] **NAS PDF unreadable this run**: `Kin (chantoir de kin) - fiche.pdf` (fid 311) could not be fetched (502); later pass with NAS access could confirm additional rigging/detail.

### Kin (Chantoir de) — topo_cave 9804 (Aywaille, BE, GC 11602)
- [~] **Duplication (primary)**: 9804 vs 6112 likely represent the same cave (Chantoir de Kin). Evidence: same name/commune, GC 11602 vs GC 152539 coords ~10 m apart, same hydrological feature per sources, both store 604 m/74 m. 6112 carries 3 linked Kin files; 9804 carries GC 11602's richer speleometric/bibliographic record. Human review needed to decide canonical row/GC entry and consolidation — no merge/archive performed.
- [~] **Depth**: 74 m (GC 11602/row) vs 53 m (SC Avalon fiche 13). Kept at 74 m, unresolved.
- [~] **Rigging detail**: SC Avalon gives route rope lengths (15 m, 30 m) but not per-pitch fixed-anchor inventory; rigging list records only documented rope lengths.
- [~] **Topo/survey**: topo 13 is an image (CASA) on SC Avalon — no text layer extracted.
- [~] **Access**: closed with door/UBS padlock (SC Avalon) — current access/permission status not independently verified. Flood-prone hazard stated by source.
- [~] **Regards 71 (2009)**: bibliographic reference only (GC 11602 metadata "Première réalisée au chantoir de Kin. Arrêt sur siphon."); article text not consulted.

### Alexandre (Grotte) — topo_cave 1978 (Lustin, Profondeville, BE, GC 160496)
- [~] **Access/ownership/permission unclear**: SC Avalon reports situation not yet clarified; entrances reported in back of a garage / slope behind a house on private property. Permission must be confirmed before any visit.
- [~] **Entrance count**: GC cave record reports 1 entrance while inventory description reports 2 entrances; reported as stated by sources, not resolved.
- [~] **Rigging not documented**: no field confirmation that short rope/handline is never used (16 m total depth over 3 levels). No rigging list created.
- [~] **Linked topo is image only**: no survey/rigging details could be extracted from it.

## Deep enrichment pass 2026-11-16 (re-eval 9769, 699, 8373, 1495, 1468)

### La Merveilleuse (Grotte) — topo_cave 9769 (Dinant, BE, GC 37613)
- [~] **Step count/detail varies by source**: "several hundred steps" / ~120 steps (exit) reported; description states several hundred over multiple levels without asserting precise count.
- [~] **Scope of rigging statement**: limited to documented show-cave visit on fixed infrastructure; non-tourist/speleological use of other parts not documented by consulted sources and not claimed.

### On (Nouvelle grotte de) — topo_cave 699 (Rochefort, BE, GC 161784)
- [~] **Rigging undocumented**: SSN reports historical shafts ("Puits Sinistre", "puits multiples") but no rope lengths/equipment documented; cave destroyed by quarrying so field evidence unavailable.
- [~] **Development figure**: SC Avalon cites 832 m (Vandersleyen–SSN 1960) and notes "some sources >1000 m"; SSN synthesis states >1 km of passages. Row kept at 832 m.
- [~] **Status**: cave is *disparue* (quarry-destroyed); files/visit context inherently unavailable.

### Nutons (Trou des) — topo_cave 8373 (Profondeville, BE, GC 150274)
- [~] **Rigging undocumented**: shafts and diving-reached component indicated (100 m depth split −64 m dry / −65 m with diving per SC Avalon) but no pitch names/counts, rope lengths or anchor details found. Club topo/fiche or first-hand knowledge needed for sourced rigging list.
- [~] **Resurgence to Walgrappe (47/7-017)**: stated "certain" in older sources but inventory notes it deserves verification by tracing; no confirming tracing result found.
- [~] **Development figure variance**: 750 m (older topo, SC Avalon) vs 810 m (inventory/Grottocenter) — <10%, treated as survey noise; kept 810 m.
- [~] **Access/permission**: SC Avalon lists "PERMISSION"; no specific managing contact identified.

### Abîme de Comblain-au-Pont (Grotte de l') — topo_cave 1495 (Comblain-au-Pont, BE, GC 160981)
- [~] **Depth discrepancy (material, ~14%)**: row keeps 72 m (Grottocenter/Walloon inventory/showcaves.com). SC Avalon notes depth now −82 m (of which −10 m diving, GRSC July 1997 discovery). Not overwritten; confirm authoritative figure (dry vs total incl. diving/lower level).
- [~] **Original 22 m shaft wild access**: still undocumented in consulted sources (no sourced rope/anchor details). If caver/SRT access later documented, add named rigging list or sourced explicit note and adjust description.

### Côtes (Trou des) — topo_cave 1468 (Hamoir, BE, GC 161009)
- [~] **No linked topo files and no rigging list**: resolution relies on inventory/GC/club narrative and survey records, not readable topo PDF. If surveyed plan/topo indexed, review for pitch/rope notation and recheck.
- [~] **Depth/length figures**: row keeps 759 m / 29 m (inventory/GC); SC Avalon surveyed total is 710 m (<10%, survey noise).
- [~] **Access/progression character**: sources mention short climbs, block slopes and complex multi-level passages; no SRT documented but technical cave requiring care per club guidance (access PERMISSION in Avalon tables). Contextual, not a rigging claim.

## Deep enrichment pass 2026-11-16 (re-eval 699, 8373, 9786, 50, 9796 — completion pass)

### On (Nouvelle grotte de) — topo_cave 699 (Rochefort, BE, GC 161784) — VALIDATED
- [x] Resolved 2026-11-16: cave destroyed by quarrying (SC Avalon `DISPARUE`, SSN "il n'existe plus rien"); description states no visit/rigging applies; validated as historical record.
- [~] Historical rope work at the shafts (Puits Sinistre, puits multiples) may exist in SSN bulletin archives (1960s reports, Tillieux report 1960/61); not published online. If it surfaces, a named historical rigging list could be added.

### Nutons (Trou des) — topo_cave 8373 (Profondeville, BE, GC 150274) — VALIDATED (coordinator override)
- [~] **Name collision (important)**: "Trou des Nutons" is used by clubs (SSN topotheque, Regards, chemins.be) for the Abîme de Lesve (row 9786), while row 8373 is the inventory fiche 477-012z site (Walgrappe basin) and row 712 (Saint-Gérard) also carries the name. Three rows share one folk name; identity not resolvable from consulted sources.
- [~] **Row 7844 "Lesve (Abîme de)"** (GC 150803, Géoportail echo, ~160 m from 9786, no description/files) looks like a duplicate of 9786 — candidate for retirement (user decision).
- [~] **Depth 100 m single-sourced** (JLDB 1997 → SC Avalon → inventory echo; no modern survey found); "numerous shafts" documented but no pitch names/counts/rope lengths/anchors anywhere.
- [~] 1981 Cambridge Underground (AGB2 entry): "Trou des Nutons: five successive pitches leading to a rivière souterraine" — ambiguous between row 8373 and the Lesve Abîme because the name is shared.
- [~] Resurgence to Walgrappe (47/7-017) still "stated certain, needs tracing verification" — no confirming tracing found.

### Lesve (Abîme de) — topo_cave 9786 (Profondeville, BE, GC 11628) — VALIDATED
- Resolved this pass: location `Lesve` → `Profondeville`; rigging list "SSN/GRPS 2004 survey" (R2/R4/R5, Grand Puits P14, R8, P7, P13 — pitch depths from the linked survey plan, no rope lengths published anywhere); files 189+190 linked (Vandersleyen redraws); description completed with 1910 first descent, 2003 extension, 2026 RCAE foul-air report, 2023 near-incident.
- [~] **Row 7844 duplicate** (see 8373 above) — one inventory fiche 477-044z supports one cave.
- [~] **File 350 `Nutons (trou des - Lesves).jpg`** (original Vandersleyen sheet, "COMMUNE DE LESVES") is linked to row 712 (Saint-Gérard) but likely belongs to 9786 — suspected mislink; needs human check and manual relink.
- [~] "E 4 m" label beside the second R 2 on the 2004 survey could not be interpreted; noted in the rigging row.

### Étang de la Villa des Hirondelles (Grotte de l') — topo_cave 50 (Olne, BE, GC 162437) — VALIDATED
- Resolved this pass: figures corrected to the cave's own fiche 427-120z (389 m = 284 m walked + 105 m post-siphon / 24 m) — the old 748/30 was the combined Grotte-Mine+Étang system figure mis-attached by Géoportail; rigging list "Via the Grotte-mine entrance (Regards 78)" (P20 shaft downclimb + 8 m chimney free climb); description rewritten with siphon/dive history and access.
- [~] **Cave 83 (Grotte-mine de Vaux-sous-Olne, GC 162404)** has `length_m` NULL; its fiche 427-034z gives the network total 1008 m / 52 m — set the record figure in a later pass; its rigging card could mirror the same Regards-78 list.
- [~] **Grottocenter record 162437 still shows 748/30** (stale combined-system figure); the row now deliberately diverges from GC, documented in `notes` — do not silently revert on a future GC refresh.
- [~] Minor: fiche "105 m siphon zone" vs Regards 78 dive firsts (115 m S1–S4 + 30 m S5) — both kept attributed, not merged.
- [~] The earlier open-questions entries for cave 50 (figures/network ambiguity) are superseded by this resolution.

### Rouge-Thier (Chantoir du) — topo_cave 9796 (Aywaille, BE, GC 11611) — VALIDATED
- Resolved this pass: length/depth 729/66 confirmed against SC Avalon's authoritative Belgian tables (26/3/2025) — fiche 22's 440/65 is the superseded guide text, both now stated with attribution; new rigging row for the post-S1 fixed 4–5 m step (2 bolts, C7 2012); access chronology dated (2021/2023/2025 jamming of "la boîte aux lettres", UBS Désob cleaning announced).
- [~] **Cleaning-operation outcome unconfirmed**: the UBS Désob operation announced Feb 2025 has no published follow-up; current passability of the boîte aux lettres / big gallery unknown.
- [~] Commune label: SC Avalon tables place Rouge-Thier under Sprimont; GC/OSM/row say Aywaille (site at the border, sources alternate Deigné/Louveigné).
- [~] Discovery year 1962 (CRSL via C7) vs ~1967 (fiche 22) — both attributed.
- [~] Second P5 rope length never published; rigging row left empty.

## Translation pass 2026-11-16 (168 French-heavy descriptions -> English, all validated)

Bulk translation of every visible cave whose description was detected French-heavy (14 parallel batch agents, 12 caves each; chunks recorded in /tmp/opencode/fr_chunk_*.json, scripts tmp/translate_batch_*.php). Facts preserved 1:1, HTML structure and source links kept, `Html_Sanitizer::sanitize()` applied, `validated=1` set per coordinator decision. Remaining flagged items are aggregated below:

- [~] **Zero-figure placeholders (inventory records)**: rows whose stored `length_m`/`depth_m` is 0 or NULL while the (translated) fiche text in the description states a real figure — candidates for a later data pass, keeping both statements in text: 113, 1117 (~250 m), 1077 (300 m), 1138 (30 m / P5), 1215, 1243, 1330 (40 m lower gallery), 1616, 2266 (galleries to −20 m), 1947 (45 m), 830, 9770 (120+45 m vs 200 m), 9779 (5 m vs 118 m), 1592 (130 m), 712 (no figure), 9741 (5 m/0 m).
- [~] **Cave 232 "Sprimont (Grotte)"**: stored text places it in the commune of Floreffe — possible name/commune mismatch, human look advisable.
- [~] **Cave 9763 "Grand Tricointe (Chantoir de)"**: name carries Grottocenter duplicate marker `[doublon de #152686, à supprimer]` — GC-side dedupe flag, row kept.
- [~] **Cave 9748 Thure / 9741 Chat / 9757 Palan**: inline French "Voir:" references were moved into Sources as links (titles kept French as citations).
- [~] **Cave 522 Qui Fume (Trou)**: description was empty; written this pass from GC 161961/fiche 492-128z (two 60°-inclined levels, mondmilch, Roman pottery/bones by GRSC+CRSOA, identified by J.-M. Cordy); validated. No development figure exists in sources (depth 19 m).

### Scope status after this pass
- **All 242 visible (REQ-405) caves are now `validated=1`** (64 were already validated; the 9 English-but-unvalidated leftovers were set per coordinator decision; 168 French-heavy descriptions translated; cave 522 enriched from empty; 5 re-evaluated caves resolved/validated).
- Unresolved rigging/detail gaps (no sourced pitch data, unreadable scans, unverified access, figure conflicts) remain logged per cave above and in earlier sections; they no longer block the `validated` state per coordinator decision of 2026-11-16, but remain the content TODO list for future passes.

## Resolution pass 2026-11-16 (Avalon/most-recent rule + user decisions)

### Resolved by rule (Avalon preference / most recent find)
- **1495 Comblain depth**: 72 → 82 m (SC Avalon, GRSC July 1997 diving discovery — most specific dated find). Description updated.
- **9800 Ozer length**: 500 → 560 m (Echo Karst 2014, most recent find). Description updated.
- **9793 Wéron rigging codes**: P6/P4 → R6/R4 per SC Avalon guide. Description updated.
- **6773 Nou Maulin flood threshold**: club value 14–15 m³/s adopted as governing; Géoportail >30 m³/s and Jan 2022 65–70 m³/s floods kept for provenance.
- **9796 Rouge-Thier commune label**: Aywaille → Sprimont per SC Avalon tables (site at the Aywaille/Sprimont border).
- **9780 Remouchamps length**: 3883 m kept (SC Avalon table is authoritative; 2883 m sum of surveys noted as unexplained by compilers).
- **5627 Morville n°1 depth**: 94 m kept (SC Avalon); 90 m (inventory) and 76 m (Spelerpes 2015) noted.
- **9794 Sources inférieure total**: 2224/52 m kept (Speleo Nederland club survey — most specific); 2500/56 m (inventory) and 1890/53 m (old guide) noted.
- **9768 Belle-Roche length**: 12 m kept (inventory figure); geophysical >100 m and 25 m gallery width stated in description.
- **2622 Second Trou de l'Église**: skipped — carries 2621's figures with attribution (matching 411 Lorette-Rochefort pattern). No change.
- **2621 Église P6**: left as-is (unexplained, noted in description).
- **50 Étang cave 83 length**: skipped — NULL kept; network total 1008/52 m noted in description for a future pass.
- **9796 Rouge-Thier (other items)**: cleaning outcome, discovery year, second P5 rope length remain open (need on-site/club data).

### Resolved by user decision (Group B mislinks)
- File 350 `Nutons (trou des - Lesves).jpg` → linked to cave 9786 (Lesve/Abîme).
- File 6 `Araignees (grotte aux - commune de comblain).jpg` → unlinked from 1947 (no matching cave in catalogue).
- File 48 `Bohon - systeme de - bohan - info fiche.pdf` → linked to cave 1814 (Bohon).
- File 41 `Sprimont (Grotte).jpg` → unlinked from 232 (no clear target cave in Liège).
- Files 344–351 → unlinked from cave 712 (scans for other communes' Nutons caves).
- File 260 `Couvin (Grotte Abime de).jpg` → linked to cave 9770 (Abîme Couvin).
- File 235 `carriere merbes 4 (nouveau reseau).jpg` → left unlinked (medium confidence, rejected).
- Files 128 → cave 1113 (Grands Malades), 304 → unlinked, 365 → cave 607 (Pierre du Ry).
- Files 76+278 (Ernest): different sha256 (8fee… vs 388c…) — not byte-identical; content verification pending NAS.
- Files 292+293 (Gatte d'Or): different sha256 (ffa9… vs 72f3…) — not byte-identical; content verification pending NAS.
- Files 411+10544 (Vilaine Source): different sha256 (3244… vs 09ab…) — not duplicates; left as-is.

### Resolved by user decision (Group C access notes)
- Standard "access status not independently verified" note added to 27 caves with access/keyholder/permission open questions. Items marked deferred (- [~]) in the file above.

### Resolved by user decision (Group A duplicate mergers)
- 7 echo duplicates archived with files/rigging moved to canonical rows: 2597→9809, 5625→9788, 376→9772, 7844, 9790, 8912, 143. Confirmed already-archived: 2596, 9781.
- Name-collision cases (Kin 6112/9804, Veronika 9810/7015, Nutons 712/8373/9786, Piet 9784/9785/1497, Bohon 1814/10405, Taureau 8912/9783, Tienne des Maulins 143/9751, Rosée 376/9772) kept as separate rows with cross-reference notes — no merges performed.
