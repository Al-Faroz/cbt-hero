# CBT-HERO Batch 5G — Root Schedule Result Integration

Status: **IMPLEMENTED IN SOURCE — NOT TESTED — NOT READY TO MERGE**

## Scope

Result aggregation and finalization follow the root/main Jadwal boundary. A root Jadwal includes its own Attempts and all Attempts created through its Susulan Jadwal children. This matches `attempt.root_jadwal_id` and `official_result_pointer.root_jadwal_id`.

## Changes

- Result finalization and rescore are initiated from a root MAIN Jadwal only; a child Susulan Jadwal cannot be finalized or rescored independently.
- Active-attempt checks include all Attempts sharing the root Jadwal ID.
- Finalization creates final snapshots for every FINISHED Attempt in the root group, including Susulan Attempts.
- Scoring dispatch uses each Attempt's actual Jadwal domain/instrument.
- The root Jadwal and its child Susulan Jadwal rows are locked during finalization. Child rows receive the root finalization timestamp/actor, preventing new Attempts through the existing AttemptStartService gate.
- Repeated root finalization repairs child rows that were not marked final, without overwriting an existing child finalization timestamp.
- Susulan creation, structural updates, and BUKA/TAHAN access changes lock/check the root schedule and reject after root finalization; child operations use the same root-then-child order as finalization to reduce deadlock risk.
- Participant START also locks/checks the root schedule before the child Jadwal, so a stale/missing child finalization timestamp cannot reopen a Susulan under a finalized root.
- Participant exam discovery also reads root finalization state, so the portal displays a finalized Susulan as closed even if a legacy/stale child timestamp is missing.
- Durable Answer Sync ledger stores a canonical payload fingerprint (including answer content and flag state); reusing a mutation ID with altered content is rejected as IDEMPOTENCY_CONFLICT, while identical ACK replay remains valid after deadline. Existing installations receive the fingerprint column through the separate one-time `CBT-HERO_PHASE_6D_ANSWER_SYNC_PAYLOAD_HASH_UPGRADE.sql`; legacy rows remain NULL and fail closed for unverifiable replay.
- Manual score correction checks both the Attempt's own Jadwal and its root Jadwal, so a finalized root cannot be changed through a Susulan response. It locks root → child → response/Attempt to serialize against concurrent finalization.
- Psychology dimension code/name are copied into the immutable instrument-version dimension row and then into each result snapshot. Instrument version detail, scoring, result summary, detail, and CSV read those frozen labels instead of mutable `psych_dimension` master labels.
- Psychology result list, pending-scoring queue, and CSV export accept root MAIN Jadwal IDs only; child Susulan IDs return NOT_FOUND.
- Psychology manager API routes register the `master.exam.manage` role filter before use, so authentication alone is not sufficient to read sensitive Psychology results or operate instruments.
- Official result pointer advances monotonically by Attempt ID within a root schedule/participant pair. A newer snapshot for the same Attempt replaces its pointer; a rescore or correction of an older Attempt cannot roll the pointer back from a newer Susulan Attempt.
- Finalization/rescore idempotency is checked before terminal-state short-circuiting. A completed operation replays its ACK after later finalization; reusing the same key for a different action/payload still returns IDEMPOTENCY_CONFLICT. A new rescore after FINAL remains rejected.
- Participant exam discovery suppresses RESUME for legacy/inconsistent ACTIVE Attempts when either the child or root Jadwal is already finalized; the server-side RESUME gate remains authoritative.
- Participant finish response exposes immediate score only for Academic when `tampilkan_nilai_saat_selesai=1`. Psychology scores remain hidden from the participant finish response; authorized managers use the protected Psychology result workspace/export. This is a conservative privacy default and must be treated as a product policy, not an accidental equivalence with Academic.
- Academic Answer Sync validation, scoring, and manual-score range validation use the exact `prepared_assignment_item.soal_revision_id`, not the question's mutable current revision. Answer Sync no longer reads the current Bank type scoring mode; it validates against the frozen revision's response contract. Type weight is read from the frozen Prepared Assignment metadata, not the current `bank_type_config`; rescore therefore reproduces the scoring contract used when that participant's assignment was built.
- Academic item analysis groups by the scoring revision recorded in each result snapshot. If participants used different revisions of the same stable question, their statistics and detail responses are separated by revision; XLSX/PDF exports include the revision identifier.
- Manager Penilaian question lists and response queues are also revision-aware; manual scoring UI passes the selected revision and does not combine responses from other revisions. Live Scoring uses the frozen revision and assignment weight metadata so its displayed score follows the same assignment contract as official scoring.
- Manager Penilaian exposes per-response score adjustment history from `score_adjustment_log`, including old/new manual/effective values, reason, timestamp, and manager ID; the history endpoint is protected by the exam-manager API filter.
- Unanswered/blank Psychology WRITTEN items are consistently AUTO_ZERO: answer validation no longer marks a null payload PENDING_MANUAL, and the pending queue filters legacy blank TEXT responses so they are not presented for manual scoring.
- Operational BUKA/TAHAN access changes are excluded from both Academic and Psychology Preparation fingerprints. Toggling access controls participant entry only and does not make an otherwise valid Prepared Assignment stale or require a rebuild. Academic `tampilkan_nilai_saat_selesai` is also excluded because it controls result visibility at finish, not the prepared question/answer contract. Participant exam discovery now uses the same fingerprint-aware readiness check as START, rather than treating any database row with status READY as sufficient. Psychology instrument builder now supports uploading an image directly into an option's `content_html` by matching its `option_key`; the media token is attached to the immutable item revision and included in the Prepared Assignment media manifest.

