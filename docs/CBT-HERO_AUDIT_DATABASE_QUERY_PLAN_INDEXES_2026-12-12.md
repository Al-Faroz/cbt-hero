# CBT-HERO — Audit Database Query Plan & Indexes

Tanggal audit: 12 Desember 2026  
Target: MariaDB 10.4.32 / InnoDB  
Source code: commit `d6b6a8b469aed60cac35411a6d0c512d85591271`  
Schema evidence: Library dump `cbt_hero (3)(1).sql`, dump dibuat 10 Desember 2026  
Mode: static schema/source audit + read-only diagnostics; tidak ada koneksi ke database lokal.

## Ringkasan

- Dump memuat **62 tabel**; seluruh 62 tabel didefinisikan menggunakan InnoDB.
- Dump mendefinisikan 62 primary key, 41 unique key, 126 secondary key, dan 117 foreign-key constraint.
- Tidak ditemukan indikasi tabel tanpa primary key atau tabel non-InnoDB pada dump ini.
- Kesesuaian query/index belum dapat dinyatakan PASS secara runtime: dump adalah struktur/seed tanpa distribusi data operasional yang memadai dan tidak menyediakan statistik kardinalitas aktual.
- Tidak ada DDL yang dijalankan dan tidak ada indeks yang dihapus.

## Temuan 1 — Dump tidak memuat indeks Phase 5P yang sudah ada di source schema

Schema repository `docs/CBT-HERO_SCHEMA_v1.0.sql` sudah memuat:

```sql
idx_attempt_root_status_membership
(root_jadwal_id, status, peserta_kegiatan_id)
```

Tetapi indeks tersebut **tidak ada** pada dump terbaru yang diberikan. Upgrade idempotent-nya sudah tersedia di:

`docs/CBT-HERO_PHASE_5P_QUERY_PLAN_INDEX_UPGRADE_2026-12-10.sql`

Indeks ini melayani query missing official pointer dan antrean scoring yang memfilter Attempt berdasarkan root Jadwal + status, serta membership untuk correlated lookup.

**Tindak lanjut:** setelah backup, jalankan hanya upgrade Phase 5P tersebut pada database target, lalu verifikasi dengan SHOW INDEX. Jangan import ulang dump dan jangan menjalankan seluruh file upgrade secara massal.

## Temuan 2 — Kandidat indeks untuk lookup Attempt per Jadwal dan membership

Source `AttemptStartService::start()` memeriksa apakah peserta sudah mempunyai Attempt pada Jadwal:

```sql
SELECT id, status
FROM attempt
WHERE jadwal_id = ?
  AND peserta_kegiatan_id = ?
ORDER BY id DESC
LIMIT 1;
```

Pola serupa digunakan dalam pemeriksaan target Preparation (`own_attempt`). Pada dump, indeks yang diawali `jadwal_id` adalah `idx_attempt_monitor(jadwal_id, status, last_sync_at)`; indeks ini tidak menempatkan `peserta_kegiatan_id` sebagai key part kedua. Indeks `fk_attempt_pk(peserta_kegiatan_id)` juga tidak mengawali `jadwal_id`.

**Kandidat untuk diuji, belum disetujui untuk diterapkan:**

```sql
CREATE INDEX idx_attempt_schedule_membership
ON attempt (jadwal_id, peserta_kegiatan_id);
```

Primary key InnoDB (`id`) otomatis menjadi suffix secondary index, sehingga tidak perlu menambahkan `id` sebagai kolom eksplisit hanya untuk mendukung urutan ID pada lookup ini.

Alasan belum langsung menambahkannya: EXPLAIN pada tabel kosong/tanpa data representatif tidak membuktikan peningkatan biaya nyata. Jalankan diagnostik pada DB dengan volume data uji yang realistis; bandingkan `key`, `rows`, `filtered`, dan `Extra` sebelum/ sesudah indeks.

## Temuan 3 — Kandidat indeks redundan secara prefix

