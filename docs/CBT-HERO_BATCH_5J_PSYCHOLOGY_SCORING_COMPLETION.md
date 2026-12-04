# CBT-HERO — Batch 5J Psychology Scoring Completion

Status: **SCORING CONTRACT AUDIT COMPLETE — IMPLEMENTATION IN PROGRESS — NOT TESTED**

Base: `feat/batch-5i-psychology-import` (commit `8f3ff1b33686fa814593aacc3a47472e4c2a9c66`).

## Fixed V1 scope

This batch remains inside the five approved Psychology V1 instrument categories:
- Personality
- Interest
- Attitude
- Motivation
- Workstyle

A single instrument version may contain mixed supported item response types. Item-level scoring must preserve each response contract; a section's response mode is not a global scoring mode.

## Source audit findings

1. `PsychologyScoringService::snapshot()` currently calculates MATRIX totals by summing selected matrix points and MANUAL totals from effective response scores.
2. Item-level `reverse_scoring` and matrix `response_role=REVERSE` are explicitly rejected at scoring time. This is a deliberate safety block, not a completed scoring feature.
3. `psych_version_norm` stores raw-score bands, category, and interpretation. It does not define a numeric raw-to-normalized conversion. Current `normalized_score` values correctly remain NULL.
4. The current result snapshot already freezes the instrument version fingerprint, population key, total raw score, norm category/interpretation, and dimension result rows. Result snapshots are append-only by the existing snapshot service; the official pointer selects the current result.
5. Dimension raw scores for MATRIX scoring are currently accumulated from selected matrix rows; MANUAL/WRITTEN dimensions use item dimension allocation weights.
6. Instrument `config_json` exists on the immutable instrument-version row and participates in the version fingerprint, so scoring policy can be version-bound without adding mutable global settings.

## Scoring rules to implement in this batch

### A. Matrix scoring and response modes
- Resolve selected option keys only against the exact item revision attached to the prepared assignment.
- Reject unknown, duplicate, or response-mode-incompatible selected keys rather than silently ignoring malformed payload data.
- SINGLE_CHOICE accepts at most one selected option.
- MULTIPLE_CHOICE scores each selected option once.
- IGNORE contributes zero to all scores.
- SELECT contributes its configured points to its configured dimension.
- REVERSE is a reverse-keyed option role and must be resolved using the item's theoretical dimension maximum; it must never be treated as SELECT.

### B. Item-level reverse scoring
- Apply the item revision's reverse-scoring flag to the dimension contribution, not by mutating the participant's stored answer.
- Derive each dimension's theoretical maximum from the immutable item scoring map and response mode.
- Reject configurations where a safe theoretical maximum cannot be derived.
- Keep raw answers and item revisions immutable; only derived score values change.

### C. Normalized score
- Do not infer a norm conversion from category bands.
- Add an explicit version-bound normalization policy in `psych_instrument_version.config_json`.
- Initial supported formula: percentage of theoretical maximum (0–100), only when the theoretical maximum is positive and fully derivable.
- Store normalized values separately from raw scores. Missing/invalid formula or denominator must produce NULL plus an explicit status/reason, never a fabricated value.
- Total and dimension normalization must use their own theoretical maxima.

### D. Norms and interpretations
- Continue exact population-key matching from Preparation snapshot; no general-norm fallback.
- Apply score bands to the score scale declared by each norm scope. Do not compare normalized scores to raw-score bands or vice versa.
- Freeze matched norm IDs, categories, and interpretation text in the result snapshot.
- Report norm coverage explicitly (APPLIED / PARTIAL / NO_MATCH / POPULATION_KEY_MISSING / PENDING_SCORING).

### E. Mixed item-type consistency
- One instrument may mix Likert, Forced Choice, SELECT_ONE, and MOST_LEAST item types.
- Scoring remains per item/revision and per selected option; no assumption that all items in an instrument share one response type.
- Forced Choice and MOST_LEAST must validate their answer cardinality/shape before scoring. A selected pair must not be double-counted accidentally.

