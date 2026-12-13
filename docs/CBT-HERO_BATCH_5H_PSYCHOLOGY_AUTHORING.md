# CBT-HERO — Batch 5H Psychology Authoring

Status: **AUTHORING HARDENING IMPLEMENTED IN SOURCE — NOT TESTED — NOT READY TO MERGE**

## 5H-01 Visual item authoring
- Replaced direct JSON editing for objective options and per-option/per-dimension score matrix with repeatable visual controls.
- Dimension allocation is configured through percentage inputs; JSON remains an internal API payload contract.
- Written sections do not expose objective option/scoring controls.

## 5H-02 Immutable item revision workflow
- Item detail exposes revision history and current revision number.
- "Buat Revisi" loads the selected item's current content, options, score matrix, dimension allocation, reverse-scoring setting, and revision note.
- Existing stable item keys are revised through the revision endpoint; new keys create new items.
- Revision creation is audit logged; previous revision content remains immutable.

## 5H-03 Media and preview
- Reuses shared protected media upload and delivery endpoints.
- Question and option content support existing media tokens and thumbnail preview in the authoring form and saved item structure.
- Media remains attached to the immutable item revision and participates in the version fingerprint.
- No separate Psychology media store or media schema was introduced.

## 5H-04A Population-keyed norm authoring
- `psych_version_norm.norm_group` is treated as an explicit population key, normalized to uppercase and validated against `[A-Z0-9][A-Z0-9._-]{0,63}`; blank means the general/unsegmented norm.
- The authoring UI labels the field as a population key and displays the saved norm table with group, total/dimension scope, score interval, category, and interpretation.
- Existing overlap rejection remains scoped to the same instrument version, dimension, and exact population key.
- Interpretation text is trimmed and length-validated.
- Norm rows remain version-bound and part of the instrument fingerprint. Existing legacy norm-group labels are not mass-normalized by SQL because case/format collisions could merge distinct ranges; they must match the normalized participant key exactly or remain unapplied.

## 5H-04B — Preparation population snapshot and exact norm resolution
- The canonical population source is `peserta_kegiatan.rombel_snapshot` (the class/cohort value already frozen for that Kegiatan), not mutable `peserta` master data.
- Preparation stores its normalized value in `prepared_assignment.psych_population_key_snapshot`: uppercase; runs of characters outside A-Z, 0-9, dot, underscore and hyphen become underscore; leading/trailing punctuation is removed. Empty or over-64-character results remain NULL.
- The population key participates in the participant assignment fingerprint. A class/cohort snapshot change therefore makes an unused assignment stale and requires Preparation rebuild; a used assignment/result retains its original key.
- Psychology scoring resolves only rows whose `psych_version_norm.norm_group` exactly equals the frozen key and whose dimension scope (total or exact dimension) and inclusive score range match.
- A blank/general norm is NOT a fallback for a populated participant key. This avoids silently applying a norm from a different population. If the key is absent, no norm is applied.
- The matched category and interpretation are frozen into each dimension result and the Psychology result payload. Total-score category/interpretation are frozen in `payload.total_norm`.
- Manager result detail displays the frozen population key, total norm interpretation, and per-dimension category/interpretation. CSV export includes population key, total norm category/interpretation, and dimension category/interpretation alongside raw scores.
- `normalized_score` remains NULL: current norm rows are score-band/category tables, not a numeric conversion formula. No normalized value is invented.
- Payload status is one of `APPLIED`, `PARTIAL`, `NO_MATCH`, `POPULATION_KEY_MISSING`, or `PENDING_SCORING`; the policy marker is `EXACT_POPULATION_KEY_ONLY`. Status is evaluated only across total/dimension scopes that actually have norm rows for that exact key, so instruments configured with total-only norms are not incorrectly marked partial.
- Migration: apply `CBT-HERO_PHASE_5H_PSYCHOLOGY_POPULATION_NORM_UPGRADE.sql` after Phase 5F and 5G. Existing assignments have no population snapshot and will be regenerated as stale through the changed fingerprint.

## 5H-05 — Psychology sensitive-result permissions
- Adds dedicated permissions: `psychology.results.view`, `psychology.responses.view`, `psychology.scoring.manage`, `psychology.results.export`, `psychology.results.finalize`, and `psychology.audit.view`.
- ADMIN retains wildcard access. OPERATOR receives only `psychology.results.view` for the result list and descriptive aggregates; item-level responses, scoring, export, finalization, and audit history remain ADMIN-only by default. Existing Academic/exam permissions remain unchanged.
- Result list and descriptive aggregates require `psychology.results.view`.
- Individual result detail, item-level responses, and interpretations require `psychology.responses.view`.
- Pending manual scoring and Psychology manual-score mutations require `psychology.scoring.manage`. The service enforces this domain check even if a caller reaches the shared generic scoring endpoint.
- CSV export requires `psychology.results.export`.
- Psychology finalization requires `psychology.results.finalize`. The shared finalization service enforces this only for Psychology schedules; Academic finalization behavior remains on its existing permission.
- Audit history requires `psychology.audit.view`. The scoped history includes result views/details, manual score changes, exports, and finalization events for the selected root schedule; only event metadata is exposed, not before/after JSON payloads. Viewing the history itself is audited.
- UI controls are hidden when the current role lacks the corresponding permission. Server-side route filters and service-level guards remain authoritative; hiding controls is not treated as security.
- No new database migration is needed for these permission constants because the current permission model is code-defined by role.

## Verification boundary
- JavaScript syntax parse with `new Function()`: PASS for instrument authoring and result UI after 5H-05.
- NOT TESTED: PHP lint, clean database migration, database constraints, upload/browser rendering, permission matrix/API denial tests, audit SQL execution, scoring/norm resolution, and full Psychology regression.
- Phase 5F, 5G, and 5H population SQL upgrades are prerequisites on existing installations. Keep this Draft PR; do not merge/deploy before the agreed comprehensive test phase.

## Migration and CI prerequisite

Apply `CBT-HERO_PHASE_5H_PSYCHOLOGY_POPULATION_NORM_UPGRADE.sql` once, after the Phase 5F Psychology versioning and Phase 5G dimension-snapshot upgrades. Existing prepared assignments intentionally remain NULL for the population snapshot and must be regenerated by Preparation before use. CI validates the migration against a disposable MariaDB 10.4 database.