Dua pasangan berikut memiliki potensi redundansi struktural:

1. `attempt.idx_attempt_root_participant(root_jadwal_id, peserta_kegiatan_id)` merupakan prefix dari unique key `uq_attempt_number(root_jadwal_id, peserta_kegiatan_id, attempt_no)`.
2. `jadwal.idx_jadwal_kegiatan_time(kegiatan_id, mulai_at)` merupakan prefix dari `idx_jadwal_slot_order(kegiatan_id, mulai_at, batas_mulai_at, urutan_ujian)`.

Ini hanya temuan struktur. **Jangan drop** indeks tersebut sebelum memeriksa seluruh query, constraint, penggunaan indeks (`performance_schema` bila tersedia), serta pengukuran beban. Indeks yang tampak redundant dapat tetap dipertahankan karena alasan kompatibilitas/operasional atau distribusi query.

## Temuan 4 — Jalur penting lain sudah memiliki dukungan indeks yang masuk akal

- Active attempt: `attempt_active_lock` memiliki primary key `peserta_id` dan unique key `attempt_id`.
- Active Attempt per peserta: `attempt.idx_attempt_participant_status(peserta_id, status)`.
- Riwayat root + membership: `attempt.idx_attempt_root_participant` dan prefix unique `uq_attempt_number`.
- Preparation assignment: unique `uq_assignment_seq(generated_for_jadwal_id, peserta_kegiatan_id, assignment_seq)` serta `idx_assignment_jadwal_status(generated_for_jadwal_id, peserta_kegiatan_id, status)`.
- Answer Sync: unique `uq_attempt_answer_mutation(attempt_id, mutation_id)`, `idx_answer_mutation_item`, dan indeks response per Attempt.
- Official result pointer: unique `uq_official_result(root_jadwal_id, peserta_kegiatan_id)`.
- Result snapshot: unique `uq_result_snapshot_version(attempt_id, snapshot_version)`.
- Psych dimension result: unique `uq_psych_dimension_result(result_snapshot_id, psych_dimension_id)`.

## Batas verifikasi EXPLAIN

Dokumen audit query plan laporan Psikologi 10 Desember telah tersedia dan mencakup missing pointer, pending scoring queue, official pointer, serta dimension result. Diagnostik tersebut belum dijalankan terhadap database lokal melalui sesi ini.

Tambahan diagnostik Attempt START/Preparation ada di:

`docs/CBT-HERO_DATABASE_QUERY_PLAN_DIAGNOSTICS_READONLY_2026-12-12.sql`

EXPLAIN bersifat read-only. Ganti nilai contoh ID dengan Jadwal dan membership yang benar-benar ada. Jalankan pada database uji/target yang telah dibackup. Simpan JSON plan dan jumlah baris tabel.

## Keputusan audit

1. **PASS — struktur dasar:** seluruh tabel InnoDB dan memiliki primary key pada dump.
2. **GAP terkonfirmasi — sinkronisasi schema:** dump belum memiliki indeks Phase 5P yang sudah ada di schema repository.
3. **Kandidat optimasi:** indeks `attempt(jadwal_id, peserta_kegiatan_id)` untuk lookup Attempt per Jadwal.
4. **Belum dinilai:** EXPLAIN aktual, cardinality, slow query, buffer pool, latency, dan load test.
5. Tidak ada indeks yang dihapus/ditambahkan pada database. Penerapan DDL tetap memerlukan backup dan verifikasi di lingkungan target.

Audit ini tidak menyatakan database production siap beban besar hanya berdasarkan struktur dump atau CI.


## Observasi EXPLAIN dari database lokal — 12 Desember 2026

Pengujian read-only dilakukan pengguna melalui phpMyAdmin pada MariaDB lokal. Hasil berikut adalah observasi planner pada kondisi data saat pemeriksaan, **bukan benchmark performa atau bukti kapasitas produksi**.

### Distribusi data yang diperiksa

