# Audit Konsistensi Live Edit, Refresh Attempt, dan Answer Sync

Tanggal: 10 Desember 2026  
Branch: `feat/psychology-report-exports-spec`

## Temuan dan perbaikan

1. **Renderer vs Answer Sync tidak konsisten.** Renderer dan bootstrap sudah membaca revisi aktif dari `soal.current_revision_no`, tetapi Answer Sync masih memvalidasi memakai `prepared_assignment_item.soal_revision_id` (baseline Preparation). Jawaban peserta setelah Live Edit dapat divalidasi memakai definisi lama.
   - Perbaikan: Answer Sync mengambil revisi aktif dari relasi soal yang sama dengan renderer.
   - Commit: `a8559d3`.

2. **Finalisasi Akademik masih memakai revisi baseline.** `AcademicScoringService::snapshot()` juga join ke `pai.soal_revision_id`. Akibatnya skor dapat dihitung ulang memakai kunci/bobot lama meskipun respons aktif sudah direcompute dengan revisi Live Edit terbaru.
   - Perbaikan: snapshot finalisasi memakai revisi aktif dari `soal.current_revision_no`.
   - Commit: `27cff3a`.

3. **REANSWER dapat kehilangan jawaban yang belum tersinkron.** Reset sebelumnya hanya membuat reset state untuk baris `attempt_response` yang sudah ada. Jika jawaban terakhir masih di antrean browser, tidak ada penanda server untuk menolak mutasi lama; client juga menghapus antrean secara langsung saat menerima perubahan REANSWER.
   - Perbaikan server: buat reset marker untuk setiap item terkait pada Attempt ACTIVE, termasuk yang belum memiliki response; marker memakai revisi server baru. Mutasi pra-reset ditolak dengan `REANSWER_REQUIRED`, termasuk ketika client sudah menerima pembaruan nomor revisi.
   - Commit: `fe41fb3`, `eac1c0d`.
   - Perbaikan client: antrean tidak dihapus diam-diam. Mutasi tetap dikirim, lalu penolakan `REANSWER_REQUIRED` diperlakukan terminal dan payload asli disimpan di `rejected_mutations` lokal untuk pemulihan/audit.
   - Commit: `b386ec0`.

4. **Media saat refresh.** Perubahan revisi tetap mengirim manifest media revisi terbaru; manifest hanya diterapkan ke cache peserta setelah perubahan item diterima. Assignment mapping tetap menjadi allowlist media.

## Kontrak setelah perbaikan

- Preparation menyimpan baseline item/revisi.
- Attempt aktif menampilkan revisi Live Edit terbaru.
- Answer Sync memvalidasi jawaban terhadap revisi yang sedang ditampilkan.
- Kebijakan PRESERVE mempertahankan jawaban dan antrean; validasi dilakukan terhadap definisi terbaru.
- Kebijakan REANSWER mengosongkan jawaban server dan lokal, tetapi mutasi pra-reset tidak dibuang diam-diam: server menolak dan client mengarsipkan payload lokalnya.
- Finalisasi Akademik menghitung snapshot memakai revisi aktif yang sama dengan runtime dan Answer Sync.
- Attempt FINISHED tetap terlindungi dari refresh assignment berdasarkan audit sebelumnya.

## Status verifikasi

- Pemeriksaan sumber dan konsistensi alur: selesai.
- PHP lint, JS syntax check, PHPUnit, DB integration, dua-tab/concurrency, browser refresh/offline replay: **belum dijalankan**.
- Ujicoba Menyeluruh tetap ditunda sampai implementasi seluruh cakupan CBT-HERO selesai.
