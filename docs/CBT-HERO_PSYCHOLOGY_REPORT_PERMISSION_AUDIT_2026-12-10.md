# CBT-HERO — Audit Permission Hasil Psikologi

Tanggal: 10 Desember 2026
Branch: `feat/psychology-report-exports-spec`
Status: SOURCE AUDIT / ROLE POLICY NEEDS CONFIRMATION

## Temuan source

| Kapabilitas | ADMIN | OPERATOR saat ini |
|---|---:|---:|
| Melihat ringkasan hasil (`PSYCHOLOGY_RESULTS_VIEW`) | Ya | Ya |
| Melihat identitas, respons, dan detail individual (`PSYCHOLOGY_RESPONSES_VIEW`) | Ya | Tidak |
| Koreksi/scoring manual (`PSYCHOLOGY_SCORING`) | Ya | Tidak |
| Export CSV/XLSX/PDF (`PSYCHOLOGY_EXPORT`) | Ya | Tidak |
| Finalisasi hasil (`PSYCHOLOGY_FINALIZE`) | Ya | Tidak |
| Riwayat audit (`PSYCHOLOGY_AUDIT_VIEW`) | Ya | Tidak |

ADMIN memperoleh wildcard semua permission. OPERATOR hanya mendapat `PSYCHOLOGY_RESULTS_VIEW` dari kelompok permission Psikologi.

## Guard yang diverifikasi

- Route daftar hasil memakai `PSYCHOLOGY_RESULTS_VIEW`.
- Service `index()` hanya mengembalikan baris peserta dan snapshot ID bila actor memiliki `PSYCHOLOGY_RESPONSES_VIEW`; tanpa izin itu hanya agregat anonim yang dikembalikan.
- Detail individual memakai route `PSYCHOLOGY_RESPONSES_VIEW`.
- CSV/XLSX memerlukan route `PSYCHOLOGY_EXPORT` dan pemeriksaan kedua di controller untuk `PSYCHOLOGY_RESPONSES_VIEW`.
- PDF Jadwal memakai `PSYCHOLOGY_EXPORT`; daftar identitas individual tetap disembunyikan bila actor tidak memiliki `PSYCHOLOGY_RESPONSES_VIEW`.
- PDF individual memerlukan kedua permission di route dan controller.
- Koreksi, finalisasi, dan audit memiliki route permission terpisah.

## Gap kebijakan

Master Dokumen Utama v1.6 menetapkan dua role manager ADMIN/OPERATOR dan menampilkan Hasil Psikologis sebagai menu, tetapi tidak menetapkan matriks permission khusus Psikologi. Karena itu source saat ini secara efektif menjadikan semua akses individual, koreksi, export, finalisasi, dan audit Psikologi sebagai ADMIN-only, sementara OPERATOR hanya dapat melihat agregat.

Tidak ada perubahan role permission yang dilakukan pada audit ini. Memperluas hak OPERATOR tanpa keputusan eksplisit berisiko membuka data psikologis individual atau mengubah hasil resmi. Keputusan role matrix harus ditetapkan pada dokumen acuan sebelum perubahan permission.

## Status

- Tidak ditemukan bypass permission pada jalur daftar/detail/export/PDF yang diperiksa.
- Role matrix source-level teridentifikasi, tetapi kesesuaiannya dengan kebijakan operasional belum dapat dinyatakan PASS karena Master belum mengaturnya.
- Tidak ada database yang diubah.