- `prepared_assignment`: 31 baris; seluruhnya `READY`, untuk `generated_for_jadwal_id = 2`.
- `jadwal`: 2 baris; keduanya `access_state = 'BUKA'`, keduanya `parent_jadwal_id IS NULL`.
- `attempt`: 0 baris.
- `jadwal_peserta_target`: 0 baris.
- `attempt_response`: 0 baris.
- `official_result_pointer`: 0 baris.
- `result_snapshot`: 0 baris.

### Hasil EXPLAIN yang dapat diamati

| Query pattern | Hasil planner | Penilaian |
|---|---|---|
| Preparation: jadwal + membership + status READY, ORDER BY assignment_seq DESC LIMIT 1 | `ref`, key `uq_assignment_seq`, key parts jadwal + membership, estimasi 1 row | Indeks yang ada dipilih; tidak ada alasan menambah indeks dari sampel ini |
| Preparation: jadwal + membership, ORDER BY assignment_seq DESC | `ref`, key `uq_assignment_seq`, estimasi 1 row | Indeks yang ada dipilih |
| Jadwal berdasarkan kegiatan, ORDER BY mulai_at DESC | `ref`, key `idx_jadwal_kegiatan_time`, `using_index: true`, estimasi 1 row | Indeks yang ada dipilih |
| Jadwal berdasarkan access_state, ORDER BY mulai_at dan batas_mulai_at | `ref`, key `idx_jadwal_access`, `using_index: true`, estimasi 2 rows | Indeks yang ada dipilih |
| Jadwal berdasarkan parent, ORDER BY mulai_at | `ref`, key `idx_jadwal_parent`, terdapat `filesort`, estimasi 1 row | Pencarian memakai indeks; pengurutan tidak tercakup indeks |
| Attempt berdasarkan jadwal + membership, ORDER BY id DESC LIMIT 1 | `index`, key `PRIMARY`, kondisi jadwal dan membership menjadi filter tambahan | Tabel kosong; belum membuktikan apakah kandidat indeks gabungan memberi manfaat |
| Official result pointer berdasarkan root + membership | `Impossible WHERE` | Tabel pointer kosong; tidak dapat menilai jalur lookup dengan data aktual |

### Batas kesimpulan

1. Preparation dan dua pola Jadwal telah menunjukkan pemilihan indeks yang sesuai pada data lokal yang tersedia.
2. Query parent Jadwal memakai `idx_jadwal_parent`, tetapi masih melakukan `filesort`. Kandidat gabungan `(parent_jadwal_id, mulai_at)` **belum disetujui**; dua baris jadwal tanpa child tidak cukup untuk membenarkan DDL.
3. Query Attempt tidak dapat digunakan untuk menilai performa karena tabel `attempt` kosong. Kandidat `idx_attempt_schedule_membership` tetap menunggu bukti dari data representatif atau benchmark fixture terisolasi.
4. Query official pointer dan Result Snapshot tidak dapat dinilai secara runtime karena kedua tabel kosong.
5. Belum ada DDL, DML, pembuatan data contoh, atau perubahan pada database lokal.
6. Tidak diperlukan lagi pengulangan EXPLAIN terhadap tabel kosong. Tahap runtime yang belum dapat dinilai ditandai **DEFERRED / menunggu data representatif**, bukan dibebankan sebagai rangkaian pemeriksaan manual berulang kepada operator.


## Konfirmasi langsung terhadap indeks Phase 5P pada database lokal

Pemeriksaan `SHOW INDEX FROM attempt` yang dilakukan melalui phpMyAdmin menunjukkan bahwa indeks berikut **belum ada** pada database lokal yang diperiksa:

`idx_attempt_root_status_membership(root_jadwal_id, status, peserta_kegiatan_id)`

Ini mengonfirmasi gap yang sebelumnya hanya terlihat pada dump: schema lokal belum sinkron dengan schema repository/upgrade Phase 5P untuk indeks tersebut. Temuan ini terpisah dari kandidat indeks `(jadwal_id, peserta_kegiatan_id)`.

