# Audit Race Condition Live Edit vs Answer Sync vs Finalisasi Attempt

Tanggal: 10 Desember 2026  
Branch: `feat/psychology-report-exports-spec`

## Temuan

1. **Live Edit tidak mengunci Attempt aktif sebelum mengganti revisi.**
   Answer Sync dan Finalisasi sudah mengambil row lock pada Attempt melalui `AttemptOwnershipService::owned(..., true)`. Live Edit sebelumnya hanya mengunci Bank dan Soal, lalu baru menyentuh Attempt setelah revisi aktif diganti. Ini membuka interleaving ketika Finalisasi menyelesaikan Attempt sementara Live Edit masih membaca daftar Attempt ACTIVE dan kemudian memperbarui manifest/reset jawaban berdasarkan status lama.

2. **Finalisasi menerima nomor revisi sync client yang tertinggal.**
   Pemeriksaan sebelumnya hanya menolak `last_server_revision` yang lebih besar daripada nilai server. Client yang belum menerapkan Live Edit terbaru masih dapat memfinalisasi Attempt dengan nomor revisi lebih rendah.

## Perbaikan

- Live Edit sekarang mengambil row lock semua Attempt ACTIVE yang memuat soal tersebut, berurutan berdasarkan ID, sebelum membuat/mengaktifkan revisi baru dan sebelum memodifikasi respons.
- Pengambilan lock menggunakan locking read `FOR UPDATE` dengan kondisi status ACTIVE. Setelah menunggu transaksi lain, status yang diperiksa adalah status terbaru yang sudah commit.
- Answer Sync dan Finalisasi sudah menggunakan lock Attempt yang sama. Dengan demikian:
  - Jika Answer Sync lebih dahulu, Live Edit menunggu sampai sync selesai.
  - Jika Live Edit lebih dahulu, Answer Sync menunggu dan membaca revisi baru.
  - Jika Finalisasi lebih dahulu, Live Edit menunggu lalu tidak lagi memasukkan Attempt FINISHED.
  - Jika Live Edit lebih dahulu, Finalisasi menunggu lalu menghitung snapshot dari revisi baru.
- Finalisasi sekarang mensyaratkan `last_server_revision` sama persis dengan `attempt.server_sync_revision`. Revisi client yang tertinggal ditolak dengan `SYNC_REVISION_STALE`; revisi client yang lebih tinggi tetap ditolak dengan `SYNC_REVISION_AHEAD`.

## Commit

- `f2bdbcd` — lock Attempt aktif sebelum Live Edit.
- `516aaa1` — gunakan locking read stabil untuk memilih Attempt aktif.
- `8e3d2c0` — Finalisasi wajib memakai server sync revision terbaru.

## Status verifikasi

- Audit urutan transaksi dan lock: selesai.
- Pemeriksaan sumber setelah perubahan: selesai.
- PHP lint, PHPUnit, MySQL integration, deadlock/concurrency stress test, browser dua-tab/offline queue: **belum dijalankan**.
- Ujicoba Menyeluruh tetap ditunda sampai seluruh implementasi CBT-HERO selesai.
