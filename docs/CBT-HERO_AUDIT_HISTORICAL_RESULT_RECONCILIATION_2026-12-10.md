# Audit Data Historis Snapshot dan Official Pointer

Tanggal: 10 Desember 2026  
Branch: `feat/psychology-report-exports-spec`

## Hasil audit source dan skema

1. `result_snapshot` memiliki unique key `(attempt_id, snapshot_version)`; item snapshot memiliki unique key `(result_snapshot_id, prepared_assignment_item_id)`. Foreign key menggunakan RESTRICT untuk Attempt/Jadwal dan CASCADE hanya dari snapshot ke item snapshot.
2. `official_result_pointer` memiliki unique key `(root_jadwal_id, peserta_kegiatan_id)` serta foreign key ke root Jadwal, membership, Attempt, dan snapshot. Foreign key menjaga keberadaan referensi, tetapi tidak menjamin snapshot yang ditunjuk cocok dengan Attempt, merupakan versi terbaru, atau berstatus FINAL.
3. Riwayat versi lama bersifat append-only pada jalur service, tetapi skema tidak mencegah perubahan langsung oleh SQL/manual operator. Karena itu integritas isi historis tidak dapat disimpulkan hanya dari foreign key.
4. Finalisasi sekarang memvalidasi integritas grup sebelum commit. Validasi tersebut mencegah data bermasalah baru disahkan melalui jalur finalisasi aplikasi, tetapi tidak memperbaiki data FINAL yang sudah ada sebelum patch.
5. Data aktual database lokal/produksi tidak tersedia pada sesi audit ini. Tidak boleh menyimpulkan bahwa ada atau tidak ada baris historis yang rusak tanpa menjalankan diagnostic SQL pada database target.

## Gap yang ditutup

Dibuat skrip diagnostic read-only:

`docs/CBT-HERO_RESULT_HISTORICAL_RECONCILIATION_READONLY_2026-12-10.sql`

Lima kelompok pemeriksaan:
- Snapshot versi terbaru setiap Attempt FINISHED pada root FINAL: FINAL/COMPLETE, final score terisi, Jadwal/domain benar, timestamp sama dengan finalisasi root.
- Pointer yang tidak menunjuk Attempt FINISHED terbaru dan snapshot versi terbaru.
- Attempt FINISHED pada grup FINAL yang belum memiliki pointer.
- Riwayat versi yang tidak berurutan, duplikat, atau memiliki lebih dari satu snapshot FINAL / snapshot FINAL tidak lengkap.
- Ketidaksesuaian konteks root–Susulan, membership, domain, dan versi instrumen Psikologi.

Skrip hanya menjalankan SELECT. Tidak ada UPDATE/INSERT/DELETE/ALTER dan tidak melakukan auto-repair.

## Kebijakan pemulihan data

Jangan otomatis:
- Mengubah snapshot provisional menjadi FINAL.
- Menyalin flag FINAL dari snapshot lain.
- Mengarahkan pointer ke snapshot hanya karena versinya paling tinggi.
- Menghapus atau menimpa versi snapshot historis.

Jika diagnostic menemukan masalah:
1. Simpan hasil seluruh result set sebagai bukti awal.
2. Periksa Attempt, payload snapshot, item snapshot, riwayat koreksi, audit finalisasi, dan relasi root/Susulan.
3. Jika pointer salah tetapi snapshot FINAL valid tersedia, susun koreksi pointer terkontrol dalam transaksi dengan backup dan audit trail.
4. Jika snapshot FINAL hilang/tidak valid, lakukan perhitungan ulang terotorisasi berdasarkan Attempt dan assignment historis yang benar. Jangan merekonstruksi FINAL dari snapshot provisional tanpa validasi scoring.
5. Jalankan diagnostic yang sama setelah pemulihan dan pastikan seluruh anomali yang ditargetkan telah terselesaikan.

## Status

- Source dan skema ditinjau: selesai.
- Diagnostic SQL read-only ditambahkan: selesai.
- Audit data aktual: **belum dapat dilakukan karena dump/database target belum tersedia pada sesi ini**.
- SQL belum dieksekusi terhadap MySQL/MariaDB; belum ada klaim hasil PASS.
- Tidak ada data historis yang diubah.