**Tindakan yang direkomendasikan:** setelah backup lokal diverifikasi, terapkan hanya file `docs/CBT-HERO_PHASE_5P_QUERY_PLAN_INDEX_UPGRADE_2026-12-10.sql`, lalu verifikasi keberadaan indeks dengan `SHOW INDEX`. Tindakan ini mengubah schema, sehingga tidak dilakukan oleh audit ini tanpa persetujuan eksplisit pengguna. Jangan menjalankan seluruh upgrade SQL sekaligus.



## Verifikasi source code pada commit audit

Source pada commit dasar PR #17 diperiksa langsung untuk memvalidasi bentuk query, bukan hanya menebak dari nama indeks:

- `app/Services/AttemptStartService.php`
  - START lookup: `attempt WHERE jadwal_id = ? AND peserta_kegiatan_id = ? ORDER BY id DESC`.
  - Riwayat MAIN/Susulan: `attempt WHERE root_jadwal_id = ? AND peserta_kegiatan_id = ? ORDER BY attempt_no DESC, id DESC`.
  - Active lock diambil dari `attempt_active_lock` melalui `peserta_id`, lalu join ke `attempt.id`.
- `app/Services/PreparationService.php`
  - `readyAssignmentForStart()` mencari `prepared_assignment` berdasarkan jadwal + membership + status READY, dengan urutan `assignment_seq DESC`.
  - Validasi target Susulan memakai `NOT EXISTS` ke `attempt` berdasarkan jadwal + membership.
  - Query validasi target juga membaca riwayat root dan status Attempt untuk FIRST_ATTEMPT / REPLACEMENT.

Implikasi indeks dari source dan bukti lokal:

1. `uq_assignment_seq(generated_for_jadwal_id, peserta_kegiatan_id, assignment_seq)` mendukung pencarian Preparation yang diuji; hasil EXPLAIN lokal memilih indeks tersebut.
2. `uq_attempt_number(root_jadwal_id, peserta_kegiatan_id, attempt_no)` mendukung pencarian riwayat root/membership dan pengurutan nomor Attempt; indeks unik juga menjamin tidak ada duplikasi nomor dalam satu root + membership.
3. Belum ada indeks yang diawali `(jadwal_id, peserta_kegiatan_id)` pada hasil `SHOW INDEX FROM attempt` lokal. Ini tetap kandidat untuk START lookup dan anti-join Preparation; jangan diterapkan tanpa pembandingan pada fixture representatif karena tabel Attempt lokal kosong.
4. `attempt_active_lock` memiliki PK `peserta_id` dan unique `attempt_id`, sesuai pola lookup active lock yang ditemukan di source.

## Pemeriksaan CI dokumentasi

GitHub Actions workflow **CBT-HERO Quality Gate**, run #730, pada commit dokumentasi `a2377840c5f9707b96d99afbb5e8eacab71e73eb` selesai dengan conclusion **success**. Perubahan setelah commit tersebut hanya memperbarui dokumentasi audit dan menambahkan satu statement SHOW INDEX read-only; run #730 bukan benchmark database dan tidak memvalidasi query plan pada data produksi.


## Audit sinkronisasi schema, upgrade SQL, dan migration — 12 Desember 2026

Pemeriksaan repository dilakukan pada branch `audit/database-query-plan-indexes-2026-12-12` dan mencakup 19 file SQL di `docs/`, schema dasar, konfigurasi migration CI4, serta direktori migration aplikasi.

### Hasil konsistensi indeks Phase 5P

Ketiga definisi yang relevan konsisten:

- `docs/CBT-HERO_SCHEMA_v1.0.sql` mendefinisikan indeks pada tabel `attempt` saat pembuatan tabel:
  `idx_attempt_root_status_membership(root_jadwal_id, status, peserta_kegiatan_id)`.
