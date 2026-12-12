# CBT-HERO — Acceptance Evidence OP-03 sampai OP-07

Tanggal: 12 Desember 2026

## Batas pengujian

Pengujian database berjalan hanya pada MariaDB disposable milik GitHub Actions. Tidak ada database lokal maupun produksi yang diubah.

## Status skenario

| Skenario | Bukti | Status |
|---|---|---|
| OP-03 — Live Edit media pada Attempt ACTIVE | Source review confirms root/child Jadwal and ACTIVE Attempt locks are acquired before changing revisions and assignment media mappings. The new two-session MariaDB probe verifies a competing InnoDB root Jadwal lock blocks until commit. | Lock primitive PASS after this PR CI; full Live Edit service + browser delta race remains open. |
| OP-04 — Media IDOR | Integration test checks assigned Psychology media for the owner, denial for another participant, and denial for media outside the assignment allowlist. | PASS in PR #21 CI. |
| OP-05 — MAIN + multiple Susulan | Integration test exercises MAIN, two Susulan replacements, Rescore, finalization, latest-attempt official pointer, and historical snapshot retention. | PASS in PR #21 CI. |
| OP-06 — Finalisasi vs koreksi/rescore | Post-FINAL correction and Rescore are rejected without changing FINAL snapshot payload/count or official pointer. Independent-session lock probe verifies the root Jadwal InnoDB lock is mutually blocking. | Post-FINAL guards PASS in PR #21 CI; shared lock primitive pending this PR CI; full competing service requests remain open. |
| OP-07 — Media Psikologi to versioned snapshot | Integration test links media to psych_item_revision, prepares assignment, verifies Attempt bootstrap manifest and ownership-scoped media access, and checks Psychology result/snapshot version lineage. | PASS in PR #21 CI. |

## Source review

- Live Edit locks root Jadwal, Susulan Jadwal, and ACTIVE Attempts before changing revisions.
- Assignment refresh excludes historical assignments whose Attempts are finished; unused and ACTIVE assignments may be refreshed.
- Live Edit media manifest is constrained by active revision references and prepared_assignment_media; local/Drive URLs are rebuilt canonically.
- Attempt media delivery validates participant ownership, ACTIVE asset status, revision reference, and assignment allowlist.
- Psychology snapshots store item/dimension results and version lineage append-only. Media bytes are not part of scoring snapshot payloads.

## Exact concurrency limitation

The new independent-session test uses two real MariaDB connections and an InnoDB Jadwal row. It proves lock contention and release, not two complete HTTP/service requests racing against each other. Therefore OP-03 and OP-06 are not yet declared full end-to-end concurrency PASS. Remaining work is to exercise Live Edit against an ACTIVE Attempt and finalization against ManualOverride/Rescore as simultaneous service invocations. Load for 1,500–2,000 participants and the complete browser media lifecycle are also outside this PR.