### F. Finalization and reporting
- Final snapshots require complete scoring and preserve the exact version fingerprint and scoring policy.
- Corrections create a new snapshot; previous snapshots remain unchanged.
- Individual and aggregate reporting must distinguish raw and normalized scores and state the norm/normalization coverage.
- Aggregates remain descriptive statistics only; no diagnosis, unsupported clinical inference, or public ranking.

## Migration policy

No SQL migration is introduced by this audit. The existing version-bound `config_json` is the intended location for the initial scoring policy. A schema change will be added only if source implementation demonstrates that the existing snapshot schema cannot safely preserve the required immutable fields.

## Verification boundary

Not yet tested: PHP lint, DB-backed scoring fixtures for all four item types, reverse-keyed items, incomplete answers, invalid option payloads, normalization boundaries, norm exact-match behavior, correction/finalization immutability, and mixed-item instruments. This batch must remain Draft and must not be merged/deployed before the agreed full test phase.


## Source implementation added (2026-12-03)

The following implementation slice is now committed to this Draft PR:

- `PsychologyScoringService`
  - Strictly validates selected option keys, duplicate selections, SINGLE_CHOICE cardinality, and matrix rows against the exact item revision.
  - Implements item-level reverse scoring for SINGLE_CHOICE by reflecting each dimension contribution against its derived dimension maximum.
  - Implements option-level `response_role=REVERSE` for SINGLE_CHOICE, and rejects combining it with item-level reverse scoring.
  - Derives dimension maximums for MATRIX and MANUAL/WRITTEN scoring; unanswered manual items still contribute to the dimension denominator.
  - Supports version-configured `PERCENT_OF_MAX` normalization (0–100) and stores total/dimension normalized values separately from raw scores. No formula remains NOT_CONFIGURED; unsupported formulas or invalid maxima do not fabricate a score.
  - Preserves exact population-key raw-score norm matching and captures scoring config in the result payload.
- `PsychologyAnswerService`
  - Accepts valid reverse-scoring contracts at Answer Sync, uses the same reverse formula for acknowledgement score, and rejects duplicate selections instead of silently de-duplicating them.
- `PsychologyInstrumentService`
  - Adds a DRAFT-only scoring configuration writer and preflight checks for reverse-scoring response-mode compatibility and supported normalization formulas.
  - The manager instrument editor now exposes the normalization formula control; the protected endpoint change is audited.
- `PsychologyInstrumentController` and `Routes.php`
  - Adds protected `PUT manager/api/psychology/versions/{id}/scoring-config`.
- `PsychologyResultService`
  - Adds normalized score descriptive statistics and includes total/dimension normalized scores plus normalization status in CSV export.
- Manager Psychology result UI now displays total and dimension normalized scores separately from raw scores.

### Configure normalization

The protected endpoint accepts:

```json
{
  "scoring": {
    "normalization": {
      "formula": "PERCENT_OF_MAX"
    }
  }
}
```

To disable normalization, send an empty `formula` string. The policy is stored in the immutable version's `config_json`, which is already included in its fingerprint. It can only be changed while the version is DRAFT and unlocked.

### Important implementation boundary

The scoring service supports the configured MATRIX contracts. MOST_LEAST participant/runtime support is now implemented in this branch as a distinct {most, least} payload and separate participant controls; it remains unverified until PHP lint and DB/browser tests are run. FORCED_CHOICE richer semantics beyond its current SINGLE_CHOICE response contract remain unverified. Do not represent all four item types as production-ready until the full test phase passes.

No SQL migration has been added. Existing `config_json`, result payload JSON, and `psych_dimension_result.normalized_score` are used.

## Current verification

Source edits have been committed, but **PHP lint and DB/browser tests have not yet been run against the user's local XAMPP environment**. The next checkpoint must cover Answer Sync ACK equality vs final snapshot, single-choice normal/reverse fixtures, multi-choice fixtures, MANUAL/WRITTEN denominator behavior, normalization boundaries, norm matching, finalization immutability, CSV output, and mixed item types. Keep this PR Draft.


## MOST_LEAST contract implemented (2026-12-03)