- `docs/CBT-HERO_PHASE_5P_QUERY_PLAN_INDEX_UPGRADE_2026-12-10.sql` menambahkan indeks yang sama sebagai patch untuk database yang sudah terbentuk.
- Tidak ada definisi bernama sama dengan urutan kolom berbeda pada 19 SQL docs yang diperiksa.

Dengan demikian, schema dasar dan patch upgrade tidak saling bertentangan. Ketidakhadiran indeks di dump/local DB adalah drift antara baseline repository dan database yang sudah berjalan, bukan konflik definisi indeks.

### Keamanan dan batas patch Phase 5P

File Phase 5P menggunakan `ALTER TABLE ... ADD INDEX IF NOT EXISTS`, lalu menyediakan `SHOW INDEX` untuk verifikasi. Ini merupakan patch DDL terarah dan dapat dijalankan ulang pada target MariaDB yang mendukung sintaks tersebut. Tetap wajib backup sebelum penerapan karena operasi mengubah schema dan dapat membutuhkan metadata lock.

Patch hanya menambah satu secondary index. Patch tidak membuat data, mengubah baris, atau menghapus indeks lain. Audit ini tidak mengeksekusinya.

### Temuan migration CI4

Direktori `app/Database/Migrations/` pada branch audit hanya berisi `.gitkeep`; tidak ditemukan migration aplikasi yang merepresentasikan schema CBT-HERO saat ini atau indeks Phase 5P. Karena itu, pengelolaan perubahan schema operasional saat ini bergantung pada file SQL upgrade terdokumentasi, bukan migration CI4 yang dapat dilacak status penerapannya.

Ini bukan alasan untuk menjalankan seluruh upgrade SQL secara massal. Namun, untuk mencegah drift berulang, perubahan schema berikutnya perlu memiliki satu mekanisme pencatatan versi yang konsisten (migration CI4 atau registry upgrade SQL yang eksplisit), dengan baseline dan status penerapan yang dapat diverifikasi.

### Keputusan sinkronisasi

1. **PASS — konsistensi definisi Phase 5P:** baseline schema dan patch upgrade memakai nama serta urutan kolom yang sama.
2. **GAP — migration automation:** belum ada migration CI4 aplikasi untuk schema CBT-HERO; file SQL upgrade menjadi jalur perubahan schema yang terlihat di repository.
3. **GAP terkonfirmasi pada database lokal:** indeks Phase 5P belum ada pada dump dan hasil SHOW INDEX lokal sebelumnya.
4. **Tindakan DB ditahan:** tidak ada DDL/DML yang dijalankan. Penerapan Phase 5P tetap menunggu izin eksplisit dan backup yang diverifikasi.
5. **Kandidat indeks `(jadwal_id, peserta_kegiatan_id)` tetap DEFERRED:** tidak ditambahkan ke baseline atau patch karena belum ada pengukuran dengan data Attempt representatif.


### Temuan tambahan — baseline ERD/schema belum merepresentasikan database terkini

Pemeriksaan silang dokumen menemukan ketertinggalan yang lebih luas daripada satu indeks:

- `docs/CBT-HERO_DATABASE_ERD_FINAL.md` masih menyebut **49 tabel** dan bertanggal 25 September 2026.
- `docs/CBT-HERO_SCHEMA_v1.0.sql` berisi **53 statement CREATE TABLE** dan sudah memasukkan indeks Phase 5P.
- Dump database lokal yang diperiksa pada audit ini berisi **62 tabel**.

Angka tersebut berasal dari artefak dengan tanggal/cakupan berbeda; karena itu tidak boleh dianggap sebagai bukti bahwa sembilan tabel tertentu hilang atau berlebih tanpa rekonsiliasi nama tabel satu per satu. Namun, perbedaan jumlah yang besar membuktikan dokumen ERD dan schema v1.0 tidak dapat diperlakukan sebagai representasi tunggal yang mutakhir untuk database berjalan.

