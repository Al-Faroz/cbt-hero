# CBT-HERO — Acceptance Evidence OP-03 sampai OP-07

Tanggal: 12 Desember 2026

## Batas pengujian

Pengujian database berjalan hanya pada MariaDB disposable milik GitHub Actions. Tidak ada database lokal maupun produksi yang diubah.

## Status skenario

| Skenario | Bukti | Status |
|---|---|---|
| OP-03 — Live Edit media pada Attempt ACTIVE | New MariaDB test runs the real QuestionLiveEditService in a separate PHP process while an independent session holds the ACTIVE Attempt row lock; then verifies the active assignment revision/media mapping, bootstrap manifest, cursor-based revision delta, and unchanged FINISHED assignment. Chromium E2E verifies the browser applies the returned content/media delta into runtime state and IndexedDB. | Implementation + tests added; awaiting PR CI. |
| OP-04 — Media IDOR | Integration test checks assigned Psychology media for the owner, denial for another participant, and denial for media outside the assignment allowlist. | PASS in PR #21 CI. |
| OP-05 — MAIN + multiple Susulan | Integration test exercises MAIN, two Susulan replacements, Rescore, finalization, latest-attempt official pointer, and historical snapshot retention. | PASS in PR #21 CI. |
| OP-06 — Finalisasi vs koreksi/rescore | Real FinalizationService, ManualOverrideService, and RescoreService calls run in three separate PHPUnit/PHP processes, queued behind one held root Jadwal lock. Finalization wins; correction and Rescore receive RESULT_ALREADY_FINAL. | PASS in PR #23 CI. |
| OP-07 — Media Psikologi to versioned snapshot | Integration test links media to psych_item_revision, prepares assignment, verifies Attempt bootstrap manifest and ownership-scoped media access, and checks Psychology result/snapshot version lineage. | PASS in PR #21 CI. |

## Source review

- Live Edit locks root Jadwal, Susulan Jadwal, and ACTIVE Attempts before changing revisions.
- Each Live Edit on an ACTIVE Attempt writes a durable per-item revision event keyed by the Attempt sync cursor. Runtime status and Answer Sync return only events newer than the client cursor, even though the assignment scoring pin advances.
- The additive OP-03 upgrade backfills current in-flight Live Edit revisions from revision metadata; historical FINISHED assignments are not rewritten.
- Assignment refresh excludes historical assignments whose Attempts are finished; unused and ACTIVE assignments may be refreshed.
- Live Edit media manifest is constrained by active revision references and prepared_assignment_media; local/Drive URLs are rebuilt canonically.
- Attempt media delivery validates participant ownership, ACTIVE asset status, revision reference, and assignment allowlist.
- Snapshot Psikologi menyimpan hasil item/dimensi dan versi snapshot secara append-only.

## Exact concurrency limitation

OP-03 now has a real service-level MariaDB lock test, bootstrap/manifest and cursor-delta assertions, plus a Chromium browser test for IndexedDB/runtime media application; all must pass in this PR CI before OP-03 is marked PASS. OP-06 passed in PR #23 CI. Load for 1.500–2.000 peserta and a full physical media download/render lifecycle remain outside this acceptance suite.
