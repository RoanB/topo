# Topos enrichment — 2026-11-12 (run 1)

## Scope
- Request: "start the topos cave enrichment flow" → user narrowed the scope for
  a **test run on one cave: 9805 — Haquin (Trou d') [Grotte du Fond d'Hestroy]
  (Assesse)**.
- Full default scope counted for the record: 252 visible caves, none complete
  (0 descriptions, 0 rigging lists, 0 validated flags before this run),
  10,127 unassigned files overall.
- Caves processed: 1 — fully done 1.

## Per cave
| Cave | Files linked | Description | Rigging lists | Validated | Issues |
| --- | --- | --- | --- | --- | --- |
| Haquin (Trou d') [Grotte du Fond d'Hestroy] (Assesse) | 12 (already linked by the auto matcher; 0 new, 0 rejected candidates) | written (h3 sections, sanitized) | Classic part (SC Avalon guide) (1 row) | yes | length/depth figures differ between sources (noted, Grottocenter values kept) |

## Matches rejected (90% rule)
| File | Considered for | Why rejected |
| --- | --- | --- |
| — | — | `Topo_Suggest::suggest_for(9805)` returned no candidates and a direct filename/path search for "haquin"/"hestroy" over unassigned files found none. All 12 cave-owned files were already linked. |

## Failures
- Local PHP CLI has no mysqli → all CLI work ran over SSH on the host
  (`ssh.ethera.be`), not locally. Noted in the flow for future runs.
- `Topo_Nas::create()` + `fetch_to_file()` crashed on the PHP 8.5
  `curl_close()` deprecation (escalated by the CLI error handler) → suppressed
  `E_DEPRECATED` in the run scripts only (no module code changed). The
  deprecation itself is real and worth a module-code fix one day.
- First fetch attempts failed with `FileStation download failed (502)` — root
  cause was the fetch script passing **relative** index paths; the client needs
  `get_folder_path() . '/' . relative_path`. Fixed in the run script. The 502
  message was misleading (the NAS answers "folder does not exist" errors the
  same way).
- `pdftotext` is not installed on the host; extraction was done locally after
  scp. 2 of 3 PDFs have no text layer; both were converted to PNG
  (`pdftoppm`) and read visually, so nothing was unreadable in the end.

## Notes (cave 9805)
- **Duplicates:** the 12 linked files are 6 distinct documents; compil
  (×3), fiche (×2), desob (×3) and one JPG (×2) are byte-identical copies.
  Nothing was destroyed per the ground rules — left as they are.
- **Length/depth:** Grottocenter 4321 m / 75 m (stored row values) vs older
  guides 1704 m / 56 m. The 4321 figure is independently confirmed by the 2022
  UBS dig campaign title; kept the Grottocenter values, discrepancy recorded in
  the cave notes.
- **Commune duality:** Grottocenter says Assesse (Maillen section), most club
  pages say Lustin (Profondeville). Border cave; left as stored.
- **Entrance altitude:** 195 m (Grottocenter) vs 192,50 m on the 1947 survey
  sheet — minor spread, not carried to the cave notes.
- **Validated justification:** description written, rigging resolved (guide
  states "no ropes required", one optional 15 m handline — provably sparse),
  file matching decided, no guess-based choices were needed; coordinates
  confirmed by Grottocenter. The mud-blockage status of the Nouveau Réseau is
  unknown, but it is recorded as an open question in the cave notes rather than
  guessed.

## User actions needed
- Review the cave form: `/topos/settings?action=cave_edit&topo_cave_id=9805`
  (description WYSIWYG, validated checkbox, rigging card) and the public page
  `/topos/share?uuid=<cave uuid>`.
- Decide whether the 6 duplicate files should be archived (a human call — the
  flow never destroys).
- The run scripts live in `tmp/` (`enrich_scope.php`, `enrich_cave_state.php`,
  `enrich_fetch_cave.php`, `enrich_write_9805.php`, `enrich_debug_*.php`);
  they are throwaway but `enrich_cave_state.php`, `enrich_fetch_cave.php` and
  the write pattern are reusable for the next caves.

## Sources
- Linked topos (fetched from the NAS): SSN compilation plan 2010; Réseau de la
  Désobstruction Persuasive sheet (SSN 1996-2010); SC Avalon fiche printout
  (guide no. 11); 1947 survey by P. Vanderslayen; hand survey (Lombrics/CRS +
  Réseau X annotations); overview plan.
- Web: SC Avalon guide no. 11 (scavalon.be); Grottocenter entrance 11601 (API);
  SSN topotheque + 2022 activity log; UBS (speleoubs.be); lustin.be; myotis.be;
  Grotto Map; Openspeleo; SSBC Couvin trip report (2005); CWEPSS EcoKarst 113
  (N931 road threat); CRHM and Dinant-Évasion (guided visits); French Wikipedia
  (Maillen).