**Dampak:** operator/developer berisiko memakai baseline lama sebagai dasar instalasi baru atau mengira seluruh perubahan database sudah terwakili oleh schema v1.0. Ini perlu ditutup dengan rekonsiliasi tabel/kolom/index/FK terhadap dump terkini dan penetapan satu artefak schema baseline yang versioned.

**Status:** GAP dokumentasi/schema baseline terkonfirmasi; rekonsiliasi detail seluruh 62 tabel belum dilakukan pada tahap audit query plan ini. Tidak ada schema yang diubah.


## Rekonsiliasi lengkap dump vs schema v1.0 dan ERD — 12 Desember 2026

Sumber yang dibandingkan:
- dump Library `cbt_hero (3)(1).sql`, dibuat 10 Desember 2026, MariaDB 10.4.32;
- `docs/CBT-HERO_SCHEMA_v1.0.sql`;
- `docs/CBT-HERO_DATABASE_ERD_FINAL.md`;
- source `PsychologyInstrumentService`, `PsychologyPreparationService`, `PsychologyImportService`, `AttemptStartService`;
- `tests/database/MariaDbPsychologySchemaTest.php`.

### Ringkasan perbedaan terverifikasi

- Dump: 62 tabel; schema v1.0: 53 tabel; semua 53 tabel schema v1.0 ditemukan di dump.
- Sembilan tabel dump tidak didefinisikan dalam schema v1.0: `attempt_answer_mutations`, `psych_import_jobs`, `psych_import_staging_items`, `psych_instrument_version`, `psych_section`, `psych_version_dimension`, `psych_version_item`, `psych_version_item_dimension`, `psych_version_norm`.
- ERD domain map lama berisi 49 nama tabel; 13 tabel pada dump belum tercantum di map. Empat di antaranya sudah ada di schema v1.0 (`attempt_control_operations`, `jadwal_operations`, `jadwal_type_selection`, `participant_operations`), sembilan lainnya adalah tabel baru di atas.
- Lima kolom pada dump belum tercakup schema v1.0: `jadwal.psych_instrument_version_id`, `prepared_assignment.psych_instrument_version_id`, `prepared_assignment.psych_population_key_snapshot`, `psych_dimension_result.dimension_code_snapshot`, `psych_dimension_result.dimension_name_snapshot`.
- Tiga kolom tambahan (`score_adjustment_log.idempotency_key`, `payload_hash`, `result_snapshot_id`) tidak ada pada dump maupun schema v1.0, tetapi ditambahkan oleh upgrade Phase 9 dan digunakan `ManualOverrideService`.
- Ada 18 indeks non-FK yang ada pada dump tetapi tidak pada schema v1.0. Upgrade Phase 9 menambahkan unique index `uq_score_adjustment_idempotency_key`, sedangkan schema v1.0 memiliki indeks Phase 5P yang tidak terdapat pada dump. Candidate mencakup kedua upgrade.
- Dump memiliki 117 FK constraint; schema v1.0 mendefinisikan 97. Dua puluh FK yang belum tercakup berhubungan dengan Answer Mutation dan model versioned psychology.
- Tidak ditemukan definisi indeks dengan nama sama tetapi urutan kolom berbeda pada bagian yang dibandingkan.

### Dampak implementasi

Schema v1.0 tidak dapat digunakan sebagai satu-satunya baseline untuk instalasi baru yang menjalankan source saat ini. Tabel/kolom psikologi versioned dan Answer Mutation telah digunakan langsung oleh service dan integration test. Jika hanya schema v1.0 yang diimpor, beberapa alur tersebut akan gagal karena tabel/kolom tidak tersedia.

### Tindakan dokumentasi yang dilakukan

1. Peta domain pada `CBT-HERO_DATABASE_ERD_FINAL.md` diperbarui menjadi 62 tabel.
2. Addendum ERD mencatat tabel, kolom, indeks, FK, bukti source/test, dan batas keamanan dump.
3. DDL-only candidate dibuat di `CBT-HERO_SCHEMA_RECONCILED_CANDIDATE_2026-12-12.sql`. Tidak ada data dump atau seed AUTO_INCREMENT yang disalin. Indeks Phase 5P dan kolom/index Phase 9 manual-score idempotency ditambahkan ke candidate.
4. Schema v1.0 dan Dokumen Acuan Utama belum diganti secara diam-diam; candidate menunggu review sebelum ditetapkan sebagai baseline normatif.
5. Tidak ada DDL/DML yang diterapkan ke database lokal.

