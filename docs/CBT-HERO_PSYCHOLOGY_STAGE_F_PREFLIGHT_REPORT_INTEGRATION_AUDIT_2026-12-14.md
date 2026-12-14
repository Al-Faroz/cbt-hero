# Tahap F — Preflight, Hasil/Laporan, dan Audit Integrasi

Tanggal: 14 Desember 2026
Acuan utama: `docs/CBT-HERO_DOKUMEN_ACUAN_UTAMA.md` v1.6
Acuan turunan: `docs/CBT-HERO_PSYCHOLOGY_AUTHORING_REDESIGN_SPEC.md`
Baseline: `main` setelah PR #39 / Stage E merge
Branch: `feat/psychology-stage-f-preflight-report-integration`

## Cakupan normatif

Tahap F mengikuti Master v1.6 §39.3–39.5 dan Authoring Redesign Spec §4.8, §8–10:
- Preflight wajib memeriksa normalized item contract yang sama dengan Manual Editor dan DOCX Import.
- Publication hanya untuk versi DRAFT/unlocked yang lolos preflight.
- Result/report hanya bersumber dari official result pointer dan Attempt FINISHED.
- Laporan dapat memuat identitas, versi instrumen, skor dimensi, normalisasi, kategori, interpretasi, profil, detail respons sesuai izin, Excel, PDF/print, dan laporan individu.
- Norma hanya memakai population key yang cocok; aplikasi tidak mengarang norma/diagnosis.
- Hasil tidak tersedia bagi peserta dan tidak masuk Public Live Scoring.

## Temuan dan perbaikan

### F-01 — Preflight lebih lemah daripada kontrak authoring
**Temuan:** Preflight lama memeriksa sebagian struktur matrix sendiri. Ia tidak memeriksa seluruh kombinasi opsi × dimensi dan tidak menegakkan kelengkapan alokasi dimensi setara validator Stage E. Daftar warnings juga tidak dikembalikan pada response preflight.

**Perbaikan:**
- Preflight sekarang membangun normalized payload dari opsi, scoring matrix, alokasi dimensi, item revision, dan section.
- Preflight memanggil `PsychologyItemContractValidator` yang sama dengan Manual Editor dan DOCX Import.
- Kesalahan kontrak ditampilkan dengan identitas butir.
- Kompatibilitas data legacy `SINGLE_CHOICE` dipetakan per item, tidak memakai state item sebelumnya.
- Response preflight sekarang mengembalikan `warnings` secara eksplisit.
- Uji MariaDB memverifikasi preflight menolak tuple matriks hilang dan alokasi dimensi hilang, lalu kembali PASS setelah data dipulihkan.

### F-02 — Audit export selalu menyebut CSV
**Temuan:** Export XLSX dan tampilan cetak menggunakan deskripsi audit CSV.

**Perbaikan:**
- Deskripsi audit dibedakan untuk CSV, XLSX, dan tampilan cetak/PDF.
- Tampilan cetak dicatat sebagai `PRINT`, bukan mengklaim server menghasilkan file PDF.
- Unit test memverifikasi label audit untuk ketiga format.

### F-03 — Konsistensi hasil dan laporan
**Verifikasi source/contract:**
- Index dan export membaca official result pointer, Attempt FINISHED, dan snapshot PSYCHOLOGY.
- Perbedaan versi instrumen antara Attempt Susulan dan versi Jadwal utama ditolak; skor mismatch tidak dicampur.
- Detail individu hanya dapat dibaca melalui route berizin response detail dan pointer resmi.
- Data dimensi berasal dari `psych_dimension_result` snapshot; normalisasi, population key, kategori, dan interpretasi berasal dari payload/snapshot, bukan dihitung ulang dari master yang dapat berubah.
- CSV dan XLSX menyertakan skor total serta kolom skor mentah/normalisasi/kategori/interpretasi per dimensi.
- Laporan individu menampilkan profil dimensi dan ringkasan respons per butir.
- Ringkasan kelompok menghitung statistik deskriptif hanya dari hasil scoring COMPLETE dan menandai jumlah pending serta mismatch.
- Statistik diberi catatan bahwa ia bukan norma, diagnosis, atau interpretasi klinis.

### F-04 — Permission dan batas akses
- Route hasil, pending scoring, response detail, export, dan audit tetap memakai permission filter yang terpisah.
- API result index menyembunyikan baris peserta dan snapshot ID bagi role tanpa permission response view; agregat tetap tersedia.
- Detail dan individual print membutuhkan permission response view.
- Tidak ada route hasil Psikologi untuk realm peserta; tidak ada integrasi ke Public Live Scoring.

## Batas dan keputusan

- Tidak ada migrasi/schema change; dump SQL produksi tidak diperlukan untuk perubahan Tahap F.
- Tidak mengubah Answer Sync, Preparation, scoring runtime, Result Snapshot, official result pointer, finalisasi, atau kontrak Attempt.
- Halaman cetak jadwal dan individu adalah print view HTML yang dapat dicetak/disimpan sebagai PDF melalui browser. Ini bukan generator PDF server-side. Master §39.5 meminta keluaran PDF; browser print-to-PDF tetap jalur yang tersedia. Uji Chrome/Edge, A4, tabel panjang, dan data kosong tetap menjadi acceptance browser Tahap G.
- Browser/operator/full E2E belum diklaim PASS.

## Pengujian

- Unit test audit format CSV/XLSX/PRINT.
- Unit contract test sumber data report: official pointer, FINISHED, versi instrumen, dimension result, normalisasi, population key.
- MariaDB 10.4 acceptance pada preflight: tuple MATRIX hilang ditolak; alokasi dimensi tidak lengkap ditolak; data valid setelah dipulihkan lulus.
- CI PHP 8.2/8.3 lint, JS syntax, unit/regression, dan migration/runtime harus PASS sebelum merge.

## Hasil CI PR #40

Commit head terverifikasi: `ed9ef6cb9ad207564413084e7a98c0c8b5b8e516`

- PHP 8.2 lint + JS syntax + Batch 5G integration contracts: PASS.
- PHP 8.3 lint + JS syntax + Batch 5G integration contracts: PASS.
- Full unit regression PHP 8.2: PASS (62 tests, 446 assertions).
- Psychology unit acceptance PHP 8.2: PASS (32 tests, 167 assertions).
- Psychology unit acceptance PHP 8.3: PASS (32 tests, 167 assertions).
- MariaDB 10.4 ordered migrations + Psychology runtime: PASS (4 tests, 105 assertions), termasuk uji tuple dan alokasi dimensi pada Preflight.
- MariaDB 10.4 versioning + import staging migrations: PASS (5 tests, 127 assertions).

## Status

Source, targeted MariaDB runtime, dan CI Tahap F: PASS. Acceptance browser/HTTP/operator tetap dibedakan dan menjadi Tahap G.
