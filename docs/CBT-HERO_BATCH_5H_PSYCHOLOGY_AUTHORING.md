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
- Norm rows remain version-bound and part of the instrument fingerprint.

## Norm application boundary — intentionally fail closed
Norm application is NOT enabled in this batch. The current data contract has no authoritative, frozen participant population classification (e.g. age band, grade/cohort, or other approved grouping) attached to the Psychology prepared assignment/result snapshot, and no approved priority/fallback policy when both a group-specific and general norm exist. Guessing from mutable student master data or silently falling back to a general norm could produce misleading interpretations. Therefore scoring continues to emit `norm_status=NOT_APPLIED`, with normalized score/category/interpretation unset. Before activation, the product must define one canonical population key source, snapshot it at Preparation, define whether general norms are fallback or separate-only, and freeze the selected norm key into the result snapshot.

## Verification boundary
- JavaScript syntax parse with `new Function()`: PASS after 5H-04A.
- NOT TESTED: PHP lint, clean database migration, database constraints, upload/browser rendering, API/service tests, scoring/norm resolution, and full Psychology regression.
- Phase 5F and 5G SQL upgrades remain prerequisites on existing installations. Do not merge/deploy this Draft PR until the agreed comprehensive test phase.
