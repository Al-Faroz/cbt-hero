# CBT-HERO — Spesifikasi Laporan dan Export Psikologi V1

Tanggal: 9 Desember 2026  
Baseline: Master Dokumen Utama v1.6  
Branch dasar: `feat/psychology-authoring-wizard` (PR #14)

## 1. Tujuan

Melengkapi Laporan Psikologis agar sesuai Master Dokumen Utama, tanpa mencampur hasil Psikologi ke laporan Akademik dan tanpa membuat diagnosis atau norma otomatis.

Master Dokumen Bagian 39.5 menyebut keluaran yang dapat dimuat laporan Psikologis:
- identitas peserta;
- versi instrumen;
- skor dimensi;
- skor normalisasi;
- kategori dan interpretasi;
- grafik profil;
- detail respons bila sesuai;
- Excel;
- PDF;
- PDF individual.

Saat audit 9 Desember 2026, source sudah memiliki daftar hasil, detail snapshot, statistik deskriptif, koreksi manual, riwayat audit, dan ekspor CSV. Halaman Hasil Psikologis hanya menyediakan tombol CSV. XLSX, printable PDF, PDF individual, dan visual profil belum tersedia pada UI Psikologi.

## 2. Invariant sumber data

Semua output wajib memakai sumber yang sama:
`official_result_pointer → result_snapshot → result_item_snapshot / psych_dimension_result`

Ketentuan:
1. Hanya Attempt `FINISHED` yang boleh tampil sebagai hasil.
2. Hanya pointer resmi peserta pada root Jadwal yang digunakan; snapshot historis bukan hasil aktif.
3. `result_type` wajib `PSYCHOLOGY`.
4. Versi instrumen pada Attempt/Susulan wajib sama dengan versi root Jadwal.
5. Bila ditemukan mismatch, ringkasan/Excel/PDF diblokir atau skor terkait ditahan; jangan menggabungkan versi.
6. Status `COMPLETE/IN_PROCESS` dan `FINAL/PROVISIONAL` harus dibedakan. Pointer aktif tidak otomatis berarti FINAL.
7. Hasil Psikologi tidak pernah masuk Hasil Ujian, Rekap Nilai, Analisis Soal, atau Public Live Scoring Akademik.

Tidak boleh membuat query export yang menghitung skor sendiri. Export membaca snapshot resmi yang sama dengan UI.

## 3. Excel (XLSX) tingkat Jadwal

Tetap sediakan CSV yang sudah ada. Tambahkan XLSX.

Workbook minimum:
- Sheet **Ringkasan**: nomor peserta, nama, rombel, instrumen, versi, skor mentah total, skor normalisasi total, status normalisasi, status scoring, status FINAL/PROVISIONAL, kunci populasi, kategori dan interpretasi norma total.
- Sheet **Dimensi**: nomor peserta, nama, rombel, kode/nama dimensi, skor mentah, skor maksimum dimensi (bila tersedia), skor normalisasi, kategori, interpretasi.
- Kolom angka harus berupa numeric cell, bukan string.
- Sel kosong/null tetap kosong; jangan ubah pending/null menjadi angka nol.
- Terapkan proteksi formula injection pada kolom teks, sama seperti export Akademik.
- Urutan peserta dan dimensi deterministik.
- Batas dataset eksplisit; jika melebihi batas, kembalikan error, bukan silent truncation.
- File menggunakan no-store/private dan nama file yang aman.

## 4. PDF tingkat Jadwal

Mengikuti keputusan Batch 3: PDF V1 adalah halaman printable HTML dan browser Print / Save as PDF, bukan generator PDF server-side.

Isi:
- identitas Jadwal, Kegiatan, instrumen, dan versi;
- ringkasan jumlah peserta, COMPLETE/pending, FINAL/provisional, dan mismatch;
- statistik deskriptif skor total;
- statistik deskriptif per dimensi;
- daftar hasil sesuai hak akses dan kebutuhan operasional;
- catatan eksplisit bahwa statistik bukan diagnosis/interpretasi klinis.

Gunakan data resmi dari service yang sama dengan XLSX/CSV. Terapkan `Cache-Control: no-store, private`, `Pragma: no-cache`, `X-Content-Type-Options: nosniff`, escaping seluruh nilai, dan CSS print yang terbaca.

## 5. PDF individual

PDF individual adalah printable HTML untuk satu snapshot peserta.

Prasyarat:
- snapshot masih menjadi pointer resmi untuk Attempt peserta;
- Attempt FINISHED;
- result_type PSYCHOLOGY;
- versi Attempt sama dengan versi root Jadwal;
- snapshot boleh FINAL atau PROVISIONAL, tetapi statusnya harus terlihat jelas.

Konten:
- identitas peserta dari snapshot Attempt;
- identitas instrumen dan versi;
- skor mentah dan normalisasi total;
- tabel skor per dimensi, maksimum, normalisasi, kategori, interpretasi;
- grafik profil bila tersedia;
- detail respons/item hanya bila sesuai instrumen dan hak akses mengizinkan;
- status hasil dan waktu snapshot/finalisasi;
- catatan non-diagnostik.

Akses PDF individual memerlukan izin export Psikologi dan izin melihat detail respons karena dokumen memuat identitas dan hasil individual. Jangan membuat endpoint publik atau tautan tanpa autentikasi.

## 6. Grafik profil dimensi

- Grafik berada pada detail hasil dan PDF individual.
- Gunakan skor normalisasi 0–100 hanya jika formula `PERCENT_OF_MAX` benar-benar diterapkan dan nilai dimensi tersedia.
- Jika normalisasi tidak dikonfigurasi, jangan membandingkan raw score lintas dimensi dengan skala maksimum berbeda. Tampilkan tabel raw/max dan keterangan bahwa profil ternormalisasi belum tersedia.
- Dimensi dengan maksimum 0 atau normalized_score null tidak digambar sebagai 0%; tampilkan sebagai tidak tersedia.
- Kategori norma dan interpretasi ditampilkan terpisah dari grafik; jangan mengubah skor menjadi label otomatis.
- Grafik harus memiliki tabel data yang setara sebagai fallback aksesibilitas/print.

## 7. Permission dan privacy

- Statistik/agregat tingkat Jadwal tanpa baris identitas individu: `PSYCHOLOGY_EXPORT`.
- CSV/XLSX Jadwal yang memuat identitas dan skor per peserta memerlukan `PSYCHOLOGY_EXPORT` + `PSYCHOLOGY_RESPONSES_VIEW`.
- PDF Jadwal mengikuti mode yang sama: export-only hanya agregat; baris individu memerlukan kedua permission.
- Detail individual/PDF individual: `PSYCHOLOGY_EXPORT` dan `PSYCHOLOGY_RESPONSES_VIEW`.
- Koreksi manual tetap memakai `PSYCHOLOGY_SCORING`.
- Riwayat audit tetap memakai `PSYCHOLOGY_AUDIT_VIEW`.
- Tidak ada hasil Psikologi yang dikirim ke client peserta.
- Semua endpoint menggunakan no-store/private; tidak ada cache publik.
- Jangan tampilkan response detail pada laporan agregat jika tidak dibutuhkan.

## 8. Reuse dan arsitektur implementasi

- Gunakan `PsychologyResultService` sebagai sumber data otoritatif dan refactor agar list/CSV/XLSX/printable memakai query/payload resmi yang konsisten.
- Gunakan pola XLSX dari `ReportExportService` bila sesuai, tetapi jangan mengalihkan Psychology ke query Academic.
- Printable PDF mengikuti pola `ReportExportController::pdf()` dan view print yang terpisah/aman untuk Psychology.
- Tambahkan endpoint XLSX, printable Jadwal, dan printable individual di namespace Psychology dengan permission filter eksplisit.
- Tambahkan tombol CSV, Excel, PDF pada halaman Jadwal; tombol PDF individual pada detail hasil hanya jika kedua permission tersedia.
- Profil dimensi dapat memakai SVG/HTML sederhana yang dibangun dari data snapshot; jangan menambah dependensi chart tanpa kebutuhan.
- Jangan mengubah schema kecuali audit membuktikan data yang dibutuhkan memang belum tersedia. Utamakan payload snapshot.

## 9. Acceptance criteria

### Source / contract
- [x] XLSX dan CSV mengambil baris dari official pointer yang sama.
- [x] Workbook memiliki sheet Ringkasan dan Dimensi, angka sebagai numeric cell, null/pending kosong.
- [x] PDF Jadwal dan PDF individual adalah printable HTML dengan no-store/private.
- [x] PDF individual menolak snapshot yang bukan pointer aktif melalui kontrak `PsychologyResultService::detail()`.
- [x] XLSX/CSV/PDF Jadwal/PDF individual memblokir mismatch versi instrumen.
- [x] PDF individual memerlukan dua izin: export + response detail.
- [x] Grafik tidak menampilkan null sebagai nol dan tidak membandingkan raw score beda skala.
- [x] Identitas dan versi berasal dari snapshot/Jadwal yang tervalidasi.
- [x] Status FINAL/PROVISIONAL pada snapshot harus konsisten dengan timestamp finalisasi Jadwal utama; mismatch memblokir detail dan seluruh keluaran laporan.
- [x] Official pointer harus menunjuk Attempt FINISHED terbaru peserta dan snapshot versi terbaru Attempt; pointer stale memblokir detail, statistik, CSV/XLSX, dan PDF.
- [x] Skor normalisasi hanya boleh dilaporkan bila payload menyatakan normalization_status=APPLIED dan normalization_formula=PERCENT_OF_MAX; nilai di luar 0–100 atau null tidak diperlakukan sebagai skor.
- [x] Tidak ada diagnosis, norma default, atau kategori hasil rekaan.

### Functional acceptance (belum dijalankan)
- [ ] Uji fixture campuran Akademik/Psikologi dan pastikan tidak ada kebocoran domain.
- [ ] Uji replacement/Susulan dengan versi sama dan berbeda.
- [ ] Uji Attempt SUPERSEDED/pointer stale.
- [ ] Uji COMPLETE, IN_PROCESS, FINAL, PROVISIONAL, dan null normalization.
- [ ] Buka XLSX di Excel/LibreOffice dan cocokkan nilai dengan UI/CSV.
- [ ] Browser Print/Save as PDF Jadwal dan individual.
- [ ] Uji permission per role untuk export, detail, scoring, dan audit.
- [ ] Uji formula injection, escaping, no-store, dan batas dataset.

## 10. Urutan Batch

Batch 5P — Psychology Report & Export:
1. Audit data-source contract dan permission; tetapkan DTO laporan bersama.
2. Implementasi XLSX tingkat Jadwal + tetap mempertahankan CSV.
3. Implementasi printable PDF Jadwal.
4. Implementasi printable PDF individual.
5. Implementasi profil dimensi dan fallback tabel.
6. Source review, lint/syntax, unit/contract tests terarah.
7. Functional acceptance dijadwalkan setelah implementasi Psikologi selesai; jangan menyatakan PASS sebelum benar-benar dijalankan.

Status spesifikasi: siap menjadi acuan implementasi Batch 5P. Tidak ada klaim runtime PASS.


## Catatan implementasi Batch 5P — 9 Desember 2026

Source awal sudah ditambahkan pada PR ini:
- Endpoint XLSX dengan sheet Ringkasan dan Dimensi; mengambil data dari jalur official pointer yang sama dengan CSV.
- Sel angka ditulis sebagai numeric cell; null tetap kosong. Hasil scoring selain COMPLETE tidak mengekspor skor provisional internal sebagai angka nol.
- Batas export 50.000 Attempt; query dibatasi 50.001 untuk mendeteksi kelebihan tanpa silent truncation.
- Printable PDF Jadwal dan PDF individual berbasis HTML/browser print.
- PDF individual membutuhkan izin export dan izin melihat respons; service detail tetap memverifikasi official pointer, Attempt FINISHED, result_type, dan versi instrumen.
- Profil dimensi menggunakan skor normalisasi 0–100 yang tersedia; bila tidak tersedia, grafik tidak mengganti null dengan nol dan tabel menjadi fallback.
- Export XLSX/PDF dicatat pada audit log.

Status ini hanya mencatat implementasi source. PHP lint, JavaScript syntax check, PHPUnit, ZipArchive/Excel opening, browser print, runtime DB, dan functional permission tests belum dijalankan.
