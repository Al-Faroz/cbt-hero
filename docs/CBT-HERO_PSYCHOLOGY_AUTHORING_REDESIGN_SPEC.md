# CBT-HERO — Rancangan Ulang Authoring Tes Psikologi V1

**Status:** ACUAN TURUNAN NORMATIF — SIAP MENJADI DASAR IMPLEMENTASI  
**Tanggal:** 4 Desember 2026  
**Baseline:** `docs/CBT-HERO_DOKUMEN_ACUAN_UTAMA.md` v1.6  
**Branch dasar:** `feat/psychology-instrument-setup-flow` (PR #12)  
**Ruang lingkup:** identitas instrumen, wizard authoring, template Word, matriks skor, import staging, Manual Editor, preflight, dan acceptance operator/guru.

Dokumen ini adalah acuan implementasi rinci untuk penataan ulang authoring Tes Psikologi. Jika ada konflik, Dokumen Acuan Utama tetap memiliki otoritas tertinggi. Dokumen ini tidak mengubah kontrak runtime, Answer Sync, scoring, finalisasi, preparation, atau result pointer yang telah diaudit.

---

## 1. Tujuan perubahan

Membuat penyusunan instrumen dan butir psikologi lebih mudah bagi operator/guru tanpa meminta mereka memahami struktur database, JSON, atau detail teknis engine CBT.

Prinsip utama:

1. Operator/guru dipandu melalui urutan kerja yang jelas.
2. Template impor Psikologi V1 hanya Word (.docx).
3. Manual Editor tetap tersedia sebagai jalur alternatif.
4. Matriks skor ditetapkan oleh penyusun instrumen, bukan ditebak aplikasi.
5. Word import dan Manual Editor menghasilkan normalized item contract yang sama.
6. Import wajib melalui staging, validasi, preview, dan commit eksplisit.
7. Kemudahan UI tidak boleh mengubah hasil atau aturan scoring.

Perubahan ini adalah redesign authoring, bukan pembangunan ulang Psychology Runtime/Scoring Engine.

## 2. Ruang lingkup kategori instrumen V1

Kategori instrumen V1 untuk peserta didik:

| Label operator | Referensi istilah | Keterangan |
|---|---|---|
| Kepribadian | Personality / self-report | Identitas dan kecenderungan pribadi |
| Minat | Interest / RIASEC-like | Ketertarikan bidang atau aktivitas |
| Sikap | Attitude | Sikap terhadap objek/situasi |
| Motivasi | Motivation | Dorongan dan ketekunan |
| Gaya dan Kebiasaan Belajar | Learning preferences / study habits | Preferensi dan kebiasaan dalam belajar |

**Workstyle bukan kategori V1** dan harus diganti dengan **Gaya dan Kebiasaan Belajar** pada dokumentasi dan UI yang relevan.

Kategori adalah metadata identitas/tujuan instrumen. Kategori bukan item type, bukan scoring model, dan tidak menentukan skor otomatis. CBT-HERO tidak boleh memberi label gaya belajar tetap (misalnya visual/auditori/kinestetik) sebagai kesimpulan deterministik hanya berdasarkan kategori.

## 3. Keputusan format authoring

### 3.1 Template impor

- Word (.docx) adalah satu-satunya template/import file untuk Tes Psikologi V1.
- Template Excel Psikologi dihapus dari UI, dokumentasi operasional, dan jalur penggunaan V1.
- Endpoint/template Excel khusus Psikologi harus dinonaktifkan atau ditolak secara aman dalam batch implementasi; jangan sekadar menyembunyikan tautan jika endpoint masih dapat digunakan.
- Penghapusan ini **tidak berlaku** untuk Excel pada Bank Soal Akademik.
- Penghapusan template Excel juga **tidak menghapus** ekspor laporan hasil Excel jika format laporan tersebut tersedia/dibutuhkan.

### 3.2 Manual Editor

Manual Editor tetap menjadi jalur penyusunan/perbaikan item langsung di aplikasi. Word dan Manual Editor wajib berbagi:
- normalized item contract;
- item type dan response validation;
- dimension mapping;
- scoring validation;
- reverse scoring guard;
- MOST_LEAST contract;
- shared renderer dan preview semantics.

Tidak boleh ada aturan scoring berbeda hanya karena sumber item berasal dari Word atau Manual Editor.

## 4. Alur wizard penyusunan instrumen

Wizard harus terasa sebagai satu alur kerja, bukan kumpulan halaman teknis yang tidak terhubung.

### Tahap 1 — Identitas Instrumen

Field operator-facing:
- Nama Instrumen (wajib);
- Kategori Instrumen (wajib, dari daftar V1);
- Tujuan/Kegunaan Instrumen (wajib atau dijelaskan sebagai tujuan penyusunan);
- Keterangan (opsional);
- Penyusun/Penanggung Jawab (sesuai dukungan data dan hak akses).

Jangan meminta operator memasukkan metadata teknis yang dapat dibuat sistem, kecuali benar-benar dibutuhkan domain.

### Tahap 2 — Susunan Bagian

Untuk setiap bagian:
- Nama Bagian;
- Urutan;
- Petunjuk pengerjaan;
- jenis konten/butir yang diizinkan;
- response mode sesuai kontrak yang tersedia;
- jumlah butir yang direncanakan.

Jumlah butir yang direncanakan mengatur jumlah blok butir pada template Word. Pertahankan batas total template 200 butir per file kecuali ada keputusan kapasitas baru. Data lama tanpa metadata planned count harus tetap memiliki fallback kompatibel yang sudah digunakan PR #12; jangan merusak instrumen lama.

### Tahap 3 — Dimensi Pengukuran

Operator menambahkan dimensi:
- Kode Dimensi;
- Nama Dimensi;
- Deskripsi/definisi operasional bila diperlukan;
- urutan tampilan.

UI dapat membantu membuat kode teknis dari nama, tetapi operator harus dapat melihat dan mengoreksinya jika kode memang merupakan bagian dari kontrak. Kode harus unik dalam lingkup instrumen/versi sesuai aturan service.

### Tahap 4 — Konfigurasi Penskoran

Operator memilih model yang memang didukung:
- MATRIX; atau
- MANUAL.

Tampilkan penjelasan singkat yang relevan, bukan detail implementasi:
- MATRIX: pilihan respons memiliki nilai pada satu atau lebih dimensi; penyusun menentukan matriksnya.
- MANUAL: skor diberikan melalui mekanisme penilai berwenang sesuai kontrak manual scoring.

Pengaturan lanjutan hanya ditampilkan jika relevan. Jangan menampilkan field MATRIX untuk MANUAL atau sebaliknya.

### Tahap 5 — Ringkasan Instrumen

Tampilkan dalam satu ringkasan:
- identitas dan kategori;
- bagian dan petunjuk;
- jumlah butir rencana per bagian dan total;
- dimensi;
- item/response type yang diizinkan;
- model scoring;
- status kelengkapan dan masalah yang harus diselesaikan.

Dari ringkasan, operator dapat kembali ke tahap yang perlu diperbaiki tanpa kehilangan input yang valid.

### Tahap 6 — Template Word

Template hanya dapat diunduh dari versi DRAFT yang belum terkunci dan setelah struktur minimum yang dibutuhkan tersedia. Template harus memuat konteks versi/bagian/dimensi dan jumlah blok yang sesuai rencana.

### Tahap 7 — Isi dan Impor Butir

Operator/guru mengisi DOCX. Upload menghasilkan staging, bukan langsung menulis item final.

### Tahap 8 — Preflight dan Publikasi

Instrumen hanya dapat READY/PUBLISHED jika semua preflight domain, item, dimensi, scoring, versi, dan aturan existing terpenuhi. Pertahankan dependency lock dan immutability versi.

## 5. Prinsip matriks skor — keputusan normatif

### 5.1 Siapa yang menentukan skor?

**Penyusun instrumen menentukan nilai matriks. CBT-HERO tidak menentukan bobot atau skor psikometri.**

Aplikasi bukan AI dan tidak melakukan inferensi psikometri dari:
- teks pernyataan;
- kata-kata positif/negatif;
- kategori instrumen;
- nama dimensi;
- label pilihan respons.

Aplikasi hanya:
- menampilkan struktur matriks;
- menerima nilai yang ditetapkan penyusun;
- memvalidasi kelengkapan dan batas sesuai kontrak;
- menyimpan nilai;
- menghitung skor peserta berdasarkan nilai yang sudah disahkan.

Tidak boleh ada fitur yang diam-diam mengisi skor berdasarkan asumsi arah pernyataan.

### 5.2 Kapan matriks disiapkan?

- **Sebelum template dibuat:** identitas instrumen, bagian, dimensi, tipe/response mode, dan model scoring harus ditentukan. Sistem membangkitkan kerangka tabel berdasarkan struktur tersebut.
- **Saat mengisi template Word:** penyusun mengisi nilai setiap sel matriks MATRIX untuk tiap butir.
- **Sesudah upload:** parser dan validator memeriksa tabel dan nilai.
- **Sebelum commit:** operator memeriksa preview butir dan matriks.

Dengan demikian, sistem membuat *kerangka kosong*, bukan mengisi nilai psikometri.

### 5.3 Bentuk matriks MATRIX

Template Word memakai tabel visual per butir dengan kolom:

| Kode Opsi | Kode Dimensi | Peran | Poin |
|---|---|---|---:|
| Kode opsi yang ditulis penyusun | Dimensi versi yang disediakan template | SELECT / REVERSE / IGNORE | nilai penyusun |

Aturan:
- satu baris mewakili tepat satu kombinasi opsi × dimensi;
- template menyediakan kerangka baris per dimensi; penyusun menggandakan baris untuk setiap opsi respons;
- setiap kombinasi opsi × dimensi wajib diisi tepat satu kali; tuple duplikat ditolak;
- role MATRIX biasa adalah SELECT, REVERSE, atau IGNORE sesuai batas tipe butir;
- untuk MOST_LEAST, role adalah MOST, LEAST, atau IGNORE sesuai kontrak Batch 5J;
- poin ditentukan penyusun; nilai LEAST negatif sah dan dijumlahkan langsung;
- alokasi dimensi ditampilkan sebagai tabel terpisah dengan kolom Kode Dimensi dan Bobot (%), total bobot harus 100%;
- kode opsi harus cocok dengan pilihan respons butir dan kode dimensi harus merujuk dimensi versi instrumen;
- sistem tidak mengisi nilai, menebak arah pernyataan, atau mengubah nilai menjadi komplemen.

Contoh hanya menjelaskan struktur tabel, bukan norma atau rekomendasi skor baku.

### 5.4 MANUAL

Untuk model MANUAL:
- template tidak menampilkan matriks opsi-dimensi MATRIX;
- template tetap meminta skor maksimum dan informasi/pemetaan dimensi yang diwajibkan oleh kontrak MANUAL;
- respons tertulis dan status pending/manual scoring mengikuti kontrak existing;
- penilaian hanya dilakukan aktor berwenang dan harus tercatat pada audit.

### 5.5 MOST_LEAST

Kontrak Batch 5J yang berlaku dan wajib dipertahankan:
- payload peserta `{most, least}`;
- dua option key harus valid dan berbeda;
- matriks menyimpan role `MOST`, `LEAST`, atau `IGNORE` untuk pasangan opsi × dimensi yang diwajibkan;
- penyusun mengisi nilai MOST dan LEAST secara eksplisit; sistem tidak menebak nilai psikometri;
- nilai LEAST boleh negatif dan tidak boleh di-clamp;
- skor dimensi adalah penjumlahan langsung poin role MOST pada opsi Most dan poin role LEAST pada opsi Least;
- tidak ada rumus komplemen LEAST, dan tidak boleh mengubah MOST/LEAST menjadi SELECT/IGNORE;
- matriks harus lengkap; tuple role yang duplikat ditolak;
- Answer Sync dan Result Snapshot harus konsisten terhadap matriks yang sama.

### 5.6 Reverse scoring dan batas kontrak

- Reverse scoring hanya ditawarkan untuk kombinasi item/response yang memang didukung.
- UI/validator mencegah item-level reverse dan role REVERSE diterapkan bersamaan jika kontrak melarangnya.
- MOST_LEAST tidak menggunakan reverse scoring.
- Jangan mengubah aturan MATRIX normal/reverse yang telah diperbaiki dalam Batch 5J.
- Nilai LEAST negatif adalah bagian kontrak Batch 5J yang sah. UI/template tidak boleh melakukan clamp, komplemen, atau mengubah role LEAST menjadi SELECT/IGNORE.

### 5.7 Norma bukan matriks

Norma/population group/category/interpretation terpisah dari matriks skor. Norma tidak dihasilkan dari matriks secara otomatis dan tidak boleh dikarang oleh sistem. Norma harus memiliki dasar dan kelompok populasi yang sesuai.

## 6. Struktur template Word

Template DOCX harus:
- memiliki halaman identitas dan petunjuk pengisian;
- membagi konten menurut Bagian;
- menyediakan jumlah blok sesuai planned item count per Bagian;
- menyediakan satu blok terstruktur per butir;
- menampilkan kode butir yang stabil/unik;
- menampilkan jenis butir dan response mode yang telah dikonfigurasi;
- menyediakan area pernyataan/pertanyaan dengan rich text terkontrol: tebal, miring, garis bawah, subskrip/superskrip, paragraf, dan tabel sederhana;
- menyediakan tabel pilihan respons sesuai format;
- menampilkan tabel Pedoman Skor visual hanya untuk MATRIX, satu baris per opsi × dimensi;
- menyediakan tabel Alokasi Dimensi terpisah dengan bobot per dimensi;
- menampilkan isian manual yang relevan untuk MANUAL tanpa tabel matriks MATRIX;
- menyediakan role reverse scoring hanya jika tipe butir mendukung;
- menjaga label/marker kontrol parser agar tidak perlu diedit penyusun;
- mempertahankan Unicode dan arah RTL; gambar hanya pada area Pernyataan, format JPG/PNG/WebP, maksimal 20 gambar, 5 MB per gambar, dan 10 MB total;
- menolak relasi eksternal, path traversal, gambar VML, makro, objek tertanam, serta konten Word yang tidak didukung;
- menghindari JSON, HTML mentah, SQL, nama tabel, dan istilah internal.

Instruksi kepada penyusun harus menyebutkan dengan jelas bahwa nilai matriks merupakan tanggung jawab penyusun instrumen, bukan hasil rekomendasi otomatis CBT-HERO.

Template harus dibuat dari versi DRAFT yang dipilih. Template tidak boleh mengubah susunan bagian, dimensi, atau scoring policy versi.

## 7. Import Word: staging, validasi, preview, commit

Alur wajib:

```text
Unduh Template Word
→ Guru mengisi DOCX
→ Operator upload
→ Parser DOCX
→ Import Staging
→ Validasi struktur dan domain
→ Preview butir + pilihan + matriks
→ Perbaiki / keluarkan butir bermasalah
→ Commit eksplisit dan transaksional
→ Item/revision dalam versi DRAFT
→ Preflight
→ READY/PUBLISH
```

Validasi minimal:
1. file DOCX valid, batas ukuran dan jumlah butir dipenuhi;
2. versi target masih DRAFT dan belum terkunci;
3. identitas dokumen dan struktur bagian cocok dengan versi target;
4. planned item count dan section assignment diperiksa;
5. kode butir tidak duplikat;
6. item type/response mode sesuai section;
7. pilihan respons valid dan lengkap;
8. dimension code cocok dengan versi target;
9. MATRIX lengkap untuk semua kombinasi opsi-dimensi yang diwajibkan;
10. tidak ada pasangan opsi-dimensi duplikat;
11. skor dan max point memenuhi kontrak;
12. reverse scoring hanya pada tipe yang diizinkan;
13. MOST_LEAST memiliki pilihan dan matriks yang valid;
14. MANUAL tidak dipaksa menyediakan matriks MATRIX;
15. konten rich text/media melewati sanitizer dan allowlist;
16. kesalahan ditampilkan dengan lokasi butir/field yang dapat dipahami operator.

Staging harus mendukung preview, koreksi sumber, dan exclude sesuai kapabilitas existing. Upload tidak pernah langsung commit. Commit harus transaksional dan aman terhadap kegagalan parsial.

## 8. Manual Editor

Manual Editor harus menyajikan field berdasarkan konfigurasi:
- MATRIX: editor tabel pilihan × dimensi;
- MANUAL: field skor maksimum/pemetaan yang relevan;
- MOST_LEAST: tampilan dan validasi sesuai kontrak MOST_LEAST;
- item lain: hanya field yang relevan.

Manual Editor dan Word import memanggil domain validation/scoring contract yang sama. Jangan menggandakan aturan scoring pada JavaScript atau parser.

## 9. Hasil, laporan, dan batas akses

Redesign authoring tidak mengubah:
- hasil Psikologi tersembunyi dari peserta;
- Psikologi tidak masuk Public Live Scoring;
- official result harus berasal dari Attempt FINISHED yang sah;
- result pointer, snapshot, replacement Attempt, rescore, dan finalisasi harus konsisten;
- audit perubahan skor dan manual override wajib dipertahankan.

Kelengkapan laporan (profil dimensi, statistik, CSV/Excel export, PDF dan individual PDF) diverifikasi pada batch hasil/report tersendiri. Menghapus template Excel bukan alasan menghapus ekspor hasil Excel.

## 10. Dampak teknis yang harus diaudit sebelum implementasi

Periksa dan catat dampak pada:
- `PsychologyInstrumentService`;
- `PsychologyImportService`;
- `PsychologyScoringService`;
- `PsychologyAnswerService`;
- `PsychologyResultService`;
- manager controllers/API/routes;
- halaman dan JavaScript instrumen;
- generator DOCX;
- parser/staging/preview/commit;
- schema dan metadata existing;
- poster panduan A4;
- dokumentasi acuan dan audit.

Ketentuan:
- jangan membuat migrasi DB hanya untuk label kategori jika metadata dapat disimpan dengan pola yang sudah disetujui; tetapi jangan menyimpan metadata baru tanpa audit struktur dan validasi;
- jangan menghapus endpoint atau data tanpa pemeriksaan backward compatibility;
- endpoint Excel Psikologi harus ditutup secara eksplisit, tidak cukup menghilangkan link UI;
- data lama dan versi yang sudah dipakai Jadwal/Preparation tidak boleh berubah;
- perubahan hanya pada DRAFT/unlocked sesuai service guard;
- authorization harus berlaku pada controller dan service/API layer.

## 11. Tahapan implementasi

| Batch | Cakupan | Output |
|---|---|---|
| A | Konsolidasi kontrak, revisi dokumen, audit dampak source | Dokumen normatif dan impact map |
| B | Wizard identitas, bagian, dimensi, scoring, ringkasan | Alur persiapan instrumen terpandu |
| C | Template Word final MATRIX/MANUAL | DOCX dinamis dan ramah guru |
| D | Parser, staging, validasi, preview, commit Word-only | Import DOCX yang aman |
| E | Manual Editor parity | Dua jalur authoring dengan kontrak sama |
| F | Preflight, result/report completeness, audit lintas alur | Integrasi siap acceptance |
| G | Acceptance operator/guru dan runtime | Bukti kemudahan dan ketepatan alur |

PR #12 (Batch 5M) adalah fondasi awal, bukan wizard selesai. Pertahankan urutan stack PR #9 → #10 → #11 → #12. Branch implementasi baru harus ditargetkan/ditumpuk sesuai urutan merge yang disepakati.

## 12. Acceptance: kemudahan operator/guru

Uji penerimaan dilakukan setelah implementasi lengkap, bukan hanya berdasarkan penilaian developer.

### Skenario wajib

1. Membuat instrumen kategori Gaya dan Kebiasaan Belajar dari awal.
2. Menambahkan beberapa bagian dan jumlah butir rencana yang berbeda.
3. Menambahkan beberapa dimensi.
4. Memilih MATRIX dan memahami bahwa nilai matriks ditentukan penyusun.
5. Mengunduh DOCX dan memastikan jumlah blok sesuai rencana.
6. Mengisi MATRIX dengan tabel lengkap.
7. Membuat instrumen MANUAL dan memastikan tabel MATRIX tidak muncul.
8. Mengisi butir MOST_LEAST dengan role MOST/LEAST/IGNORE secara eksplisit, termasuk nilai LEAST negatif yang sah.
9. Mengunggah DOCX valid, melihat preview, lalu commit.
10. Mengunggah DOCX dengan matriks kosong/opsi salah/dimensi tidak dikenal dan menerima pesan yang menunjuk butir/field.
11. Memperbaiki file dan mengulangi proses tanpa kehilangan data instrumen yang sudah ada.
12. Menggunakan Manual Editor untuk membuat/mengubah butir dengan hasil validasi yang sama.
13. Memastikan template Excel tidak muncul dan endpoint Excel Psikologi tidak dapat digunakan.
14. Memastikan template/import Excel Akademik tetap berfungsi.
15. Memastikan hasil dan scoring existing tidak berubah.

### Kriteria keberhasilan

- Operator dapat menyelesaikan alur tanpa memahami JSON/database.
- Istilah yang tampil konsisten dan mudah dipahami.
- Tidak ada field teknis yang tidak relevan pada model MATRIX/MANUAL.
- Kesalahan menyebutkan lokasi butir dan komponen yang perlu diperbaiki.
- Tidak ada skor yang dihasilkan dari tebakan aplikasi.
- Jumlah langkah dan pengulangan kerja operator tidak bertambah tanpa alasan.
- Semua data yang di-commit lolos kontrak scoring dan versi.
- Source/syntax checks dan targeted runtime checks lulus.

Catat waktu penyelesaian, jumlah kesalahan, jumlah koreksi, pertanyaan operator, dan titik kebingungan. Jangan menyimpulkan usability PASS hanya dari developer review.

## 13. Batas pengujian

Pemeriksaan per batch boleh dilakukan (lint, unit/contract checks, generator/parser checks, endpoint permission checks). **Ujicoba Menyeluruh** tetap dilakukan setelah semua batch authoring dan integrasi yang disepakati selesai.

Status source-level PASS tidak boleh disebut runtime PASS. Semua laporan harus membedakan:
- source reviewed;
- syntax passed;
- targeted runtime passed;
- operator acceptance passed;
- full end-to-end acceptance passed.

## 14. Checklist implementasi

- [ ] Revisi Master Dokumen dan istilah kategori diterapkan.
- [ ] Workstyle diganti Gaya dan Kebiasaan Belajar.
- [ ] Template Excel Psikologi tidak tersedia di UI maupun endpoint.
- [ ] Wizard identitas instrumen selesai.
- [ ] Wizard susunan bagian selesai.
- [ ] Wizard dimensi selesai.
- [ ] Wizard konfigurasi scoring selesai.
- [ ] Ringkasan instrumen selesai.
- [ ] DOCX MATRIX menampilkan matriks kosong lengkap per butir.
- [ ] DOCX MANUAL tidak menampilkan matriks MATRIX.
- [ ] Generator DOCX menggunakan konfigurasi versi yang benar.
- [ ] Parser DOCX menjaga normalized contract.
- [ ] Staging, validasi, preview, exclude/fix, dan commit diuji.
- [ ] Manual Editor parity selesai.
- [ ] Preflight dan publication guards tetap benar.
- [ ] Poster A4 dan panduan operator diperbarui.
- [ ] Hasil/report dan access boundary diaudit.
- [ ] Operator acceptance dicatat.
- [ ] Ujicoba Menyeluruh dilakukan paling akhir.

---

**Prinsip penutup:** CBT-HERO memudahkan proses administrasi dan teknis penyusunan instrumen, tetapi keputusan psikometri tetap menjadi tanggung jawab penyusun instrumen yang kompeten. Aplikasi tidak mengarang nilai, bobot, norma, atau interpretasi.