- Participant payload is exactly `{most: option_key, least: option_key}`; empty/unanswered is represented by null values or null payload.
- Most and Least are distinct fields and cannot contain the same option. A one-sided selection may be synced as a draft response so progress is not lost; it remains unanswered and scores zero until both fields are complete. Both empty fields normalize to a null unanswered payload.
- The item must be in an OBJECTIVE section using SINGLE_CHOICE, on MATRIX scoring, with complete option × instrument-dimension matrix coverage.
- MOST_LEAST matrices use SELECT and IGNORE only. Item-level reverse scoring and matrix response_role=REVERSE are prohibited because the Least side is already reversed by the pair formula.
- For each dimension, Most contributes its configured points. Least contributes `max(0, dimension_maximum - configured_points)`. The dimension maximum is derived from the highest SELECT point among options for that dimension.
- Item raw score is the sum of both sides across dimensions. The theoretical dimension maximum for normalization is twice the per-side maximum.
- Answer Sync ACK scoring and final immutable snapshot use the same formula. The import validator enforces the same response-mode, role, matrix coverage, and maximum-point rules.
- Participant renderer exposes separate Most and Least selectors and prevents the same option being selected in both. Partial selection is retained locally and can be synchronized as an incomplete draft.
- This implementation is source-complete only; PHP lint, JS syntax check, real Answer Sync ACK-vs-snapshot fixtures, offline replay, and browser tests remain outstanding.


### Item type boundary
- `FORCED_CHOICE` currently uses the existing `SINGLE_CHOICE` response contract: one option key is selected and scored through the MATRIX.
- Pairwise ranking / repeated forced-choice blocks beyond that single-selection contract are not implemented or claimed as supported by this batch.


## Cross-path static review update (2026-12-03)

- Partial MOST_LEAST pairs are accepted as draft answer payloads by Answer Sync; they remain unanswered and contribute zero raw score while retaining the theoretical dimension maximum in the denominator. The completed pair is scored by the same per-dimension formula in ACK and final snapshot.
- Answer Sync now also verifies that MOST_LEAST belongs to an OBJECTIVE section.
- Import-side MATRIX maximum calculation now applies option-level REVERSE using the same per-dimension scale maximum as preflight/scoring, rather than summing raw matrix points.
- An option whose rows are all IGNORE is retained as a valid zero-score option; it is not accidentally omitted from single-choice maximum checks.
- FORCED_CHOICE remains explicitly limited to one SINGLE_CHOICE selection in this source implementation.
- These are source-review corrections, not runtime test results. PHP/JS lint, MariaDB fixtures, browser persistence, and finalization checks are still pending.


## Result/report and finalization consistency review (2026-12-03)

- Psychology result list and CSV export read from `official_result_pointer`, then verify the Attempt's immutable instrument version against the root Jadwal version. Mismatched versions are excluded from aggregate statistics and block CSV export.
- Provisional snapshots are visibly distinguished from FINAL snapshots in the manager result list and CSV. Aggregate statistics include only scoring-complete, version-consistent rows; they are descriptive statistics, not norms or diagnoses.
- Aggregate result access, individual response/detail access, scoring queue, export, and audit history use separate manager permissions. Individual rows are omitted from the aggregate endpoint when the actor lacks response-view permission.
- Detail result includes the instrument/version, total raw and normalized scores, normalization/norm status, dimension raw/normalized scores, category and interpretation, and item scoring states. Participant responses are not exposed to the participant-facing result surface.
- CSV carries total raw/normalized score, normalization status, population key, total norm category/interpretation, and per-dimension raw/normalized score/category/interpretation.
- Finalization recomputes each finished Attempt using `PsychologyScoringService`, rejects incomplete scoring and version mismatches, then writes FINAL snapshots and locks the root and child schedules. Manual corrections and rescore are blocked after finalization.
- Manager result UI now displays normalization status counts in the aggregate summary and distinguishes an unavailable normalized value from a numeric normalized score in the detail view.
- Static source review only; no live MariaDB fixture, browser, export-open-in-Excel, or full finalization test has been run in the local XAMPP environment.


