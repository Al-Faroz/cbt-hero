# CBT-HERO — Batch 5I Psychology Instrument Import

Status: **SOURCE IMPLEMENTED — NOT TESTED**
Branch: `feat/batch-5i-psychology-import`
Base: `feat/batch-5h-psychology-authoring` at `150cb29`

## Objective

Add a controlled Word/Excel import workflow for Psychology instrument items without routing records through the Academic Bank Soal importer.

## Locked domain rules

- Import target is one existing Psychology instrument version in DRAFT state.
- READY or Preparation-locked versions reject upload, validation, and commit.
- Import never creates or changes an instrument, section, dimension, norm, scoring model, or population rule implicitly.
- Every imported row must reference an existing section by `section_key`.
- Supported item response modes remain the current Psychology modes: `SINGLE_CHOICE`, `MULTIPLE_CHOICE`, and `TEXT`.
- OBJECTIVE sections require options and a valid explicit scoring matrix; WRITTEN sections accept text response and do not create objective options.
- Reverse scoring remains rejected by the current Psychology preflight/Answer Sync policy. Import must not bypass that rule.
- Item dimension allocation is optional; when supplied, all dimension IDs must belong to the selected version and weights must satisfy the existing service contract.
- Existing item/media references use the established `[[media:ID]]` syntax. Import does not extract or activate embedded media; it only accepts references to already ACTIVE media assets.
- Import uses staging and a preview/validation step. No item is written to the live instrument until explicit commit.
- Commit is all-or-nothing. A failed row must not leave a partial set of imported items.
- Imported rows are capped at 200 per job and files at 5 MB.
- Each upload, validation, exclusion/edit, and commit is audit logged. Import payloads are private and responses use no-store.

## File contract

### Excel (XLSX) — format teknis lama

XLSX tetap memakai satu sheet `ITEMS` dengan sembilan header teknis:

1. `section_key`
2. `stable_key`
3. `item_type`
4. `sequence_no`
5. `max_point`
6. `content_html`
7. `options_json`
8. `score_map_json`
9. `dimension_map_json`

Kolom JSON berisi array dengan payload yang diterima `PsychologyInstrumentService::createItem()`. Format Excel belum diubah pada increment ini.

### Word (DOCX) — format pengisian manusiawi

Word dibuat berdasarkan versi DRAFT yang sedang dipilih dan menampilkan kode/nama bagian serta dimensi yang tersedia pada versi tersebut. Word menggunakan blok tabel per butir, mengikuti pola tabel terstruktur Template Word Bank Soal. Satu file menyediakan lima blok awal; pengguna dapat menyalin seluruh tabel untuk menambah butir.

Setiap blok berisi field:

1. Kode Bagian
2. Kode Butir
3. Format Butir
4. Urutan
5. Skor Maksimum
6. Pernyataan / Pertanyaan
7. Pilihan Respons
8. Matriks Skor per Dimensi
9. Alokasi Dimensi
10. Pembalikan Skor

Format Butir yang dikenali: `Pilihan Tunggal`, `Pilih Lebih dari Satu`, `Likert`, `Forced-Choice`, `Pilih Satu`, `Sesuai / Tidak Sesuai`, dan `Isian`.

Pilihan respons ditulis satu per baris, misalnya `A. Sangat Tidak Sesuai`. Matriks skor ditulis satu baris per opsi, misalnya `A | KETELITIAN=0; MOTIVASI=1`; kode dimensi dipetakan ke ID dimensi versi terpilih saat validasi. Peran `IGNORE` dan `REVERSE(n)` didukung sesuai guard scoring yang sudah ada. Alokasi dimensi bersifat opsional dan memakai format `KETELITIAN=50%; MOTIVASI=50%`. Pembalikan skor diisi `Ya` atau `Tidak`.

Template Word hanya dapat diunduh untuk versi DRAFT yang belum terkunci. Parser masih menerima DOCX teknis lama untuk kompatibilitas. Header dan label blok Word baru tidak boleh diubah. XLSX formulas, macros, external links, and unknown sheets remain rejected. Konten DOCX tetap melalui sanitizer dan tidak diperlakukan sebagai HTML aktif.

