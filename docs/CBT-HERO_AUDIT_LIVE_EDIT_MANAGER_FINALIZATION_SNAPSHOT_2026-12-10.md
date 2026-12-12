# Audit Konsistensi Live Edit, Finalisasi Hasil Manager, dan Result Snapshot

Tanggal: 10 Desember 2026  
Branch: `feat/psychology-report-exports-spec`

## Temuan

1. **Scoring finalisasi memakai revisi global terbaru, bukan revisi yang dipakai Attempt.**
   `AcademicScoringService::snapshot()` sebelumnya membaca `soal.current_revision_no`. Sementara `refreshAssignments()` sengaja tidak mengubah assignment milik Attempt FINISHED. Hasilnya, Live Edit setelah peserta selesai tetapi sebelum Finalisasi Manager dapat mengubah kunci/bobot yang dipakai menghitung hasil historis, meskipun manifest assignment dan media Attempt tersebut dipertahankan.

2. **Live Edit dan Finalisasi Hasil Manager belum berserialisasi pada baris Jadwal.**
   Finalisasi Manager mengunci Jadwal utama dan seluruh Jadwal Susulan. Live Edit sebelumnya tidak mengambil lock tersebut, sehingga update revision pin/manifest dapat beririsan dengan pembuatan snapshot final.

3. **Assignment historis perlu tetap terlindungi meskipun `used_at` tidak konsisten.**
   Filter lama menganggap `used_at IS NULL` selalu berarti assignment belum pernah dipakai. Jika ada Attempt historis tetapi penanda tersebut kosong, assignment dapat ikut diperbarui.

## Perbaikan

- Live Edit sekarang mengunci Jadwal utama terkait secara berurutan, kemudian Jadwal Susulan, sama seperti urutan lock Finalisasi Hasil Manager.
- Setelah jadwal terkunci, Live Edit tetap mengunci Attempt ACTIVE terkait untuk serialisasi dengan Answer Sync dan Finalisasi Attempt.
- Live Edit memajukan `prepared_assignment_item.soal_revision_id` hanya untuk assignment yang belum pernah memiliki Attempt atau masih mempunyai Attempt ACTIVE.
- Assignment yang sudah memiliki Attempt FINISHED tidak diubah, termasuk ketika `used_at` kosong.
- `AcademicScoringService::snapshot()` kembali memakai `pai.soal_revision_id`, yaitu revisi yang dipin pada assignment peserta. ID revisi ini disimpan di `result_item_snapshot.payload_json.scoring_revision_id`.
- Result Snapshot tetap menjadi salinan immutable dari hasil final; perubahan revisi bank setelahnya tidak mengubah snapshot yang telah dibuat.
- Finalisasi Manager dan Live Edit kini terserialisasi melalui lock Jadwal utama/Susulan. Jika Finalisasi lebih dahulu, Live Edit menunggu dan assignment jadwal FINAL tidak diperbarui. Jika Live Edit lebih dahulu, Finalisasi menunggu dan snapshot memakai revision pin yang telah commit.

## Dampak koreksi sebelumnya

Perubahan terdahulu yang membuat `AcademicScoringService` selalu membaca revisi global terbaru (`27cff3a`) dibatalkan. Revisi aktif tetap digunakan oleh runtime dan Answer Sync untuk Attempt ACTIVE; finalisasi hasil membaca revision pin per assignment agar Attempt FINISHED tidak berubah secara retroaktif.

## Commit

- `b7673b4` — serialisasi Live Edit dengan lock Jadwal finalisasi dan pin revision assignment.
- `dc806b9` — scoring snapshot memakai revision pin assignment.
- `ba6c2fe` — assignment historis tetap terlindungi walau `used_at` kosong.
- `d029309` — urutan lock Jadwal Susulan distabilkan pada Finalisasi Hasil Manager.
- `8bf7e5c` — urutan lock Jadwal Susulan distabilkan pada Rescore.
- `2cdb510` — audit race sebelumnya (konteks lock Attempt/Answer Sync).

## Status verifikasi

- Audit alur Live Edit → Attempt → Finalisasi Manager → Result Snapshot: selesai.
- Pemeriksaan sumber setelah perubahan: selesai.
- PHP lint, PHPUnit, MySQL integration, transaction/concurrency/deadlock test, serta verifikasi snapshot terhadap fixture DB: **belum dijalankan**.
- Ujicoba Menyeluruh tetap ditunda sampai implementasi seluruh cakupan CBT-HERO selesai.
