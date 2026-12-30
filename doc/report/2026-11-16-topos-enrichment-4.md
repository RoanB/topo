# Topos enrichment — 2026-11-16 (run 4, deep pass with subagents)

## Scope
- Continued visible (REQ-405), not-complete, not-validated loop (longest → shortest). Deep enrichment with subagents; coordinator review.
- Caves processed: **7571, 9801, 6112, 9804, 1978** (5).

## Per cave

| id | Cave | Result | Validated | Rigging | Files | Key actions / notes |
| --- | --- | --- | --- | --- | --- | --- |
| 7571 | Moulin (Trou du) | Enriched | 0 | 0 | 0 | English description (Hotton, Woizin sink/resurgence to Grotte de Hotton, SCB digging, diaclases/shafts). Shafts reported but no pitch/rope/anchor details sourced; length 634 m vs SC Avalon 625 m <10% noise. |
| 9801 | Mantô (Trou) [Manteau] [Manthot] [SSW-M23] | Enriched | **1** | 1 (3 items) | 1 (existing) | Location Ben-Ahin, Huy; comprehensive English description (CSIS/bat seasonal closure/UBS key/access, Mantô–Saint-Étienne traverse, hazards). Rigging list **“Équipement 2017 / SC Avalon route (Grottocenter & fiche 16)”** (P8/P12 C25, Cheminée Paradis R6, upper traverse). Minor 52 vs 48 m depth treated as noise. |
| 6112 | Kin (Chantoir de) | Enriched | 0 | 1 (4 items) | 3 (existing) | English description (Aywaille, ruisseau de Kin, tracing to Dieu le Père, SC Avalon fiche 13 route). Rigging list **“SC Avalon guide route”** (entrance 15 m, P10/P20 routes with 30 m coverage as documented). **Unvalidated by coordinator:** material depth discrepancy 74 m vs 53 m (fiche 13) and likely duplicate of 9804 unresolved. NAS fiche PDF unreadable (502). |
| 9804 | Kin (Chantoir de) | Enriched | 0 | 1 (2 items) | 0 | English description from GC 11602/SC Avalon fiche 13; rigging list **“Classic route (SC Avalon fiche 13)”** (15 m + 30 m rope lengths documented). Duplication with 6112 (same feature, different GC/file state) and depth 74 vs 53 unresolved → not validated; no merge/archive. |
| 1978 | Alexandre (Grotte) | Enriched | 0 | 0 | 1 (existing) | English description (Lustin, 3 levels/2 entrances per inventory, Fond de Lustin → Meuse hydrology). No rigging documented; access/permission unclear (private property) and linked topo is image-only → not validated. |

## Matches / file actions
- No new file links/unlinks. Existing links retained (9801 fid 32, 6112 fids 311-313, 1978 fid 116).

## Data corrections
- 9801 location `Huy` → `Ben-Ahin, Huy`.
- 6112 validation set to 0 by coordinator (material depth discrepancy + duplication unresolved; subagent had set 1).
- Descriptions rewritten fully in English for all 5 caves.

## Failures / limitations
- 6112/9804 likely duplicate catalogue entries (GC 152539 vs 11602, same cave feature) — not merged/archived; human decision needed.
- 6112 linked fiche PDF and 9801/1978 linked images not text-read from NAS; 7571 has unpublished SCB topo.
- Rigging resolution incomplete where sources lack pitch/anchor detail (7571, 1978) or depth/access ambiguities remain.

## User actions needed
- Resolve Kin duplication (6112 vs 9804): choose canonical record, consolidate metadata/files/rigging, confirm depth (74 m vs 53 m) from authoritative survey, then reassess validation.
- Confirm 7571 rigging (shafts/SCB survey), 1978 access/permission and rigging situation, 9801 time-sensitive access/bat-closure/anchors with UBS/local managers.
- Read NAS files where noted (6112 fiche pdf, 9801/1978 jpgs) for any additional detail.

## Sources (selected)
- Grottocenter/Walloon inventory fiches: 548-029z (7571), 482-007z (9801), 493-082z (6112/9804), 478-010z (1978).
- SC Avalon fiches/tables: fiche 16/topo16 (9801), fiche 13/topo13 + long/deep tables (6112/9804), cib_long (7571).
- Grottocenter records 151076, 11605, 152539, 11602, 160496.

## Applied changes
- DB writes via subagent tmp scripts/model saves (7571,9801,6112,9804,1978). Open questions appended to `doc/report/topos-enrichment-open-questions.md` (section “Deep enrichment pass 2026-11-16 (caves 7571, 9801, 6112, 9804, 1978)”).
