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
