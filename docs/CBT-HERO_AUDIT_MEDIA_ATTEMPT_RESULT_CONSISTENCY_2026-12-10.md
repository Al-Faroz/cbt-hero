# CBT-HERO — Audit Konsistensi Manifest Media Assignment, Attempt, dan Hasil

Tanggal: 10 Desember 2026
Branch: `feat/psychology-report-exports-spec`

## Alur yang diverifikasi

1. Preparation Akademik dan Psikologi membangun `prepared_assignment_media` dari revisi yang dipin pada `prepared_assignment_item`.
2. START mengikat Attempt ke satu `prepared_assignment_id` dan menandai assignment terpakai.
3. Bootstrap Attempt menyusun manifest dari media yang direferensikan revisi assignment (serta revisi Akademik terkini untuk mekanisme live edit), lalu membatasi hasilnya pada mapping assignment.
4. Endpoint media memeriksa kepemilikan Attempt, status ACTIVE, referensi revisi, mapping assignment, dan status asset.
5. Finalisasi menyimpan snapshot skor/item/dimensi dan official pointer. Snapshot hasil tidak menyimpan salinan manifest media; hasil laporan saat ini tidak bergantung pada pemuatan ulang media.

## Gap ditemukan

`QuestionLiveEditService::refreshAssignments()` sebelumnya memperbarui item dan menambahkan media ke semua assignment pada Jadwal yang belum difinalisasi. Filter itu juga mencakup assignment yang sudah dipakai oleh Attempt FINISHED tetapi hasil Jadwal belum difinalisasi. Perubahan soal setelah Attempt selesai dapat mengubah mapping media assignment historis tersebut.

## Perbaikan

Query refresh sekarang hanya memilih:
- assignment yang belum pernah dipakai (`used_at IS NULL`); atau
- assignment yang masih mempunyai Attempt berstatus `ACTIVE`.

Assignment yang sudah dipakai dan Attempt-nya FINISHED/SUPERSEDED tidak lagi disentuh oleh live edit. Assignment aktif tetap dapat menerima perubahan live edit, dan assignment belum dipakai tetap disegarkan sebelum START.

## Batas dan catatan

- Snapshot hasil tetap merupakan snapshot scoring; tidak ada kebutuhan laporan saat ini yang memuat ulang media soal.
- Manifest media tidak disalin ke tabel snapshot hasil. Jika kelak diperlukan bukti visual/audio persis seperti yang dilihat peserta untuk audit sengketa, diperlukan keputusan produk dan desain snapshot media tersendiri.
- Manifest bootstrap Akademik dapat memuat media baseline dan revisi aktif untuk mendukung live edit; assignment mapping tetap menjadi allowlist.
- Belum menjalankan lint/runtime/DB/concurrency/browser test. Ujicoba menyeluruh tetap ditunda sesuai urutan pengerjaan.