## Acceptance

| ID | Scenario | Expected |
|---|---|---|
| 5G-01 | Finalize a root Jadwal while any root or Susulan Attempt is ACTIVE. | Reject; no result snapshots or finalization timestamps are committed. |
| 5G-02 | Finalize root with FINISHED Attempts on root and one or more Susulan Jadwal. | Every FINISHED Attempt in the root group receives a FINAL snapshot and the official result pointer is updated. |
| 5G-03 | Finalize root successfully. | Root and all child Susulan Jadwal are marked final; new Attempts on children are blocked. |
| 5G-04 | Submit manual score correction for a Susulan response after root finalization. | Reject with RESULT_ALREADY_FINAL. |
| 5G-05 | Call finalization or rescore directly with a child Susulan Jadwal ID. | Reject with ROOT_SCHEDULE_REQUIRED. |
| 5G-06 | Rescore from root before finalization. | Recalculate all FINISHED Attempts in the root group, including Susulan, without finalizing them. |
| 5G-07 | Repeat finalization after it is already complete. | Idempotent success; child schedules remain locked and existing child timestamps are preserved. |
| 5G-08 | Request Psychology result list, pending queue, or export using a child Susulan ID. | Reject with NOT_FOUND; these aggregate views are addressed by the root MAIN Jadwal only. |
| 5G-09 | Create a new Susulan after root finalization. | Reject with RESULT_ALREADY_FINAL. |
| 5G-10 | Structurally update a Susulan after root/child finalization. | Reject with RESULT_ALREADY_FINAL; root and child row locks follow root-first order. |
| 5G-11 | Replay an ACKed answer mutation ID with altered answer/flag payload. | Reject with IDEMPOTENCY_CONFLICT; identical fingerprint replay returns the original ACK. |
| 5G-12 | Manual scoring races with root finalization. | Both serialize on the root schedule lock; manual scoring either commits before finalization or is rejected after FINAL. |
| 5G-13 | Change BUKA/TAHAN access on Susulan while root finalization is running or already complete. | Root → child locking serializes the change; access change is rejected after root FINAL. |
| 5G-14 | START a Susulan when its root is already FINAL, including when the child timestamp is missing/stale. | Reject with RESULT_ALREADY_FINAL after root-first lock; no new Attempt is created. |
| 5G-15 | Rescore or correct an older Attempt after a participant has a newer Susulan Attempt. | Keep official_result_pointer on the newer Attempt; update pointer only for a newer Attempt or a newer snapshot of the same Attempt. |
| 5G-16 | Participant portal discovers a Susulan whose root is FINAL but child finalization timestamp is missing/stale. | Display the Susulan as closed; server START remains independently guarded. |
| 5G-17 | An authenticated manager without `master.exam.manage` calls Psychology instrument/result APIs. | Reject at the route role filter; only authorized exam managers can access Psychology data/APIs. |
| 5G-18 | Upgrade an existing Answer Sync ledger created by the earlier Phase 6D migration. | Apply the separate payload-hash ALTER once; existing rows remain NULL and cannot receive an unverifiable duplicate ACK, while new mutations are fingerprinted. |
| 5G-19 | A legacy/inconsistent ACTIVE Susulan Attempt exists after its root Jadwal has been finalized, then participant calls RESUME. | Reject with RESULT_ALREADY_FINAL after locking root → child → Attempt; no deadline extension, pause recovery, or access refresh is committed. |
| 5G-20 | Retry a previously completed RESCORE request after the root Jadwal has since been finalized. | Return the original idempotent success without creating another snapshot; a new rescore key is rejected after FINAL. |
| 5G-21 | Retry FINALIZE with the original key after FINAL, or reuse that key for a different operation/payload. | Same request returns idempotent success; key reuse with a different action/payload returns IDEMPOTENCY_CONFLICT. |
| 5G-22 | Participant portal lists a legacy/inconsistent ACTIVE Attempt after its root Jadwal has been finalized. | Display DITUTUP / RESULT_FINAL with no RESUME action; server-side RESUME independently rejects the request. |
| 5G-23 | Participant finishes Academic/Psychology Attempt with immediate result visibility configured. | Academic follows `tampilkan_nilai_saat_selesai`; Psychology score remains hidden from participant finish response and is available only in authorized manager result views. Verify this privacy policy before any future change. |
| 5G-24 | Edit a question revision or Bank type weight after a participant's Prepared Assignment has been used, then rescore or apply manual scoring. | Scoring uses the frozen `pai.soal_revision_id`, its answer key/rubric/max point, and frozen `metadata_json.weight_percent`; current question revision and current bank weight do not alter the historical Attempt. |
| 5G-25 | Different participants in one Jadwal have official snapshots tied to different revisions of the same stable question; open item analysis and detail/export. | Each revision is a separate analysis row and detail scope; statistics, question content, and XLSX/PDF rows must not mix different revisions. |
| 5G-26 | Compare Live Scoring with official scoring for an Attempt after the Bank type weight or question revision has changed since Preparation. | Live Scoring uses the frozen assignment revision and `metadata_json.weight_percent`; the displayed objective score must not silently use current Bank configuration. |
| 5G-27 | Open Manager Penilaian when a stable question has multiple revisions among Prepared Assignments. | Question list, response count, selected question detail, and manual scoring target one exact `soal_revision_id`; responses from other revisions are not mixed. |
| 5G-28 | Open Riwayat on a participant response with zero or multiple manual corrections. | Show an empty-state when no correction exists; otherwise show every old/new manual/effective score, reason, timestamp, and manager ID in descending chronological order. Read access is restricted to exam managers. |
| 5G-29 | Change the active Bank question revision or Bank type scoring mode after Preparation, then submit an answer mutation for the existing Attempt. | Answer Sync validates the payload against `pai.soal_revision_id` and the frozen revision scoring mode; the current question revision and Bank configuration do not alter the Attempt contract. |
| 5G-30 | Rename a Psychology dimension after a version is published and an Attempt result has been snapshotted. | Published version fingerprint, historical scoring dimension labels, result detail, summary, and CSV retain the labels captured by the version/result snapshots. |
| 5G-31 | Finish a Psychology Attempt with an unanswered or whitespace-only WRITTEN item, including a legacy response row marked PENDING_MANUAL. | The item scores AUTO_ZERO and is excluded from the manual-scoring queue; nonblank written responses remain pending manual scoring. |
| 5G-32 | Toggle Jadwal access BUKA → TAHAN → BUKA after Academic or Psychology Preparation is READY, without changing schedule structure or instrument/bank content. | Access state changes do not invalidate Prepared Assignment fingerprints; participant START is controlled by the current BUKA/TAHAN state, and no rebuild is required. |
| 5G-33 | Change Academic `tampilkan_nilai_saat_selesai` after Preparation is READY, without changing the assignment contract. | Prepared Assignment remains READY; finish-response visibility follows the latest Jadwal setting and no rebuild is required. |
| 5G-34 | Change a structural Preparation input after an assignment was marked READY, then open the participant exam portal. | Portal does not advertise START as available for a stale fingerprint; its readiness state matches the server START gate and shows preparation as not ready. |
| 5G-35 | Upload an image from the Psychology item builder with an option_key target, save the item, and prepare an assignment containing that item. | The token is stored in that option's content, attached to the immutable Psychology item revision as OPTION media, and the image is included in the Prepared Assignment media manifest for authorized Attempt delivery. |
| 5G-36 | A root Psychology Jadwal has a Susulan Attempt with a different instrument version/domain due to inconsistent legacy or manually changed data; open results, export, detail, rescore, or finalization. | Mismatched rows are visibly flagged and excluded from descriptive statistics; export/detail are blocked; pending scoring is scoped to the root version; rescore/finalization fail closed before snapshots or finalization timestamps are committed. |

## Verification boundary

No PHP lint, database migration, concurrency test, API integration test, or end-to-end regression has been run in this batch. Apply `CBT-HERO_PHASE_5G_PSYCHOLOGY_DIMENSION_SNAPSHOT_UPGRADE.sql` after the Phase 5F versioning upgrade; apply `CBT-HERO_PHASE_6D_ANSWER_SYNC_PAYLOAD_HASH_UPGRADE.sql` after the original Phase 6D ledger migration. Both are one-time migrations. GitHub mergeability is not evidence of runtime correctness. Keep this PR in Draft until the planned comprehensive test phase.
