# CBT-HERO — Batch 5F Psychology Runtime Audit

Tanggal: 30 November 2026  
Branch: `feat/batch-5d-attempt-renderer-mobile`  
Status: **RUNTIME SOURCE IMPLEMENTED IN PARTS — NOT TESTED**

## Domain implementation

### Instrument and versioning
- Added immutable `psych_instrument_version` records and version-bound `psych_section`, `psych_version_item`, `psych_version_dimension`, and `psych_version_norm`.
- Added schedule and prepared-assignment references to the exact instrument version.
- Manager API/page supports create instrument, create version, configure sections, dimensions, items/revisions, per-item dimension allocation, norms, preflight and publish.
- Version fingerprint covers section order, item/revision mappings, per-item dimension allocations, revision media references, dimensions and norms.
- READY versions are immutable; first Preparation locks the version. Subsequent changes require a new version.
- The manager instrument page exposes the current authoring workflow. Objective sections support SINGLE_CHOICE/MULTIPLE_CHOICE; written sections support TEXT.

### Jadwal and Preparation
- JadwalService supports PSIKOLOGIS schedules bound to a READY/LOCKED version; academic schedules continue to use Bank Soal.
- SusulanService copies the exact psychology instrument version and accepts eligible participants without applying academic Bank-level matching.
- Execution Monitoring includes psychology schedules and instrument names.
- Jadwal list displays the psychology instrument and item count.
- PreparationController dispatches to PsychologyPreparationService for Psychology schedules.
- PsychologyPreparationService targets active participants in the Kegiatan (or explicit SUSULAN targets), creates frozen assignments with the exact version ID/fingerprint, orders OBJECTIVE before WRITTEN, and processes up to 100 participants per request.
- Schedule structure is now locked once prepared assignments exist, matching the Preparation dependency boundary.

### Attempt, renderer and sync
- Attempt START resolves Psychology prepared assignments and skips academic bank-level matching for Psychology schedules.
- Attempt ownership/bootstrap expose instrument context and restore Psychology responses.
- PsychologyRuntimeItemService maps the supported response modes into the existing PG/PG_KOMPLEKS/URAIAN renderer widgets; this is a presentation reuse only.
- PsychologyAnswerService validates selected option keys or written text against the immutable revision and response mode.
- AnswerSyncService dispatches Psychology mutations to PsychologyAnswerService while preserving the shared strict server deadline, durable idempotency ledger and offline rejection behavior.

### Scoring and results
- PsychologyScoringService computes explicit matrix raw points per configured dimension; it does not call AcademicScoringService.
- MANUAL objective and nonblank written responses remain pending manual scoring; blank written responses become AUTO_ZERO.
- ManualOverrideService and RescoreService route Psychology attempts through the Psychology scoring engine.
- AttemptFinalizeService and ResultFinalizationService create PSYCHOLOGY result snapshots; psych_dimension_result rows are stored separately.
- Dedicated Psychology result APIs and manager pages provide result list/detail, pending scoring, finalization, audited CSV export, and descriptive total/dimension statistics based only on COMPLETE scoring results. Access is currently bounded by manager.exam.manage and audited.
- Academic result queries remain separate and must not consume Psychology snapshots.

## Known remaining work / not yet PASS

1. **No functional tests yet.** PHP lint, migrations on a clean DB, service tests, HTTP tests, transaction tests, browser automation and device tests remain deferred until the agreed end-to-end testing phase.
2. Norms are versioned and overlapping ranges are rejected within the same version/dimension/group. They are deliberately not applied automatically; a compatible norm-group/population selection and interpretation policy must be explicit before norm conversion/reporting is activated.
3. Fine-grained sensitive-result permissions are not yet separated from the existing `master.exam.manage` permission. Before production, define which roles may view raw responses, dimensions, interpretations, exports and audit history.
4. Written/manual score allocation uses a versioned per-item dimension map frozen into Preparation. Preflight validates that mapped dimensions belong to the same instrument version and that configured weights total 100%. More advanced rubric/sub-dimension scoring remains instrument-specific.
5. Reverse-scoring flag is preserved; scoring points must be configured explicitly in the matrix. No generic reverse transform is inferred.
6. Psychology item revisions now attach image/media tokens and Google Drive Audio/Video directives into `psych_item_revision_media`; the instrument page has a basic image upload control. Per-option upload UX, media library management and broader preview workflow remain hardening tasks.
7. Advanced analysis/report templates and norm-based reports are not yet implemented. Basic descriptive statistics and audited CSV export are available; CSV text fields are protected against formula injection. Psychology is intentionally excluded from public Live Scoring because psychological results are sensitive and must remain behind manager authorization. Psychology must not be silently routed into academic exports/analysis.
8. Instrument authoring UI currently uses JSON arrays for options and score maps. A richer visual editor and revision management UX remain future hardening.
9. Migration `CBT-HERO_PHASE_5F_PSYCHOLOGY_VERSIONING_UPGRADE.sql` is mandatory before deploying the new source. It now also creates `psych_version_item_dimension` for frozen dimension allocation. Existing legacy instruments are not auto-migrated because section grouping and response modes cannot be inferred safely; they require explicit version setup.

## Acceptance references

- `CBT-HERO_BATCH_5F_PSIKOLOGI_DESIGN_BASELINE.md`
- `CBT-HERO_PHASE_5F_PSYCHOLOGY_ACCEPTANCE.md`
- `CBT-HERO_PHASE_5F_PSYCHOLOGY_VERSIONING_UPGRADE.sql`

Overall status: **Batch 5F IN PROGRESS — NOT TESTED — NOT READY TO MERGE.**