## Instrument configuration consistency audit (2026-12-03)

A cross-path review compared manual authoring/preflight, XLSX/DOCX import, Answer Sync, and final snapshot scoring. The following corrections are now committed to this Draft branch:

- Reverse-keyed matrix scale maxima now derive only from `SELECT` rows. `REVERSE` rows are evaluated against that selected scale; they no longer inflate the scale used to reverse themselves. The same rule is applied in preflight, import validation, Answer Sync acknowledgement scoring, and final snapshot scoring.
- MATRIX item `max_point` must equal the theoretical maximum calculated by instrument preflight/import validation (within 0.0001), rather than merely being greater than or equal to it. This prevents an oversized item maximum from depressing the total PERCENT_OF_MAX result even when the participant obtains the highest possible matrix score.
- Import validation now requires complete option × dimension matrix coverage specifically for MOST_LEAST, matching manual authoring/preflight. Other MATRIX items may use sparse dimension mappings, provided each option has scoring rules and the configured matrix remains scorable.

### Configuration behavior retained

- Norms remain version-bound and exact-population-key only. A blank population key does not fall back to another group.
- Norm score bands are inclusive at both ends; overlapping ranges within the same version, dimension scope, and population key are rejected. Therefore adjacent bands must use non-overlapping numeric boundaries (for integer score scales, for example 0–9 and 10–19).
- Norm categories/interpretations are applied to raw scores, while PERCENT_OF_MAX values remain separate normalized metrics. The current norm schema does not define a normalized-score norm scale, so no normalized score is compared against raw norm bands.
- No diagnostic labels or interpretations are inferred when no matching norm row exists.

### Verification boundary

These are source-level corrections only. PHP lint, Answer Sync ACK versus final snapshot fixtures (including REVERSE and MOST_LEAST), import-versus-manual authoring fixtures, normalization boundary cases, and browser/DB tests remain pending. Keep PR #9 Draft; do not merge or deploy based solely on this static review.


### Import format boundary clarification

The XLSX/DOCX template does not contain a `reverse_scoring` column, and the importer deliberately creates imported item revisions with item-level `reverse_scoring=false`. Therefore item-level reverse scoring is not an import feature in Batch 5I/5J; it must be configured through manual item authoring/revision after import if required. The importer does support option-level `response_role=REVERSE` for eligible SINGLE_CHOICE MATRIX items, and its scale maximum is derived from SELECT rows only. This is an intentional format boundary, not a mismatch in imported item-level reverse scoring. The transient source edit that attempted to infer an absent import field was reverted.


## Participant / manager result confidentiality hardening (2026-12-03)

A final access-boundary review confirmed:

- Participant finish page and finalization response expose academic scores only when the existing academic result-visibility setting permits it; Psychology Attempts do not show score cards or psychological result details.
- Participant attempt ownership remains required for the finish page; manager-only Psychology result, detail, scoring queue, export, and audit endpoints are registered under the manager-authenticated API group and each uses its dedicated permission filter.
- The public Live Scoring query is explicitly limited to schedules with `psych_instrument_id IS NULL` and academic question types; Psychology Attempts are not included in public live score rows.
- Manager aggregate result access is separate from individual response/detail access. The aggregate endpoint returns no participant rows or snapshot IDs to roles without `psychology.responses.view`; export and audit history require their own permissions.
- CSV export reads the official result pointer and includes snapshot state (PROVISIONAL / FINAL), raw and normalized values, normalization status, population key, norm interpretation, and dimension-level values. It rejects a root/Susulan instrument-version mismatch rather than mixing versions.
- The participant finalization API previously returned `typed_score_state` derived from the snapshot even when `show_result=false`. This exposed a small amount of Psychology scoring-progress metadata. It now returns `NOT_APPLICABLE` unless the academic result display is enabled, keeping Psychology scoring state manager-only.

This is a source-level security correction and static route/service review. It is not a substitute for role-matrix HTTP tests (ADMIN, OPERATOR, participant, unauthenticated), participant IDOR tests, CSV opening/format checks, or browser verification. Keep PR #9 Draft until the agreed full test phase.