### Catatan koreksi hitung indeks

Rekonsiliasi berbasis nama/index key menunjukkan **18** indeks non-FK pada dump yang tidak ada pada schema v1.0, bukan 19. Schema v1.0 memiliki satu indeks tambahan `idx_attempt_root_status_membership` yang tidak terdapat pada dump. Total 19 perbedaan definisi indeks jika arah kedua sisi dihitung. Semua nama dan kolom key telah dibandingkan; tidak ditemukan benturan nama dengan definisi kolom berbeda.


### Tambahan audit seluruh upgrade SQL dan diagnosis CI

Seluruh upgrade SQL yang dipakai workflow MariaDB diperiksa terhadap dump. Mayoritas perubahan sudah tercermin pada dump: jadwal order, bank composition, Jadwal operations, Psychology versioning/dimension snapshot/population/import staging, Answer Sync mutation ledger + payload hash, participant operations, token `next_token`, attempt control operations, dan live scoring config.

Satu perubahan yang belum tercermin pada dump adalah `CBT-HERO_PHASE_9_MANUAL_SCORE_IDEMPOTENCY_UPGRADE.sql`:
- `score_adjustment_log.idempotency_key VARCHAR(128) NULL`
- `score_adjustment_log.payload_hash CHAR(64) NULL`
- `score_adjustment_log.result_snapshot_id BIGINT UNSIGNED NULL`
- unique index `uq_score_adjustment_idempotency_key(idempotency_key)`

Ini menjelaskan error pada pengujian candidate pertama: impor DDL berhasil, tetapi `ManualOverrideService` gagal pada jalur idempotensi koreksi nilai karena tiga kolom dan unique index Phase 9 belum dimasukkan ke candidate. Tidak ada bukti bahwa ini bug query baru; penyebab yang terlihat adalah schema candidate belum memasukkan satu upgrade yang dipakai source.

Candidate diperbarui dengan perubahan Phase 9 yang sama persis dan nullable seperti file upgrade. Pengujian MariaDB candidate akan dijalankan ulang pada commit berikutnya.


### Hasil validasi akhir schema candidate — GitHub Actions run 48943604899

Commit yang divalidasi: `d4dcf5b731fd6eaa43fc94ea2ad815b645311e79`.

Seluruh **6 job** pada run ini selesai dengan conclusion **success**:

| Job | Hasil |
|---|---|
| JavaScript syntax and browser E2E | PASS |
| PHP 8.2 — lint and PHPUnit | PASS |
| MariaDB 10.4 — reconciled schema candidate | PASS |
| PHP 8.3 — lint and PHPUnit | PASS |
| MariaDB 10.4 — Phase 9 idempotency migration | PASS |
| MariaDB 10.4 — Psychology integration database | PASS |

Pada job schema candidate, langkah import DDL-only candidate berhasil dan pengujian `MariaDbPsychologySchemaTest` terhadap MariaDB 10.4 juga berhasil. Dengan demikian, koreksi candidate yang memasukkan tiga kolom dan unique index Phase 9 menutup kegagalan integrasi sebelumnya.

**Keputusan validasi:** PASS untuk import schema candidate dan integrasi database yang dicakup test tersebut. Candidate sekarang terbukti kompatibel dengan jalur integration test Psychology yang dijalankan CI pada MariaDB 10.4. Hasil ini bukan benchmark beban, bukan bukti EXPLAIN dengan data produksi, dan bukan persetujuan otomatis untuk mengganti schema database lokal/production.

Run: https://github.com/Al-Faroz/cbt-hero/actions/runs/48943604899

