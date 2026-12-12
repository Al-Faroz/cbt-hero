# Audit Integritas Snapshot FINAL, Riwayat Versi, dan Official Pointer Root–Susulan

Tanggal: 10 Desember 2026  
Branch: `feat/psychology-report-exports-spec`

## Temuan

1. `snapshot_version` dibuat dengan pola `MAX(snapshot_version) + 1` setelah row Attempt dikunci `FOR UPDATE`. Skema juga memiliki unique key `(attempt_id, snapshot_version)`. Ini menjaga urutan versi dari jalur aplikasi yang memakai service pusat.
2. Snapshot utama, item snapshot, dan hasil dimensi Psikologi ditulis sebagai record baru. Jalur Rescore/koreksi tidak meng-update snapshot lama; pointer berpindah ke snapshot baru. Tidak ditemukan jalur aplikasi untuk mengedit isi snapshot historis.
3. Pointer disimpan per `(root_jadwal_id, peserta_kegiatan_id)`. Aturan yang berlaku: Attempt dengan ID terbesar di grup root–Susulan menjadi Attempt resmi; untuk Attempt yang sama, snapshot dengan versi terbaru menjadi target pointer.
4. Sebelum audit ini, finalisasi belum melakukan rekonsiliasi menyeluruh setelah membuat snapshot FINAL. Validasi pointer pra-finalisasi yang ada hanya khusus Psikologi dan belum memeriksa status FINAL, versi snapshot terbaru, maupun kelengkapan pointer seluruh peserta.
5. Validasi konteks pusat snapshot sebelumnya lebih ketat untuk Psikologi daripada Akademik. Relasi root–Susulan, membership, domain, dan versi instrumen perlu dijaga untuk kedua domain.

## Perbaikan

### 1. Guard konteks snapshot terpusat

`ResultSnapshotService::create()` sekarang memvalidasi untuk Akademik maupun Psikologi:

- Attempt benar-benar berstatus `FINISHED`.
- Root adalah Jadwal `MAIN` tanpa parent.
- Jadwal Attempt adalah root atau Susulan langsung dari root yang sama.
- Kegiatan Jadwal Attempt sama dengan root.
- Membership peserta cocok dengan peserta dan kegiatan Attempt.
- Domain Attempt sama dengan root.
- Untuk Psikologi, ID instrumen dan versi instrumen Susulan sama dengan root.
- Data identitas Jadwal/membership yang diterima service cocok dengan relasi database.

Pembuatan snapshot provisional tetap ditolak setelah root FINAL.

### 2. Rekonsiliasi sebelum transaksi finalisasi di-commit

Setelah snapshot FINAL dibuat untuk seluruh Attempt FINISHED dan root/Susulan ditandai FINAL, `ResultFinalizationService` kini menjalankan pemeriksaan integritas grup:

- Setiap pointer harus merujuk Attempt FINISHED dalam root yang benar.
- Membership, peserta, kegiatan, dan relasi Jadwal root/Susulan harus konsisten.
- Snapshot yang ditunjuk harus milik Attempt dan Jadwal yang benar.
- Snapshot yang ditunjuk harus `is_final=1`, `scoring_status=COMPLETE`, memiliki `final_score` dan `finalized_at` yang sama dengan waktu finalisasi root, serta `result_type` sesuai domain.
- Pointer harus menunjuk Attempt FINISHED terbaru untuk peserta tersebut.
- Pointer harus menunjuk versi snapshot terbaru dari Attempt tersebut.
- Setiap Attempt FINISHED harus memiliki snapshot versi terbaru yang FINAL/COMPLETE.
- Setiap peserta yang memiliki Attempt FINISHED terbaru harus memiliki official pointer yang menunjuk Attempt tersebut.

Jika salah satu pemeriksaan gagal, finalisasi melempar exception dan seluruh transaksi di-rollback. Tidak ada status FINAL parsial.

### 3. Riwayat versi snapshot

- Pembuatan versi tetap append-only: versi baru ditambahkan, bukan menimpa versi lama.
- Lock row Attempt melindungi penghitungan versi dari dua penulis bersamaan melalui service pusat.
- Unique key skema tetap menjadi lapisan perlindungan duplikasi versi.
- Koreksi Attempt lama tidak boleh menggeser pointer dari Attempt peserta yang lebih baru.

## File dan commit

- `app/Services/ResultSnapshotService.php` — validasi domain, membership, instrumen/versi, dan relasi root–Susulan untuk semua snapshot. Commit: `f726bc1`.
- `app/Services/ResultFinalizationService.php` — rekonsiliasi snapshot FINAL dan official pointer untuk seluruh grup root–Susulan sebelum commit. Commit: `9d41502`, diperketat pada `d47d1e3`.

## Status verifikasi

- Audit source snapshot, skema, pointer, finalisasi, Rescore, koreksi manual, dan pembacaan hasil Psikologi: selesai.
- Review perubahan source setelah commit: selesai.
- PHP lint, PHPUnit, MySQL integration, uji dua penulis snapshot bersamaan, multi-Attempt root/Susulan, pointer rusak/hilang, replay finalisasi, dan rollback ketika rekonsiliasi gagal: **belum dijalankan**.
- Ujicoba Menyeluruh tetap ditunda sampai seluruh implementasi CBT-HERO selesai.
