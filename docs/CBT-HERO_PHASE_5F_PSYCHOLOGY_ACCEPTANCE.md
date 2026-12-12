# CBT-HERO — Phase 5F Psychology Acceptance

Status: **FOCUSED PASS — PHP 8.2/8.3, JavaScript syntax, PHPUnit and MariaDB 10.4 runtime/migration checks pass. Full HTTP/browser/mobile and operational acceptance remain deferred.**  
Scope: Psychology instrument authoring, immutable versions, Jadwal, Preparation, Attempt, sync, scoring, result snapshot, and manager review.

| ID | Scenario | Acceptance |
|---|---|---|
| P01 | Create a Psychology instrument under a PSIKOLOGIS Kegiatan. | Instrument and first DRAFT version are created in one transaction; actor/audit context is recorded. |
| P02 | Create a new version from an existing version. | Sections, item/revision mappings, dimensions, norms, scoring model and config are cloned; old version remains unchanged. |
| P03 | Edit a version after READY or locked by Preparation. | All structural write endpoints reject with VERSION_LOCKED. |
| P04 | Configure sections. | OBJECTIVE supports LIKERT, FORCED_CHOICE, SELECT_ONE, and MOST_LEAST; WRITTEN supports TEXT. Legacy SINGLE_CHOICE/MULTIPLE_CHOICE remains accepted only for compatibility. Section order must place all OBJECTIVE sections before WRITTEN sections. |
| P05 | Create/revise item content. | New immutable psych_item_revision is created; options and matrix rows bind to that revision; old revisions remain available to earlier versions. |
| P06 | Publish incomplete instrument. | Preflight blocks missing sections/items, invalid response modes, empty content, inactive items, missing objective options, and incomplete MATRIX option-to-dimension scoring rows. |
| P07 | Publish complete instrument. | Version becomes READY with a deterministic fingerprint. |
| P08 | Create Psychology Jadwal. | Schedule binds to a READY/LOCKED instrument version from the same PSIKOLOGIS Kegiatan and has no Bank Soal. |
| P09 | Prepare participants. | Assignment is generated from the immutable version; OBJECTIVE sections precede WRITTEN sections; assignment stores version ID/fingerprint and item dimension allocation; batches are bounded to 100 participants. |
| P10 | START/RESUME Psychology Attempt. | Shared Attempt lifecycle, schedule order, token, client ownership, fullscreen guard, strict deadline and Exambro proof boundary remain enforced. |
| P11 | Render objective and written sections. | LIKERT, FORCED_CHOICE, and SELECT_ONE use the shared single-choice presentation; MOST_LEAST renders two distinct selections (Sesuai/Tidak Sesuai); TEXT uses the written response control. Psychology scoring remains separate from academic scoring. |
| P12 | Sync Psychology answers. | Server validates LIKERT/FORCED_CHOICE/SELECT_ONE option keys and the two distinct MOST_LEAST keys against the frozen revision; durable ACK ledger and STRICT deadline rules are shared with Academic. |
| P13 | Score MATRIX objective responses. | Explicit psych_scoring_matrix points are aggregated into raw dimension scores; MOST_LEAST uses separate MOST and LEAST response roles; no academic weight normalization is applied. |
| P14 | Score MANUAL written responses. | Nonblank written/objective responses remain PENDING_MANUAL; blank responses become AUTO_ZERO; manager manual score is bounded by item max point, audited, and allocated to configured dimensions using versioned weights totaling 100%. |
| P15 | Finalize results. | Result type is PSYCHOLOGY; item and dimension snapshots are immutable; finalization waits for all required manual scoring. |
| P16 | View Psychology result. | Dedicated manager API/page displays raw score and dimensions separately from academic results; access is audited and not exposed to participant result display. |
| P17 | Apply norms. | Norm is applied only when an explicit, compatible norm group/population selection is available; otherwise status remains NOT_APPLIED and no interpretation is invented. |
| P18 | Reuse or replay commands. | Preparation, START/RESUME, sync, scoring and finalization idempotency are deterministic under duplicate/retry requests. |
| P19 | Offline timeout and late sync. | Shared STRICT policy applies; unacknowledged offline answers first received after deadline are rejected and visibly marked. |
| P20 | Regression across academic and psychology schedules. | Academic behavior remains unchanged; no psychology item/result is accidentally included in academic scoring, reporting or export. |
| P21 | Create SUSULAN for a Psychology Jadwal. | Susulan copies the exact immutable instrument version, targets active participants from the same Kegiatan, preserves target mode/supersede metadata, and uses the Psychology Preparation/Attempt/Scoring domain. |

## Implementation boundary notes

- Supported v1 item types: `LIKERT`, `FORCED_CHOICE`, `SELECT_ONE`, `MOST_LEAST`, and written `TEXT`. Legacy `SINGLE_CHOICE`/`MULTIPLE_CHOICE` values remain compatibility paths. Supported scoring models: `MATRIX` and `MANUAL`.
- The shared renderer maps LIKERT/FORCED_CHOICE/SELECT_ONE to the common PG widget, MOST_LEAST to a dedicated paired-selection control, and TEXT to URAIAN. Scoring, instrument version, result type and norms remain in the Psychology domain.
- Reverse-scoring points are explicitly represented in the configured scoring matrix; no generic reverse formula is assumed without instrument-specific scale rules.
- Norm rows are versioned but are not automatically applied without an explicit compatible norm-group selection.
- Fine-grained result permissions beyond the current `master.exam.manage` boundary remain a security-policy decision to finalize before production.