Tidak ada DDL/DML yang dijalankan pada database lokal. PR #17 tetap Draft/open dan belum di-merge.


## Hasil benchmark Query Plan representatif — 12 Desember 2026

### Lingkungan dan fixture

- GitHub Actions, MariaDB 10.4.34 terisolasi, database disposable cbt_hero_reconciled_test.
- Fixture: 1.000 Jadwal, 30.000 Prepared Assignment, 30.000 Attempt, 10.000 target peserta, 10.000 official result pointer.
- Tujuh pola query dibandingkan: Attempt START, riwayat root, Preparation READY, Jadwal per kegiatan, child Jadwal berurutan, official result pointer, dan anti-join target Susulan.
- Candidate baseline berisi indeks usulan; fixture melepasnya sementara pada database disposable, menangkap plan sebelum, lalu menambahkannya kembali dan menangkap plan sesudah. Tidak ada perubahan pada DB lokal.

### Bukti EXPLAIN yang relevan

| Query | Sebelum indeks kandidat | Sesudah indeks kandidat | Interpretasi |
|---|---|---|---|
| Attempt START (jadwal_id + peserta_kegiatan_id) | fk_attempt_pk, ref, estimasi 3 rows | index_merge melibatkan idx_attempt_schedule_membership, estimasi 1 row | Planner memakai indeks kandidat dalam strategi gabungan dan estimasi kandidat turun |
| Susulan target anti-join | fk_attempt_pk, index_subquery | idx_attempt_schedule_membership, index_subquery, estimasi 1 row | Indeks komposit kandidat dipilih langsung untuk correlated lookup |
| Preparation READY | idx_assignment_jadwal_status | Sama | Indeks yang ada sudah sesuai |
| Jadwal per kegiatan | idx_jadwal_kegiatan_time | Sama | Indeks yang ada sudah sesuai |
| Jadwal child order | idx_jadwal_parent | Sama, masih ada filesort | Belum cukup bukti untuk indeks urutan child baru |
| Official pointer | uq_official_result | Sama | Unique lookup sesuai |

### Keputusan indeks

1. **DITERIMA untuk fresh-install candidate:** idx_attempt_schedule_membership(jadwal_id, peserta_kegiatan_id) karena dipakai optimizer untuk Attempt START (index_merge) dan Susulan anti-join (index_subquery).
2. **TIDAK ada indeks tambahan untuk Jadwal child order:** idx_jadwal_parent sudah dipakai, tetapi filesort tetap terjadi. Dataset ini tidak cukup untuk membenarkan indeks gabungan baru.
3. **Tidak mengubah indeks redundan yang terindikasi prefix.** Tidak ada DROP INDEX.
4. Candidate DDL kini memuat 62 tabel, 62 PK, 42 unique key, 128 secondary key, dan 117 FK.
5. Hasil ini adalah perbandingan rencana/estimasi MariaDB, bukan uji latency, throughput, concurrency, atau kapasitas produksi. Validasi final terhadap distribusi data riil tetap menjadi batas sebelum tuning produksi.

### Hasil CI lengkap

Run #48945767537 selesai dengan **6/6 job PASS**:

- MariaDB 10.4 reconciled schema candidate: PASS (termasuk benchmark fixture dan Psychology integration, 3 tests / 171 assertions).
- JavaScript syntax and browser E2E: PASS.
- PHP 8.2 lint and PHPUnit: PASS.
- MariaDB 10.4 Psychology integration database + real-backend Chromium E2E: PASS.
- PHP 8.3 lint and PHPUnit: PASS.
- MariaDB 10.4 Phase 9 idempotency migration: PASS.

**Status keseluruhan tahap 1–4:** benchmark Query Plan selesai; indeks dinilai dan diterapkan pada DDL candidate; rekonsiliasi dump/schema/ERD/upgrades terdokumentasi; candidate lolos import dan integrasi pada CI. Database lokal tidak diubah. PR #17 tetap Draft/open, belum di-merge.
