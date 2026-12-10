# Audit Data Historis Snapshot dan Official Pointer

Tanggal: 10 Desember 2026  
Branch: `feat/psychology-report-exports-spec`

## Hasil audit source dan skema

1. `result_snapshot` memiliki unique key `(attempt_id, snapshot_version)`; item snapshot memiliki unique key `(result_snapshot_id, prepared_assignment_item_id)`. Foreign key menggunakan RESTRICT untuk Attempt/Jadwal dan CASCADE hanya dari snapshot ke item snapshot.
2. `official_result_pointer` memiliki unique key `(root_jadwal_id, peserta_kegiatan_id)` serta foreign key ke root Jadwal, membership, Attempt, dan snapshot. Foreign key menjaga keberadaan referensi, tetapi tidak menjamin snapshot yang ditunjuk cocok dengan Attempt, merupakan versi terbaru, atau berstatus FINAL.
3. Riwayat versi lama bersifat append-only pada jalur service, tetapi skema tidak mencegah perubahan langsung oleh SQL/manual operator. Karena itu integritas isi historis tidak dapat disimpulkan hanya dari foreign key.
4. Finalisasi sekarang memvalidasi integritas grup sebelum commit. Validasi tersebut mencegah data bermasalah baru disahkan melalui jalur finalisasi aplikasi, tetapi tidak memperbaiki data FINAL yang sudah ada sebelum patch.

## Pemeriksaan dump database lokal terbaru

File yang diperiksa: `cbt_hero (3).sql`  
Header dump: phpMyAdmin 5.2.1, MariaDB 10.4.32, dibuat 10 Desember 2026 pukul 07.58.

Tabel yang diperlukan tersedia pada schema dump, termasuk `attempt`, `result_snapshot`, `result_item_snapshot`, dan `official_result_pointer`. Namun dump ini **tidak memuat baris data** untuk tabel:
- `attempt`
- `attempt_response`
- `attempt_answer_mutations`
- `result_snapshot`
- `result_item_snapshot`
- `official_result_pointer`

Konteks data yang tersedia:
- 2 baris Jadwal; keduanya bertipe MAIN dan terhubung ke Kegiatan ID 1.
- 62 baris membership peserta-kegiatan.
- 31 prepared assignment dan 232 prepared assignment item.
- 1 instrumen Psikologi dan 1 versi instrumen; keduanya masih DRAFT. Kegiatan Psikologi belum memiliki Jadwal pada dump ini.

**Kesimpulan data historis:** belum ada Attempt, snapshot, maupun official pointer yang dapat direkonsiliasi dari dump ini. Ini bukan bukti bahwa mekanisme snapshot/pointer lulus; cakupan data historisnya memang kosong. Karena itu lima diagnostic menghasilkan tidak ada objek target untuk diuji, dan tidak ada perbaikan data historis yang dapat/ perlu dilakukan dari dump ini.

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
- Dump lokal terbaru diperiksa: selesai; data Attempt/snapshot/pointer kosong.
- Audit integritas hasil historis aktual: **belum dapat disimpulkan karena dump tidak berisi data Attempt/snapshot/pointer**.
- SQL diagnostic belum dieksekusi pada server MariaDB; tidak ada klaim PASS.
- Tidak ada data historis yang diubah.
