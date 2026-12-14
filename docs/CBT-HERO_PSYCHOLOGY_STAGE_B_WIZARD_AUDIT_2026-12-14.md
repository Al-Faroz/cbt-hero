# CBT-HERO — Rekonsiliasi Tahap B: Wizard Authoring Psikologi

**Tanggal pembaruan:** 14 Desember 2026  
**Baseline:** main setelah PR #35 — `bbf8829cc08ef9139d8605a151066a613137216c`  
**Branch:** `fix/psychology-authoring-wizard-stage-b`  
**PR:** #36  
**Acuan requirement:** `CBT-HERO_DOKUMEN_ACUAN_UTAMA.md` v1.6  
**Acuan domain:** `CBT-HERO_PSYCHOLOGY_AUTHORING_REDESIGN_SPEC.md`  
**Acuan UI:** `CBT-HERO_UIUX_ACUAN.md`

## 1. Kesimpulan audit terhadap PR #36 sebelum rekonsiliasi

Perubahan awal PR #36 memperbaiki nesting panel dan guard navigasi, tetapi belum memenuhi alur authoring normatif. Spesifikasi menetapkan delapan tahap, sedangkan implementasi awal hanya menyediakan empat tahap. Model penskoran juga ditempatkan pada Identitas, bukan pada tahap Konfigurasi Penskoran. Ringkasan, Template Word, Impor, serta Preflight/Publikasi belum dipisahkan menjadi tahapan yang dapat diikuti operator.

Karena itu, status PR #36 sebelum perubahan lanjutan **belum memenuhi Tahap B**. Hasil unit test 43/43 yang pernah dijalankan berlaku untuk commit sebelumnya dan tidak membuktikan perubahan lanjutan ini sudah lulus.

## 2. Kontrak delapan tahap yang diterapkan pada wizard

| Tahap | Requirement normatif | Implementasi UI |
|---|---|---|
| 1. Identitas Instrumen | Nama, kategori V1, tujuan/kegunaan, keterangan opsional | Form identitas; tujuan/kegunaan diwajibkan |
| 2. Susunan Bagian | Nama, urutan, petunjuk, jenis/response mode, planned item count | Panel Bagian terpisah |
| 3. Dimensi Pengukuran | Kode, nama, deskripsi/definisi, urutan | Panel Dimensi terpisah |
| 4. Konfigurasi Penskoran | MATRIX atau MANUAL, penjelasan sesuai model | Selector dipindahkan ke tahap Penskoran; penyimpanan memakai endpoint scoring-config |
| 5. Ringkasan Instrumen | Identitas, bagian/petunjuk, jumlah rencana, dimensi, response type, model, kelengkapan | Panel ringkasan terpisah; tidak menampilkan ID database |
| 6. Template Word | Hanya versi DRAFT/unlocked dan struktur minimum tersedia | Panel unduh DOCX terpisah |
| 7. Isi dan Impor Butir | Manual Editor atau DOCX; upload melalui staging, validasi, preview, commit eksplisit | Satu tahap dengan dua jalur authoring: Manual Editor dan DOCX staging |
| 8. Preflight dan Publikasi | Pemeriksaan domain/item/dimensi/scoring/version sebelum READY/PUBLISHED | Panel Preflight dan Publikasi terpisah |

Navigasi tahap menggunakan guard:
- semua tahap setelah Identitas memerlukan instrumen dan versi;
- Dimensi memerlukan minimal satu Bagian;
- Penskoran memerlukan minimal satu Bagian dan satu Dimensi;
- Template Word dan Isi/Impor memerlukan struktur minimum serta model penskoran;
- Ringkasan tetap dapat dibuka untuk memperlihatkan kekurangan struktur;
- Preflight tetap dapat dibuka pada versi terpilih agar operator dapat melihat temuan yang belum lulus.

## 3. Perubahan implementasi dalam rekonsiliasi ini

1. Navigasi empat tahap awal diganti menjadi delapan tahap normatif.
2. Bagian dan Dimensi dipisahkan menjadi panel dan urutan navigasi tersendiri.
3. Model penskoran dipindahkan dari Identitas ke tahap Penskoran. MATRIX saat pembuatan hanya nilai awal teknis; operator wajib menyimpan pilihan MATRIX/MANUAL secara eksplisit sebelum Ringkasan, Template, impor, atau penyusunan butir.
4. Service `PsychologyInstrumentService::saveScoringConfig()` menyimpan model dan penanda konfirmasi pada `config_json` dalam transaksi serta mencatat audit. Perubahan model tidak menghapus konfigurasi normalisasi yang sudah ada.
5. Server-side guard pada `assignItem`, `createItem`, `reviseItem`, generator Template Word, dan upload DOCX menolak operasi sebelum model dikonfirmasi. Versi lama yang sudah memiliki butir atau staging tetap kompatibel.
6. Perubahan model ditolak setelah butir ditugaskan atau dokumen berada pada staging (`SCORING_MODEL_LOCKED`); versi lama tidak diubah. Versi DRAFT baru menjadi jalur perubahan berikutnya.
7. Selector model dikunci pada UI setelah ada butir atau import staging yang belum selesai. Upload baru ditahan selama masih ada staging aktif pada versi tersebut. Upload DOCX mengunci baris versi dan memeriksa ulang status/model sebelum membuat staging, sehingga perubahan model dan upload paralel tidak saling mendahului. Tombol upload dipulihkan melalui state guard yang sama setelah request selesai.
8. Manual Editor tidak menampilkan atau mengirim matriks opsi-dimensi saat model MANUAL; skor maksimum dan alokasi dimensi tetap tersedia sesuai kontrak manual.
9. Kerangka matriks Manual Editor dibuat dengan nilai poin kosong. Penyusun wajib mengisi setiap nilai; aplikasi tidak mengisi angka nol atau menebak nilai psikometri. Reverse scoring hanya ditampilkan untuk MATRIX dan bukan MOST_LEAST.
10. Tujuan/kegunaan instrumen diwajibkan pada UI dan service. Ringkasan menampilkan tujuan, kategori, model, bagian/petunjuk, planned count, dimensi, item type, dan slot butir yang belum diisi tanpa ID database.
11. Ringkasan, Template Word, Impor Butir, serta Preflight/Publikasi dipisahkan menjadi tahap 5–8.
12. Preflight menolak staging yang belum di-commit. Tombol publikasi baru aktif setelah preflight lulus dan state preflight direset setelah perubahan versi atau upload staging.
13. Poster A4 diperbarui mengikuti delapan tahap.
14. Unit contract tests dan MariaDB acceptance diperbarui untuk mengonfirmasi model sebelum template, impor, atau penyusunan butir.

