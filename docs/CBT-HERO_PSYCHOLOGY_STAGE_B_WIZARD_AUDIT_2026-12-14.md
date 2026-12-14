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
3. Model penskoran dipindahkan dari Identitas ke tahap Penskoran.
4. Service `PsychologyInstrumentService::saveScoringConfig()` menerima perubahan model MATRIX/MANUAL dalam transaksi dan mencatat audit.
5. Perubahan model ditolak setelah butir ditugaskan ke versi (`SCORING_MODEL_LOCKED`); versi lama tidak diubah.
6. Selector model dikunci pada UI setelah ada butir. Versi DRAFT baru menjadi jalur perubahan berikutnya.
7. Manual Editor tidak menampilkan atau mengirim matriks opsi-dimensi saat model MANUAL; skor maksimum dan alokasi dimensi tetap tersedia sesuai kontrak manual.
8. Tujuan/kegunaan instrumen diwajibkan pada UI dan service.
9. Ringkasan, Template Word, Impor Butir, serta Preflight/Publikasi dipisahkan.
10. Poster A4 diperbarui mengikuti delapan tahap.
11. Unit contract tests diperbarui untuk memeriksa delapan tahap, posisi konfigurasi scoring, dan guard model MANUAL.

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
| Guard perubahan model setelah item ditugaskan | PASS — source-level |
| Guard matriks pada model MANUAL | PASS — source-level |
| PHPUnit setelah perubahan lanjutan | BELUM DIJALANKAN |
| PHP lint dan JS syntax check setelah perubahan lanjutan | BELUM DIJALANKAN |
| Browser/HTTP functional test | BELUM DIJALANKAN |
| DOCX generator/parser MATRIX dan MANUAL end-to-end | BELUM DIJALANKAN |
| Manual Editor vs Word normalized contract parity | BELUM DIBUKTIKAN |
| Operator/guru acceptance | BELUM DILAKUKAN |
| Mobile/responsive acceptance | BELUM DILAKUKAN |

## 6. Temuan tersisa sebelum Tahap B dapat dinyatakan PASS

- Jalankan ulang PHPUnit setelah semua commit rekonsiliasi ini; hasil 43/43 dari commit terdahulu tidak dapat dipakai sebagai bukti untuk source terbaru.
- Jalankan PHP lint dan JavaScript syntax check.
- Uji navigasi delapan tahap pada browser, termasuk guard dan perpindahan maju/mundur.
- Uji perubahan MATRIX ↔ MANUAL sebelum butir dibuat dan penolakan perubahan setelah butir dibuat.
- Uji bahwa model MANUAL tidak menampilkan/mengirim matriks pada Manual Editor dan DOCX.
- Verifikasi template DOCX, staging, preview, exclude/include, commit, dan preflight terhadap kedua model.
- Buktikan Manual Editor dan Word import memakai normalized item contract serta domain validation/scoring contract yang sama.
- Jalankan skenario acceptance operator/guru dan pemeriksaan responsive.

**Status keseluruhan: PARTIAL.** Source telah direkonsiliasi pada struktur delapan tahap dan konfigurasi model penskoran. Tahap B belum dinyatakan PASS sampai pemeriksaan runtime, kontrak import/editor, dan acceptance yang tercantum di atas selesai.
