# CBT-HERO — Tahap B: Perbaikan Wizard Authoring Psikologi

**Tanggal:** 14 Desember 2026  
**Baseline:** main setelah merge PR #35 — `bbf8829cc08ef9139d8605a151066a613137216c`  
**Branch:** `fix/psychology-authoring-wizard-stage-b`  
**Acuan:** Master Document v1.6 dan `CBT-HERO_PSYCHOLOGY_AUTHORING_REDESIGN_SPEC.md`

## Temuan source sebelum perubahan

1. Panel Butir, Penskoran, dan Norma ditempatkan sebagai anak dari panel Struktur. JavaScript menyembunyikan panel Struktur saat langkah Butir aktif; akibatnya panel Butir ikut tersembunyi karena ancestor-nya tetap tersembunyi.
2. Navigasi empat langkah dapat dipilih tanpa memeriksa prasyarat. Operator dapat masuk ke Butir/Impor sebelum memilih instrumen atau membuat Bagian dan Dimensi.
3. Ringkasan menampilkan ID database dimensi kepada operator, padahal ID tersebut detail internal.
4. Label form masih menampilkan istilah teknis HTML/Section.
5. Panduan belum membedakan secara eksplisit penempatan gambar pada Manual Editor dan Word.

## Perubahan Tahap B

- Memisahkan panel Struktur dari panel Butir & Penskoran menjadi dua panel saudara yang independen; tidak mengubah API, schema, atau kontrak scoring.
- Menambahkan guard navigasi: langkah setelah Identitas mensyaratkan instrumen/versi terpilih; langkah Butir dan Impor mensyaratkan minimal satu Bagian dan satu Dimensi.
- Menambahkan tombol lanjut pada Identitas → Struktur → Butir & Penskoran → Template Word & Impor.
- Ringkasan menampilkan nama, kategori, model penskoran, jumlah bagian/dimensi/butir; ID internal tidak ditampilkan.
- Memperjelas tujuan/kegunaan pada Catatan instrumen, memperbaiki label operator, dan menghapus paparan istilah HTML/Section pada label utama.
- Menjelaskan batas media: Manual Editor boleh menempatkan gambar pada pernyataan atau pilihan respons; DOCX hanya pada area Pernyataan. Poster diperbarui.

## Batas perubahan

Tidak ada perubahan pada Master Document, scoring model, matriks, MOST_LEAST, DOCX parser, staging, commit, preparation, runtime, database, atau API.

## Verifikasi

- Source review: perubahan markup, state navigation, dan helper text diperiksa.
- Regression guard ditambahkan ke `Batch5hAuthoringContractTest.php` untuk mencegah panel langkah kembali nested dan memastikan navigasi prasyarat.
- PHPUnit, browser/HTTP, mobile, dan operator acceptance belum dijalankan. Status ini tidak boleh disebut runtime/usability PASS.

## Kriteria Tahap B

- [x] Panel Struktur dan Butir/Penskoran merupakan panel terpisah.
- [x] Prasyarat langkah diperiksa sebelum panel dibuka.
- [x] Navigasi lanjut tersedia.
- [x] Ringkasan operator tidak menampilkan ID internal.
- [x] Perbedaan penempatan media Manual Editor vs DOCX dinyatakan pada UI dan poster.
- [ ] PHPUnit dan pemeriksaan browser/HTTP dijalankan.
- [ ] Operator acceptance dilakukan.
