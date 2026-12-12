# CBT-HERO — Audit Integrasi Media Live Edit Akademik

Tanggal: 10 Desember 2026  
Branch: `feat/psychology-report-exports-spec`

## Gap ditemukan

Runtime Akademik memakai revisi aktif terbaru setelah Live Edit, sedangkan pemeriksaan media Attempt sebelumnya hanya mengumpulkan referensi dari revisi baseline yang tersimpan pada `prepared_assignment_item.soal_revision_id`.

Dampaknya:
- Media yang baru ditambahkan pada revisi Live Edit dapat muncul pada konten butir, tetapi ditolak endpoint media karena belum dianggap sebagai referensi yang sah.
- Manifest perubahan butir Live Edit membentuk URL dari `external_url` mentah, melewati kebijakan URL kanonis yang diterapkan pada bootstrap utama.
- Manifest perubahan tidak memastikan asset tersebut masih terdaftar pada `prepared_assignment_media` milik Attempt.

## Perbaikan

1. Referensi media sah untuk Attempt sekarang mencakup revisi baseline dan revisi Akademik aktif yang sedang dipakai runtime.
2. Manifest perubahan Live Edit hanya mengambil asset yang terdaftar pada `prepared_assignment_media` milik Attempt.
3. URL Live Edit mengikuti kebijakan yang sama:
   - LOCAL hanya IMAGE dan memakai endpoint media Attempt.
   - EXTERNAL hanya AUDIO/VIDEO provider GDRIVE dengan external ID tervalidasi; URL preview dibentuk ulang.
   - Asset nonaktif atau konfigurasi tak dikenal tidak dikirim.
4. Pemeriksaan manifest utama tetap gagal tertutup bila mapping revisi tidak lengkap atau asset tidak aktif.

## Catatan

- Refresh mapping media oleh `QuestionLiveEditService::refreshAssignments()` sudah menambahkan media revisi baru ke setiap assignment yang belum final; mekanisme tersebut dipertahankan.
- Pengujian PHP lint, PHPUnit, fixture database, dan browser belum dijalankan.
