-- CBT-HERO — Database Query Plan Diagnostics (READ ONLY)
-- Target: MariaDB 10.4+
-- Jalankan pada database CBT-HERO yang sudah dibackup / DB uji representatif.
-- Semua statement di bawah hanya SHOW / EXPLAIN; tidak mengubah data/schema.
-- Ganti ID contoh dengan ID nyata yang tersedia.

SET @jadwal_id := 1;
SET @peserta_kegiatan_id := 1;
SET @peserta_id := 1;
SET @root_jadwal_id := 1;

-- 1) Cek indeks aktual pada tabel kritis.
SHOW INDEX FROM attempt;
-- Verifikasi gap indeks Phase 5P yang ditemukan pada database lokal.
SHOW INDEX FROM attempt WHERE Key_name = 'idx_attempt_root_status_membership';
SHOW INDEX FROM attempt_active_lock;
SHOW INDEX FROM jadwal_peserta_target;
SHOW INDEX FROM prepared_assignment;
SHOW INDEX FROM attempt_response;
SHOW INDEX FROM attempt_answer_mutations;
SHOW INDEX FROM official_result_pointer;
SHOW INDEX FROM result_snapshot;

-- 2) Attempt START: apakah peserta sudah memiliki Attempt pada Jadwal ini?
EXPLAIN FORMAT=JSON
SELECT id, status
FROM attempt
WHERE jadwal_id = @jadwal_id
  AND peserta_kegiatan_id = @peserta_kegiatan_id
ORDER BY id DESC
LIMIT 1;

-- 3) Riwayat Attempt MAIN/Susulan untuk satu peserta membership.
EXPLAIN FORMAT=JSON
SELECT id, attempt_no, status, peserta_kegiatan_id, root_jadwal_id
FROM attempt
WHERE root_jadwal_id = @root_jadwal_id
  AND peserta_kegiatan_id = @peserta_kegiatan_id
ORDER BY attempt_no DESC, id DESC;

-- 4) Active Attempt untuk satu peserta (dipakai pada START/Preparation).
EXPLAIN FORMAT=JSON
SELECT id
FROM attempt
WHERE peserta_id = @peserta_id
  AND status = 'ACTIVE'
LIMIT 1;

-- 5) Target Susulan yang belum mempunyai Attempt pada Jadwal target.
EXPLAIN FORMAT=JSON
SELECT t.peserta_kegiatan_id
FROM jadwal_peserta_target t
WHERE t.jadwal_id = @jadwal_id
  AND t.status = 'TARGETED'
  AND NOT EXISTS (
      SELECT 1
      FROM attempt own_attempt
      WHERE own_attempt.jadwal_id = t.jadwal_id
        AND own_attempt.peserta_kegiatan_id = t.peserta_kegiatan_id
  );

-- 6) Kandidat indeks untuk nomor 2 dan 5. Bandingkan plan sebelum/sesudah
-- hanya pada DB uji, bukan dengan menjalankan DDL pada database produksi:
-- CREATE INDEX idx_attempt_schedule_membership
-- ON attempt (jadwal_id, peserta_kegiatan_id);

-- Catat untuk setiap plan: server version, table rows, possible_keys, key,
-- key_len, rows, filtered, access_type, Extra, dan seluruh JSON output.
-- Jangan menambah/menghapus indeks hanya berdasarkan EXPLAIN tabel kosong.