## 4. Batas dan hal yang tidak diubah

- Tidak mengubah Master Document v1.6.
- Tidak mengubah kontrak MOST_LEAST Batch 5J, termasuk nilai LEAST negatif, role MOST/LEAST/IGNORE, dan penjumlahan langsung.
- Tidak mengubah scoring runtime, Answer Sync, Result Snapshot, finalisasi, Preparation, atau official result pointer.
- Tidak menambahkan format Excel untuk Psikologi.
- Tidak mengubah schema database atau membuat migrasi.
- Tidak mengubah jalur import Excel Akademik.
- Perubahan model hanya berlaku pada versi DRAFT yang belum memiliki butir.

## 5. Status verifikasi

| Pemeriksaan | Status |
|---|---|
| Requirement Master v1.6 dan spesifikasi authoring dibaca | PASS |
| Source PR #36 dibandingkan dengan delapan tahap normatif | PASS — gap ditemukan |
| Struktur markup view diperiksa secara statis (tag pembuka/penutup) | PASS |
| Delapan panel dan target navigasi tersedia pada source | PASS — source-level |
| Endpoint scoring-config existing digunakan untuk model | PASS — source-level |
| Server-side guard konfirmasi model pada item, template, dan upload | PASS — source-level + MariaDB acceptance |
| Upload DOCX serial terhadap perubahan model dan staging aktif ganda | PASS — transaction row-lock + MariaDB acceptance |
| Guard perubahan model setelah item ditugaskan atau staging aktif | PASS — source-level |
| Guard matriks pada model MANUAL | PASS — source-level |
| Matriks Manual Editor dimulai kosong dan tidak memberi nilai default | PASS — source-level + contract test |
| Preflight memblokir import staging yang belum di-commit | PASS — source-level + contract test |
| Publikasi memerlukan preflight PASS | PASS — source-level + contract test |
| PHPUnit Batch 5H authoring contract | PASS — GitHub Actions checkpoint kode `8b5514a` |
| PHP lint 8.2 dan 8.3 | PASS — GitHub Actions checkpoint kode `8b5514a` |
| JavaScript syntax check | PASS — GitHub Actions checkpoint kode `8b5514a` |
| MariaDB 10.4 Batch 5F versioning/runtime | PASS — GitHub Actions checkpoint kode `8b5514a` |
| MariaDB 10.4 Batch 5G ordered migrations/runtime | PASS — GitHub Actions checkpoint kode `8b5514a` |
| Regression test urutan panel wizard dan upload staging lock | PASS — PHPUnit Batch 5H checkpoint kode `8b5514a` |
| Full PHPUnit unit suite | PASS — 45 tests, 371 assertions, PHP 8.2 dan 8.3 pada checkpoint `c62a10b` |
| Browser/HTTP functional test | BELUM DIJALANKAN |
| DOCX generator/parser MATRIX dan MANUAL end-to-end | BELUM DIJALANKAN |
| Manual Editor vs Word normalized contract parity | BELUM DIBUKTIKAN |
| Operator/guru acceptance | BELUM DILAKUKAN |
| Mobile/responsive acceptance | BELUM DILAKUKAN |

## 6. Temuan tersisa sebelum Tahap B dapat dinyatakan PASS

- PHPUnit full unit suite PASS pada PHP 8.2 dan 8.3: 45 tests, 371 assertions. Regression contracts PASS pada kedua versi PHP.
- MariaDB 10.4 Batch 5F dan 5G PASS pada checkpoint aplikasi `8b5514a`; workflow ulang pada commit CI `c62a10b` sedang menyelesaikan verifikasi migrasi/runtime.
- Uji navigasi delapan tahap pada browser, termasuk guard dan perpindahan maju/mundur.
- Uji perubahan MATRIX ↔ MANUAL sebelum butir dibuat dan penolakan perubahan setelah butir dibuat.
- Uji bahwa model MANUAL tidak menampilkan/mengirim matriks pada Manual Editor dan DOCX.
- Verifikasi template DOCX, staging, preview, exclude/include, commit, dan preflight terhadap kedua model.
- Buktikan Manual Editor dan Word import memakai normalized item contract serta domain validation/scoring contract yang sama.
- Jalankan skenario acceptance operator/guru dan pemeriksaan responsive.

**Status keseluruhan: PARTIAL.** Source-level, PHP/JS checks, unit contract tests, dan MariaDB integration checks sudah PASS pada checkpoint kode `8b5514a`. Tahap B belum dinyatakan PASS karena browser/HTTP functional test, DOCX end-to-end MATRIX/MANUAL, parity Manual Editor vs Word, serta acceptance operator/guru dan responsive belum dilakukan.
