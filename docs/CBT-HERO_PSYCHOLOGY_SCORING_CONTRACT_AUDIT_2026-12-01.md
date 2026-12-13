# CBT-HERO — Psychology Scoring Contract Audit

Date: 2026-12-01
Branch: feat/batch-5h-psychology-authoring
Status: AUDIT IN PROGRESS — NOT READY TO MERGE

## Scope inspected
- PsychologyInstrumentService: section, item/revision, matrix, dimension allocation, preflight, publish and version fingerprint.
- PsychologyScoringService: objective/written scoring, dimension totals and norm resolution.
- ManualOverrideService: manual score validation, attempt/finalization locks and result snapshot regeneration.
- PsychologyPreparationService: frozen version/revision, response mode, dimension map and max-point metadata copied into Prepared Assignment.

## Confirmed contracts
1. Published versions are immutable through service write paths: authoring methods require DRAFT and unlocked versions; publish calculates a version fingerprint; Preparation locks READY versions.
2. Prepared Assignment stores instrument version, revision IDs, response mode, scoring model, max point and dimension allocation. Psychology scoring reads the Prepared Assignment, not the latest item revision.
3. Written non-empty responses remain PENDING_MANUAL until an effective score exists. Blank written responses become AUTO_ZERO.
4. Manual score mutation is limited to FINISHED Attempts, rejects VOID items, enforces 0..max_point, is blocked after root/child finalization, and regenerates the result snapshot in the same transaction.
5. MATRIX scoring resolves selected option keys against the immutable item revision options and matrix. IGNORE contributes no points. REVERSE and item reverse_scoring are rejected at preflight and fail closed in scoring.
6. Norm lookup uses the frozen population key and exact group match. It does not fall back to blank/general norms. normalized_score remains NULL because no conversion formula is represented.

## Findings requiring correction or an explicit contract decision

### SC-01 — Item-level dimension map is silently ignored for MATRIX objective items
PsychologyScoringService allocates MATRIX scores from psych_scoring_matrix.psych_dimension_id; it uses prepared_assignment_item.metadata_json.dimension_map for MANUAL objective and written responses. The authoring API currently accepts a dimension map on any item, while preflight does not reject or explain a map on MATRIX objective items. Such a saved map can therefore appear meaningful in the editor but have no scoring effect.
Required: make the authoring contract explicit. MATRIX objective allocation must be defined only by matrix rows; item-level allocation should be disallowed/cleared for those items. MANUAL objective and WRITTEN allocation must use the item-level map.

### SC-02 — MATRIX preflight checks option coverage, not duplicate option/dimension rows
Preflight verifies each option has at least one scoring row, but does not reject duplicate rows for the same option + dimension. Scoring sums all returned rows, so duplicate rows silently inflate the score and dimension total.
Required: reject duplicate (revision, option, dimension) matrix tuples before publish; retain multiple dimensions per option as valid.

### SC-03 — MATRIX scoring silently ignores unknown submitted option keys
Scoring uses WHERE IN against known option keys. If a response contains one valid key and one invalid key, the valid row still scores and the invalid key is silently dropped. Answer-sync validation must reject the whole response when any key is unknown and enforce SINGLE_CHOICE cardinality. This must be verified at the server mutation boundary, not only in the browser.
Required: trace and harden the authoritative answer-sync validator; scoring should fail closed if stored answer payload violates the frozen response contract.

### SC-04 — Reverse scoring is intentionally unsupported, not implemented
reverse_scoring=true and response_role=REVERSE are rejected by preflight and scoring. No inverse-scale formula or item-specific minimum/maximum scale is encoded in the current instrument contract. Do not implement a guessed formula.
Required: keep fail-closed behavior until one canonical formula is specified for item-level reverse scoring and matrix response roles. Ensure UI wording does not imply that the feature is operational.

### SC-05 — Matrix score bounds need an explicit interpretation
Preflight checks only that the calculated maximum does not exceed item max_point. Negative points are accepted and can produce negative raw totals. This may be valid penalty scoring, but the contract currently does not state whether item scores may be negative or whether the minimum must be zero.
Required: preserve existing behavior pending an explicit scoring-scale rule; do not silently clamp scores.

### SC-06 — MANUAL model semantics
For MANUAL objective items, any non-empty selection becomes pending until a manager assigns effective_score; blank selection becomes AUTO_ZERO. The manual score is bounded by item max_point and allocated by the frozen item dimension map. This is coherent, but should be stated clearly in authoring help/preflight so MATRIX score-map rows are not mistaken for active scoring rules under MANUAL mode.

## Verification boundary
This was a source-level contract audit only. No PHP lint, database execution, answer-sync API integration test, concurrency test, browser test, or end-to-end Psychology regression was run. Keep PR #7 Draft and do not merge/deploy.
