# CBT-HERO — Audit Integritas Manifest dan Akses Media Attempt

Tanggal: 10 Desember 2026  
Branch: `feat/psychology-report-exports-spec`

## Hasil audit

### Gap yang ditemukan dan diperbaiki

1. **Manifest hanya mengikuti tabel mapping Preparation.** Data mapping yang tertinggal atau dimanipulasi dapat mengekspos media yang tidak direferensikan butir Attempt.
   - Bootstrap sekarang membentuk himpunan referensi dari revisi yang benar-benar terpasang pada `prepared_assignment_item`.
   - Referensi Akademik diambil dari `soal_revision_media`; referensi Psikologi dari `psych_item_revision_media`. Kedua relasi mencakup media pada konten soal dan opsi karena relasi media disimpan per revisi.
   - Hanya irisan media yang benar-benar direferensikan dan tercatat pada `prepared_assignment_media` yang masuk manifest.
   - Jika referensi revisi tidak mempunyai mapping Preparation, bootstrap gagal tertutup dengan `MEDIA_MANIFEST_INCOMPLETE`.

2. **URL eksternal berasal langsung dari kolom database.**
   - Bootstrap tidak lagi mengirim `external_url` mentah.
   - Media lokal hanya menerima `LOCAL + IMAGE` dan URL endpoint Attempt.
   - Media eksternal hanya menerima `EXTERNAL + GDRIVE + AUDIO/VIDEO` dengan `external_id` yang tervalidasi, lalu URL preview Google Drive dibentuk ulang secara kanonis.
   - Media nonaktif atau konfigurasi provider/storage yang tidak sesuai menyebabkan bootstrap gagal tertutup.

3. **Endpoint media per Attempt.**
   - Tetap memverifikasi kepemilikan Attempt oleh peserta, status Attempt ACTIVE, status asset ACTIVE, dan keberadaan media dalam mapping assignment.
   - Ditambah pemeriksaan bahwa media memang direferensikan oleh revisi yang terpasang pada assignment tersebut. ID media dari assignment lain atau ID acak menghasilkan 404.

## Batas audit

- Pemeriksaan otorisasi dilakukan pada level sesi peserta + kepemilikan Attempt + assignment; endpoint media tidak menerima client UUID/generation karena media dapat dibutuhkan saat pemulihan setelah jeda. Validasi client generation tetap wajib pada bootstrap dan operasi sinkronisasi.
- Rendering HTML konten soal tetap harus diaudit terpisah untuk sanitasi HTML dan atribut URL; pengamanan manifest ini tidak menggantikan sanitasi konten.
- Alur media pada revisi live-edit Akademik perlu pemeriksaan lanjutan tersendiri karena revisi berjalan dapat berbeda dari revisi baseline Preparation.

## Verifikasi

- Perubahan kode dan dokumentasi tersimpan pada branch audit.
- PHP lint, PHPUnit, pemeriksaan fixture DB, dan pengujian browser belum dijalankan. Tidak ada klaim PASS untuk pengujian tersebut.
