# CBT-HERO — Audit Siklus Attempt Pengganti dan Susulan Berulang

Tanggal: 2026-12-01  
Branch: `feat/batch-5h-psychology-authoring`  
Status: audit statis; bukan PASS pengujian database atau end-to-end.

## Ruang lingkup

Audit menelusuri:
- `SusulanService::candidates/create/update/validateTargets/latestAttempts/pendingTargets`
- `PreparationService::invalidSusulanTargets/targets/assignmentStates`
- `AttemptStartService::start`
- `ResultFinalizationService::finalize`
- `ResultSnapshotService::create`

## Alur replacement berantai yang terkonfirmasi

1. Kandidat Susulan mengambil Attempt terakhir peserta pada grup root dan hanya menawarkan replacement jika status terakhir `FINISHED`.
2. Pembuatan/perubahan target Susulan mengunci baris peserta dan membership, lalu memvalidasi ulang bahwa replacement menunjuk Attempt `FINISHED` terbaru milik peserta yang sama dalam grup root tersebut.
3. Peserta hanya dapat mempunyai satu target Susulan tertunda yang belum memiliki Attempt.
4. Preparation memeriksa ulang target sebelum membuat assignment. Target replacement menjadi tidak valid bila Attempt yang ditunjuk bukan lagi Attempt `FINISHED` terbaru.
5. START mengunci peserta, root, jadwal, dan membership; memvalidasi ulang target dan Preparation; lalu memeriksa histori Attempt root untuk memastikan replacement masih menunjuk Attempt FINISHED terbaru.
6. START membuat Attempt baru dan mengubah Attempt yang digantikan dari `FINISHED` menjadi `SUPERSEDED` dalam transaksi yang sama.
7. Nomor Attempt berikutnya dihitung dari nomor tertinggi dalam histori root peserta. Pemilihan latest Attempt pada layanan Susulan memakai ID Attempt terbaru; START mengurutkan berdasarkan nomor Attempt lalu ID sebagai tie-breaker. Karena nomor baru dihitung dari histori yang sama dan ID bertambah saat insert, keduanya sejalan pada alur normal.
8. Finalisasi root hanya mengambil Attempt berstatus `FINISHED`. Attempt yang sudah `SUPERSEDED` tidak dibuatkan snapshot final kedua kalinya.

## Hasil audit

- Tidak ditemukan jalur normal yang mengizinkan dua replacement tertunda untuk peserta/membership yang sama.
- Tidak ditemukan jalur normal yang mengizinkan replacement atas Attempt lama jika sudah ada Attempt lebih baru.
- Validasi dilakukan kembali saat START, sehingga perubahan histori setelah Preparation tidak otomatis lolos.
- Perubahan status Attempt lama dan pembuatan Attempt pengganti berada dalam transaksi START yang sama.
- Siklus berulang dapat berjalan: Attempt utama FINISHED → Susulan replacement FINISHED → Susulan berikutnya replacement atas Attempt Susulan terakhir FINISHED.
- Finalisasi root mengecualikan Attempt berstatus SUPERSEDED.

## Batas dan hal yang belum diuji

Audit ini belum membuktikan perilaku di bawah konkurensi database sesungguhnya. Pengujian yang masih diperlukan pada tahap Ujicoba Menyeluruh:
- Dua permintaan create Susulan bersamaan untuk peserta yang sama.
- Dua permintaan START bersamaan pada target replacement yang sama.
- Replacement berantai lebih dari dua generasi.
- Rollback ketika insert Attempt, active lock, atau update status superseded gagal.
- Kesesuaian unique key dan foreign key pada skema database bersih.
- Uji bahwa hasil resmi setelah replacement menunjuk snapshot Attempt generasi terbaru.

Tidak ada perubahan kode pada audit ini karena tidak ditemukan cacat terkonfirmasi yang membenarkan perubahan perilaku.