## Workflow

1. Choose a DRAFT instrument version.
2. Download the version-specific import template.
3. Fill the table and upload the file.
4. Server parses the document into isolated staging records.
5. Validate each row against the selected version, section, response mode, options, matrix, dimensions, duplicate keys/sequences, and item preflight constraints.
6. Manager reviews the preview and can exclude or restore invalid/unwanted rows; row payload editing is not part of this increment.
7. Explicit commit revalidates under a version row lock and persists all accepted rows in one transaction.
8. The version fingerprint is refreshed once after successful commit.

## Out of scope

- Importing/creating sections, dimensions, norms, instrument versions, or population mappings.
- Importing participant responses or existing results.
- Importing embedded images, audio, or video binaries.
- Reverse scoring or inferred scoring formulas.
- Importing into READY/LOCKED versions.
- Replacing the existing Academic Bank Soal import flow.

## Acceptance

- P01 DRAFT version accepts XLSX and DOCX with exact headers.
- P02 Wrong version, unknown section, unsupported item type, malformed JSON, duplicate stable key/sequence, or invalid scoring matrix is rejected in preview.
- P03 Formula cells, macro-enabled files, zip bombs, path traversal entries, oversized files, and malformed Office packages are rejected.
- P04 Upload and preview never mutate live Psychology item/version tables.
- P05 Excluded rows are not committed.
- P06 Commit is atomic and idempotent; duplicate commit cannot create duplicate items.
- P07 Version fingerprint changes only after successful commit.
- P08 READY/locked versions reject all import mutations.
- P09 Imported media tokens resolve only to ACTIVE Psychology-compatible media references.
- P10 Audit and no-store behavior cover upload, preview, and commit.
- P11 Academic import behavior and Academic scoring remain unchanged.

## Verification boundary

Static source checks are not acceptance tests. PHP syntax, Office parser fixtures, SQL migration, transaction rollback, idempotency, permission denial, and browser preview tests must be run before Batch 5I is accepted. Keep the PR Draft and do not merge/deploy before the agreed comprehensive test phase.

## Implemented source scope (initial 5I increment)

- Added isolated `psych_import_jobs` and `psych_import_staging_items` tables through `CBT-HERO_PHASE_5I_PSYCHOLOGY_IMPORT_STAGING_UPGRADE.sql`.
- Added a technical XLSX template and a human-readable per-item Word template; legacy technical DOCX remains accepted.
- Added upload, parsing, validation, preview, exclude/restore, and explicit commit endpoints under the Psychology API.
- Added a manager import panel with preview/status/commit controls.
- Parsing accepts a single `ITEMS` sheet for XLSX, per-item field tables for the new DOCX, and the legacy technical DOCX table. It rejects Office macros, external relationships, formulas, malformed packages, excessive archive size, and oversized files.
- All content is converted to escaped plain-text HTML. Existing `[[media:ID]]` tokens can be referenced, but the referenced media must already be ACTIVE and is checked by the existing media attachment service during commit.
- MATRIX scoring requires a complete option × version-dimension map with non-negative points and only `SELECT`/`IGNORE` roles. MANUAL scoring requires an empty matrix. Reverse scoring is not accepted.
- Import commits are wrapped in an outer transaction; item creation skips repeated fingerprint invalidation and the version fingerprint is invalidated once after all accepted rows are created.
- The importer does not edit staged payloads. Invalid rows must be excluded or corrected in the source file and uploaded again.
- SQL migration is a one-time upgrade and must not be run twice.

## Current source verification

- Git diff against Batch 5H contains the isolated staging migration, service, controller, routes, manager UI, and acceptance documentation.
- PHP lint, database migration execution, Office fixture parsing, transaction rollback, permission denial, and browser workflow are **NOT TESTED** in this environment.
- Keep the pull request Draft. Do not merge or deploy until the local migration and agreed comprehensive test phase.
