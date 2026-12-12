# CBT-HERO — Acceptance Evidence OP-03 sampai OP-07

Tanggal: 12 Desember 2026

## Batas pengujian

Pengujian database berjalan hanya pada MariaDB disposable milik GitHub Actions. Tidak ada database lokal maupun produksi yang diubah.

## Status skenario

| Skenario | Bukti | Status |
|---|---|---|
| OP-03 — Live Edit media pada Attempt ACTIVE | Source review confirms root/child Jadwal and ACTIVE Attempt locks are acquired before changing revisions and assignment media mappings. An independent-session MariaDB probe verifies a competing InnoDB root Jadwal lock blocks until commit. | Shared lock primitive PASS; full Live Edit service + browser delta race remains open. |
| OP-04 — Media IDOR | Integration test checks assigned Psychology media for the owner, denial for another participant, and denial for media outside the assignment allowlist. | PASS in PR #21 CI. |
| OP-05 — MAIN + multiple Susulan | Integration test exercises MAIN, two Susulan replacements, Rescore, finalization, latest-attempt official pointer, and historical snapshot retention. | PASS in PR #21 CI. |
| OP-06 — Finalisasi vs koreksi/rescore | This PR starts real FinalizationService, ManualOverrideService, and RescoreService calls in three separate PHPUnit/PHP processes, queued behind one held root Jadwal lock. Expected outcome: finalization wins; correction and Rescore receive RESULT_ALREADY_FINAL. | Awaiting this PR CI. |
| OP-07 — Media Psikologi to versioned snapshot | Integration test links media to psych_item_revision, prepares assignment, verifies Attempt bootstrap manifest and ownership-scoped media access, and checks Psychology result/snapshot version lineage. | PASS in PR #21 CI. |

## Source review

- Live Edit locks root Jadwal, Susulan Jadwal, and ACTIVE Attempts before changing revisions.
- Assignment refresh excludes historical assignments whose Attempts are finished; unused and ACTIVE assignments may be refreshed.
- Live Edit media manifest is constrained by active revision references and prepared_assignment_media; local/Drive URLs are rebuilt canonically.
- Attempt media delivery validates participant ownership, ACTIVE asset status, revision reference, and assignment allowlist.
- Snapshot Psikologi menyimpan hasil item/dimensi dan versi snapshot secara append-only.

## Exact concurrency limitation

OP-06 is tested through competing real service invocations in separate PHP processes and independent MariaDB sessions; its result must be confirmed by this PR CI before being marked PASS. OP-03 still has only source review and the shared InnoDB lock primitive probe: full Live Edit against an ACTIVE academic Attempt, including manifest delta/bootstrap/browser observation, remains open. Load for 1.500–2.000 peserta and complete browser media lifecycle are also outside this PR.
