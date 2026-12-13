# Rekonsiliasi Laporan dan Ekspor Psikologi

**Baseline:** Master Dokumen CBT-HERO v1.6 dan `main` setelah Batch 5O Authoring Wizard serta Poster Panduan A4.  
**Branch:** `feat/psychology-report-exports-mainline`  
**Status:** audit dan implementasi berjalan; belum dinyatakan PASS.

## Batas integrasi

Pekerjaan laporan tidak boleh mengubah:
- kontrak Answer Sync dan scoring Batch 5J;
- finalisasi Attempt;
- snapshot hasil FINAL;
- official result pointer;
- relasi Attempt utama dan Susulan;
- audit koreksi/rescore/manual score;
- akses peserta (hasil Psikologi tetap tidak ditampilkan kepada peserta).

## Temuan awal pada main

1. `ResultSnapshotService::create()` saat ini mengubah `official_result_pointer` untuk snapshot provisional (`final=false`). Ini bertentangan dengan arti pointer sebagai hasil resmi.
2. `PsychologyResultService::index()`, `exportCsv()`, dan `detail()` membaca pointer tanpa mewajibkan `result_snapshot.is_final=1` dan `finalized_at IS NOT NULL`. Snapshot provisional berisiko tampil/terekspor sebagai hasil resmi.
3. Ekspor yang tersedia baru CSV. XLSX, laporan kelompok siap cetak/PDF, dan laporan individual siap cetak/PDF belum tersedia.
4. Daftar hasil dan antrean koreksi belum memiliki pagination yang eksplisit.
5. Belum ada acceptance MariaDB khusus untuk official pointer, final snapshot, root/Susulan, version mismatch, dan ekspor.

## Sumber data resmi

- Hanya snapshot FINAL dengan `is_final=1`, `finalized_at IS NOT NULL`, `scoring_status=COMPLETE`, dan `final_score IS NOT NULL` yang boleh tampil sebagai hasil resmi atau masuk ekspor.
- Snapshot provisional tetap disimpan untuk audit/rescore, tetapi tidak boleh mengganti `official_result_pointer`.
- Pointer diperbarui hanya saat snapshot FINAL dibuat. Untuk peserta yang sama, Attempt terbaru pada root/Susulan menang; rescore Attempt lama tidak boleh menggantikan hasil Susulan yang lebih baru.
- Semua Attempt pada root dan Susulan harus memakai versi instrumen yang sama. Jika ada mismatch, agregasi/ekspor ditolak atau mismatch dikeluarkan dengan status eksplisit; jangan mencampur versi.
- Statistik deskriptif, skor normalisasi, kategori, dan interpretasi hanya berasal dari snapshot/dimensi yang tersedia. Sistem tidak mengarang norma atau diagnosis.

## Output yang harus tersedia

1. Ringkasan kelompok: jumlah hasil FINAL, skor mentah, skor normalisasi, statistik deskriptif per dimensi, status norma, kategori/interpretasi hanya jika tersedia.
2. Daftar peserta dengan pagination dan batas akses berdasarkan permission.
3. Ekspor CSV yang aman dari formula injection.
4. Ekspor XLSX valid dengan tipe numerik untuk skor dan teks untuk identitas/label.
5. Laporan kelompok siap cetak dan dapat disimpan sebagai PDF melalui dialog print browser.
6. Laporan individual siap cetak/PDF berdasarkan snapshot FINAL resmi.
7. Audit akses ekspor/cetak dan konsistensi identitas instrumen/versi.

## Permission

- Operator: boleh melihat ringkasan agregat sesuai `psychology.results.view`; tidak menerima skor individual atau detail jawaban.
- Admin: dapat melihat detail, koreksi, audit, ekspor, dan laporan individual sesuai permission khusus.
- Peserta: tidak memiliki route hasil Psikologi.
- Semua route ekspor/cetak wajib memakai `psychology.results.export`; detail respons tetap memakai `psychology.responses.view`.

## Acceptance sebelum merge

- Fixture Attempt FINISHED dengan snapshot provisional: tidak muncul pada daftar hasil resmi, detail, atau ekspor; tidak membuat/mengubah official pointer.
- Fixture root + Susulan: finalisasi memilih Attempt terbaru, tidak menghitung peserta dua kali, dan rescore Attempt lama tidak mengganti pointer.
- Fixture version mismatch: tidak digabung ke statistik dan ekspor diblokir.
- Snapshot FINAL hanya berasal dari scoring COMPLETE dan skor final non-null.
- CSV/XLSX hanya berisi snapshot FINAL; formula injection aman; workbook XLSX dapat dibuka/diurai.
- Laporan kelompok dan individual siap cetak; print layout A4 terbaca dan tidak mengubah nilai sumber.
- Permission matrix Admin/Operator dan larangan akses peserta.
- Pagination dan query plan diuji pada MariaDB 10.4.
- Tidak ada perubahan skema/data database produksi.

## Urutan kerja

1. Perbaiki semantik official pointer dan final-only query.
2. Tambahkan fixture MariaDB untuk final/provisional/root/Susulan/version mismatch.
3. Tambahkan XLSX dan laporan kelompok/individual siap cetak.
4. Tambahkan pagination, permission acceptance, dan query-plan checks.
5. Jalankan seluruh quality gate PHP 8.2/8.3 dan MariaDB 10.4.
6. Merge satu PR linear setelah PASS.