| P22 | Item revision berisi token gambar lokal atau Audio/Video Google Drive. | Media diikat ke psych_item_revision_media, divalidasi ACTIVE/provider, ikut frozen assignment media manifest, dan tidak terhapus oleh cleanup asset akademik. |

| P23 | Manager mengekspor hasil Psikologi. | CSV terpisah memuat skor mentah dan dimensi, memakai no-store, melindungi teks dari formula injection, dan setiap export dicatat pada audit log. |
| P24 | Publish instrument dengan alokasi dimensi tidak valid. | Preflight menolak bobot yang tidak berjumlah 100%, dimensi yang tidak terdaftar pada versi tersebut, dan matrix yang menunjuk dimensi lintas versi. |
| P25 | Psychology schedule muncul pada public Live Scoring. | Tidak boleh muncul; public Live Scoring tetap akademik saja karena hasil Psikologi bersifat sensitif dan hanya tersedia melalui manager authorization. |
| P26 | Manager melihat ringkasan hasil Psikologi. | Halaman menampilkan statistik deskriptif total dan dimensi hanya dari hasil scoring COMPLETE; tidak menghasilkan norma, diagnosis, atau interpretasi klinis otomatis. |
| P27 | Simpan rentang norma yang tumpang tindih. | Sistem menolak rentang yang overlap pada versi, dimensi, dan norm_group yang sama agar kategori tidak ambigu. |
| P28 | Buat item dengan alokasi dimensi manual. | Builder mengirim dimension_map, service menyimpan relasi ke psych_version_item_dimension, dan Preparation membekukan alokasi ke metadata assignment. |
| P29 | Publikasikan matriks scoring dengan skor melampaui Max Point. | Preflight menghitung skor maksimum yang mungkin dari aturan opsi (pilihan tunggal/jamak) dan menolak jika melampaui Max Point item. |
| P30 | Item manual/tertulis tidak dialokasikan ke dimensi. | Preflight memberi peringatan yang terlihat bahwa skor item tersebut tidak akan menambah skor dimensi; operator tetap dapat memilih desain total-only. |

| P31 | Buat instrumen dengan kategori sekolah. | Kategori Kepribadian, Minat, Sikap, Motivasi, dan Gaya dan Kebiasaan Belajar tersimpan pada instrumen; label kategori tidak memakai istilah Workstyle. |
| P32 | Jawab item MOST_LEAST. | Peserta memilih dua opsi berbeda untuk Sesuai dan Tidak Sesuai; opsi sama/asing ditolak, jawaban parsial tidak dianggap lengkap dan diberi skor nol bila Attempt selesai. |
| P33 | Jawab item LIKERT, FORCED_CHOICE, dan SELECT_ONE. | Ketiganya menerima tepat satu opsi yang tersedia dan menggunakan aturan skor eksplisit pada matriks. |
| P34 | Publikasikan matriks MOST_LEAST. | Setiap opsi mempunyai aturan MOST dan LEAST; preflight menghitung maksimum dari seluruh pasangan terurut yang berbeda dan menolak jika melampaui Max Point. |
| P35 | Buat snapshot MATRIX dan MANUAL untuk MOST_LEAST. | Snapshot MATRIX menjumlahkan poin MOST/LEAST ke skor mentah dan dimensi; mode MANUAL menunggu koreksi, lalu memasukkan skor manual ke dimensi sesuai bobot versi. |

## Verified CI evidence — 2026-12-12

- Workflow run: `48961024026` — all three jobs PASS.
- PHP 8.2 and 8.3: changed-file PHP lint, changed-file JavaScript syntax, and PHPUnit `OK (6 tests, 16 assertions)`.
- MariaDB 10.4 disposable database: base schema + Phase 6D prerequisite + Phase 5F migration; InnoDB tables, unique indexes, exact-version foreign keys, and dimension allocation constraints PASS.
- MariaDB Psychology runtime service acceptance: `OK (1 test, 30 assertions)`; covers LIKERT validation, MOST_LEAST distinct/unknown/partial validation and role scoring, MATRIX/MANUAL snapshot scoring, exact-version Preparation, frozen runtime metadata, and Psychology Attempt bootstrap returning MOST_LEAST items/options/answers.
- No local or production database was modified.

### Deferred, non-blocking acceptance

- Full browser/HTTP end-to-end for START → bootstrap → MOST_LEAST UI → durable Answer Sync → finalization.
- Susulan replacement/reconciliation with Psychology attempts; media extraction/manifest full lifecycle; real-device/mobile and offline recovery.
- Load/concurrency testing at operational scale and granular Psychology-result permissions beyond `master.exam.manage`.
- Norm application remains explicit-only; advanced analysis/report templates remain outside this Batch 5F merge.
