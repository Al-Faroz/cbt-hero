# Audit Rescore, Koreksi Manual, Official Result Pointer, dan Result Snapshot FINAL

Tanggal: 10 Desember 2026  
Branch: `feat/psychology-report-exports-spec`

## Temuan

1. **Proteksi FINAL hanya berada di Rescore dan ManualOverride.** Kedua service memeriksa `results_finalized_at` pada Jadwal utama/Susulan, tetapi `ResultSnapshotService::create()` sebagai pusat penulisan snapshot belum menolak snapshot provisional jika Jadwal utama sudah FINAL.
2. **Snapshot akademik belum memiliki guard status Attempt terpusat.** Guard konteks FINISHED sebelumnya hanya diterapkan pada Psychology.
3. **Pointer merupakan pointer snapshot resmi terbaru per peserta dan grup Jadwal.** Rescore dan koreksi manual membuat snapshot provisional baru dan mengarahkan pointer ke snapshot tersebut hanya jika Attempt yang ditulis sama atau lebih baru daripada Attempt yang saat ini ditunjuk. Koreksi Attempt lama tidak boleh menggantikan Attempt terbaru.
4. **Finalisasi Manager membuat snapshot FINAL untuk semua Attempt FINISHED** dalam grup root + Susulan dalam satu transaksi, lalu menandai Jadwal root dan Susulan FINAL. Laporan akademik dan psikologi membaca snapshot yang ditunjuk pointer; Rekap Nilai hanya memasukkan skor jika `is_final=1`.

## Perbaikan

- `ResultSnapshotService::create()` sekarang memvalidasi Attempt harus FINISHED untuk Academic maupun Psychology.
- Pembuatan snapshot provisional ditolak jika Jadwal utama sudah FINAL. Ini menjadi guard terpusat selain pemeriksaan pada Rescore dan ManualOverride.
- Validasi relasi membership dan root/Susulan Psychology tetap diterapkan.
- Tidak mengubah kebijakan pointer: snapshot dari Attempt lama tidak menggantikan pointer Attempt lebih baru; snapshot terbaru dari Attempt yang sama memperbarui pointer.
- Rescore dan koreksi manual tetap membuat snapshot provisional sebelum Finalisasi Manager. Setelah Finalisasi, keduanya ditolak; snapshot FINAL dan pointer resmi tidak dapat ditimpa melalui jalur tersebut.
- Koreksi manual menyimpan relasi `score_adjustment_log.result_snapshot_id` ke snapshot hasil koreksi untuk jejak audit.

## Alur yang dikonfirmasi

- **Rescore:** lock Jadwal root dan Susulan → tolak jika root FINAL → hitung ulang semua Attempt FINISHED → buat snapshot provisional → perbarui pointer sesuai urutan Attempt → commit.
- **Koreksi manual:** lock root dan Susulan terkait → tolak jika FINAL → validasi Attempt FINISHED dan batas skor → catat adjustment → buat snapshot provisional → simpan ID snapshot pada log → commit.
- **Finalisasi Manager:** lock root dan Susulan → tolak jika masih ada Attempt ACTIVE → hitung snapshot COMPLETE → buat snapshot FINAL untuk seluruh Attempt FINISHED → tandai root dan Susulan FINAL → commit.
- **Laporan:** membaca snapshot melalui official pointer. Status FINAL ditentukan dari `result_snapshot.is_final`; Rekap Nilai mengosongkan skor non-FINAL.

## Commit

- `eb15726` — guard terpusat snapshot: hanya Attempt FINISHED dan larang snapshot provisional setelah root FINAL.
- `92bd711` — dokumentasi audit Live Edit/Manager Finalization/Snapshot.
- `8bf7e5c` — urutan lock Jadwal Susulan pada Rescore.
- `d029309` — urutan lock Jadwal Susulan pada Finalisasi Manager.

## Status verifikasi

- Audit source Rescore, ManualOverride, ResultSnapshot, ResultFinalization, pointer, Hasil Ujian, Rekap Nilai, dan Psychology Result: selesai.
- Pemeriksaan perubahan source: selesai.
- PHP lint, PHPUnit, MySQL integration, uji idempotensi, multi-Attempt, race Rescore vs Finalisasi, koreksi manual vs Finalisasi, dan rekonsiliasi pointer terhadap snapshot FINAL: **belum dijalankan**.
- Ujicoba Menyeluruh tetap ditunda sampai implementasi seluruh cakupan CBT-HERO selesai.
