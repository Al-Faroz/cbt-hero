# CBT-HERO — Answer Sync & Psychology Response Validation Audit

Date: 2026-12-01
Branch: feat/batch-5h-psychology-authoring
Status: SOURCE AUDIT + HARDENING COMMITTED — RUNTIME VERIFICATION PENDING

## Files inspected
- app/Services/AnswerSyncService.php
- app/Services/PsychologyAnswerService.php
- app/Services/AttemptOwnershipService.php
- app/Services/AcademicAnswerService.php
- app/Controllers/Api/Participant/AnswerSyncController.php
- app/Services/PsychologyScoringService.php

## Confirmed Answer Sync contract
1. Attempt ownership is checked against participant ID and Attempt ID; the Attempt row is locked before mutation processing.
2. Only ACTIVE Attempts without an active pause can sync. Client UUID and generation must match the active Attempt.
3. Client base server revision cannot be ahead of the server revision.
4. Every item ID is resolved only inside the Attempt's prepared_assignment_id. Unknown or unassigned IDs are rejected per mutation.
5. Mutation IDs are durable idempotency keys. Replays require matching item, client revision and SHA-256 payload fingerprint; older ledger rows without a verifiable hash fail closed.
6. Per-item client revisions prevent stale writes. Existing server-cleared answers newer than the client's base revision require re-answering.
7. New writes are accepted only while server time is at or before the authoritative deadline. Client timestamps and elapsed time are diagnostic only.
8. Each mutation receives an explicit ACK. A batch can contain accepted and rejected mutations; accepted writes and their mutation-ledger entries are committed transactionally.
9. The response ACK reports server revision and revision changes after commit.

## Confirmed Psychology response validation
- SINGLE_CHOICE accepts only a scalar option key and verifies it belongs to the frozen item revision.
- MULTIPLE_CHOICE accepts only a selected-key list and validates every selected key against the frozen revision's option set.
- TEXT accepts only a string, capped at 20,000 characters. Blank text becomes AUTO_ZERO; nonblank text becomes PENDING_MANUAL.
- A null response is accepted as unanswered; written items are represented as AUTO_ZERO.
- The scoring model is read from Prepared Assignment metadata, not the current mutable instrument draft.

## Findings and hardening

### AS-01 — Answer Sync could ACK reverse-scoring configurations as ordinary positive scores
Before this change, PsychologyAnswerService::score() added points for every selected matrix row except IGNORE. A REVERSE row therefore received ordinary positive points during Answer Sync, while PsychologyScoringService later rejected the same item when building a result snapshot. This made the accepted auto_score inconsistent with the authoritative result calculation.
Fix committed: MATRIX choice responses now fail closed when the frozen item has reverse_scoring enabled, any matrix row uses REVERSE, or a matrix role is outside SELECT/IGNORE. This deliberately does not invent reverse-score mathematics.

### AS-02 — Duplicate option/dimension matrix rows could inflate accepted scores
Duplicate matrix tuples were summed during Answer Sync and later result calculation. They are now rejected at the response-validation boundary. Multiple dimensions for one option remain allowed; only duplicate option + dimension tuples are rejected.

### AS-03 — Multiple-choice payload coercion was too permissive
The previous validator cast every submitted value to string. Nested values could be coerced to the literal "Array" with a PHP warning before failing indirectly. It now requires each selected key to be a string, trimmed, nonempty and at most 64 characters; the list is deduplicated and capped at 100 selections. SINGLE_CHOICE keys now also have the same 64-character cap.

### AS-04 — Batch semantics are partial-ACK, not all-or-nothing
A mutation rejected for invalid payload does not invalidate other valid mutations in the same batch. This is intentional and visible through per-mutation ACK status/reason. Client must retain and retry only unaccepted mutations, using the same mutation ID and identical payload for replay. Do not interpret HTTP 200 for a batch as acceptance of every mutation.

### AS-05 — Strict deadline and replay semantics
A previously committed mutation can receive DUPLICATE_ACK after the deadline, but a new mutation cannot be applied after the deadline. This is correct idempotency behavior: replay returns an old ACK and does not extend or mutate the Attempt.

## Remaining checks / limitations
1. Confirm the client consumes per-mutation accepted/reason values and never clears local unsynced answers solely because the HTTP batch request returned 200.
2. Verify all supported Psychology response modes against the renderer payload shapes, especially empty values and multiple selections.
3. Verify Answer Sync and scoring result snapshots produce identical scores for all valid MATRIX payloads.
4. Verify migration for attempt_answer_mutations.payload_hash is applied before deployment.
5. PHP lint, SQL execution, API tests, browser/offline retry tests, concurrency tests and end-to-end tests have not been run.
6. Reverse scoring remains unsupported and must remain unavailable in authoring/publishing until its canonical mathematical contract is defined.

## Deployment status
Keep PR #7 Draft. Do not merge or deploy based on this source-level audit alone.
