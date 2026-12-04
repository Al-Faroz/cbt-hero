# CBT-HERO — Catatan Implementasi Wizard Authoring Psikologi

**Tanggal:** 4 Desember 2026  
**Batch:** 5O — Fondasi Wizard Authoring  
**Baseline:** Master Dokumen v1.6 dan `CBT-HERO_PSYCHOLOGY_AUTHORING_REDESIGN_SPEC.md`  
**Status:** IN PROGRESS — dua sub-langkah authoring telah diimplementasikan; generator/import backend masih tersisa

Dokumen ini mencatat implementasi aktual agar pekerjaan lanjutan dapat diteruskan tanpa mengulang audit atau menganggap bagian yang belum dibuat sudah selesai.

## 1. Posisi branch

- Branch: `feat/psychology-authoring-wizard`
- Parent: `feat/psychology-authoring-redesign-spec` (PR #13)
- Stack tetap mengikuti PR #9 → #10 → #11 → #12 → #13 → Batch 5O.
- PR #13 dan seluruh parent tetap Draft/belum merge; jangan merge Batch 5O mendahului parent.

## 2. Perubahan yang sudah dibuat

### 2.1 Identitas instrumen

Form pembuatan instrumen sekarang meminta:
- Nama Instrumen;
- Kategori Instrumen;
- Tujuan/Kegunaan Instrumen;
- Model Penskoran;
- Catatan opsional.

Kategori yang diterima service:
- `KEPRIBADIAN` — Kepribadian;
- `MINAT` — Minat;
- `SIKAP` — Sikap;
- `MOTIVASI` — Motivasi;
- `GAYA_KEBIASAAN_BELAJAR` — Gaya dan Kebiasaan Belajar.

Service menolak kategori di luar daftar tersebut dan mewajibkan tujuan instrumen. Kategori dan tujuan disimpan pada `psych_instrument_version.config_json.identity`, bukan kolom baru, sehingga tidak memerlukan migration. Metadata berada pada versi dan mengikuti mekanisme copy `config_json` saat membuat versi baru.

Daftar instrumen menampilkan label kategori. Detail versi mengembalikan metadata identitas terurai untuk dipakai UI lanjutan.

### 2.2 Wizard struktur dan ringkasan

UI authoring kini memiliki navigasi empat tahap pada halaman yang sama:
1. Bagian — memakai form dan service penyimpanan bagian yang sudah ada.
2. Dimensi — memakai form dan service dimensi yang sudah ada.
3. Penskoran — menampilkan pengaturan normalisasi versi; pilihan model MATRIX/MANUAL tetap ditetapkan saat membuat instrumen.
4. Ringkasan — menampilkan identitas, jumlah bagian/dimensi, rencana butir, jumlah item yang telah dibuat, model penskoran, serta checklist struktur dasar.

Panel impor Word dan Editor Manual baru ditampilkan pada tahap Ringkasan, setelah pengguna menyelesaikan pengaturan struktur. Navigasi tahap tidak mengganti API/service atau mengubah kontrak scoring.

### 2.3 Word-only pada antarmuka

- Menghapus tautan Template Excel dari UI authoring Psikologi.
- Menghapus panel penjelasan teknis Excel/JSON dari halaman operator.
- File picker hanya menerima `.docx`, dan JavaScript menolak ekstensi selain `.docx`.
- Ini baru penutupan jalur pada UI/client. Endpoint XLSX server-side masih harus ditutup pada langkah backend tersendiri; jangan menganggap endpoint sudah dinonaktifkan.

### 2.4 File yang berubah

- `app/Services/PsychologyInstrumentService.php`
- `app/Views/manager/psychology/instruments.php`
- `assets/js/manager-psychology-instruments.js`
- `docs/CBT-HERO_PSYCHOLOGY_AUTHORING_WIZARD_IMPLEMENTATION_2026-12-04.md`

## 3. Batas status — belum boleh dianggap selesai

Perubahan di atas baru menyelesaikan fondasi identitas. Belum berarti seluruh Wizard 8 tahap selesai.

Belum selesai:
- edit identitas yang aman pada versi DRAFT/unlocked;
- konfigurasi scoring lanjutan yang lebih lengkap (saat ini tahap Penskoran mengatur normalisasi; MATRIX/MANUAL dipilih saat pembuatan instrumen);
- ringkasan kesiapan yang menautkan setiap masalah langsung ke tahap perbaikan;
- Template Word dinamis berdasarkan konfigurasi;
- penutupan endpoint Excel Psikologi di sisi server (UI/client sudah Word-only);
- parity Manual Editor;
- acceptance operator/guru.

## 4. Pemeriksaan yang masih wajib

Sebelum menyatakan Batch 5O selesai:
1. PHP lint untuk service dan controller terkait.
2. JavaScript syntax check.
3. Verifikasi `config_json` memang tersedia pada tabel `psych_instrument_version` di baseline schema dan SQL aktual.
4. Uji create dengan setiap kategori valid.
5. Uji penolakan kategori tidak dikenal dan tujuan kosong.
6. Uji list/detail menampilkan metadata dengan benar.
7. Uji createVersion mempertahankan metadata identity dan konfigurasi scoring yang sudah ada.
8. Pastikan versi lama yang belum memiliki `identity` tetap dapat dibaca tanpa error.
9. Pastikan versi terkunci tidak dapat diubah oleh langkah edit identitas yang akan ditambahkan.

Pemeriksaan source yang dilakukan belum merupakan runtime test atau acceptance test.

## 5. Urutan pengerjaan berikutnya

1. Tambahkan edit identitas yang hanya menerima versi DRAFT/unlocked.
2. Tingkatkan ringkasan agar setiap masalah dapat mengarahkan operator ke tahap perbaikannya.
3. Implementasikan generator Template Word MATRIX/MANUAL sesuai struktur Bagian dan Dimensi.
4. Tutup endpoint XLSX Psikologi di server dan audit parser agar Word menjadi satu-satunya import V1.
5. Lanjutkan parity Manual Editor, preflight, dan acceptance sesuai dokumen redesign.

**Prinsip:** jangan mengubah scoring engine, Answer Sync, Attempt, Preparation, result snapshot, official result pointer, atau aturan finalisasi sebagai bagian dari pekerjaan UI wizard ini.

## Lanjutan Batch 5O — dua pekerjaan berikutnya

### Identitas versi DRAFT
- Endpoint `PUT /manager/api/psychology/versions/{id}/identity` tersedia untuk memperbarui kategori resmi dan tujuan/kegunaan instrumen.
- Service mengunci baris versi saat transaksi, hanya menerima status `DRAFT` dengan `locked_at IS NULL`, mempertahankan konfigurasi lain di `config_json`, dan mencatat audit.
- Ringkasan wizard menampilkan form edit identitas selama versi masih dapat diedit.

### Ringkasan dan perbaikan terarah
- Setiap pemeriksaan struktur yang belum terpenuhi memiliki aksi **Perbaiki**.
- Aksi diarahkan ke tahap Bagian atau Dimensi yang tepat; identitas diarahkan ke form edit identitas.
- Ringkasan tetap menyatakan kesiapan struktur dasar, bukan klaim bahwa seluruh instrumen sudah lolos preflight/publikasi.

### Template Word dinamis
- Blok per butir tetap mengikuti jumlah rencana pada setiap Bagian dan batas 200 butir.
- Kode Bagian, Kode Butir, format awal berdasarkan cara menjawab Bagian, urutan, dan skor awal diisi otomatis sebagai nilai awal yang dapat diedit.
- Konteks versi, bagian, dimensi, serta petunjuk MATRIX/MANUAL disesuaikan dengan konfigurasi versi.
- Petunjuk MOST_LEAST menegaskan matriks diisi untuk Most; skor Least dihitung engine sebagai komplemen. Model MANUAL mengosongkan matriks.
- Nilai matriks tidak pernah ditebak atau diisi otomatis oleh generator.

### Status verifikasi
- Perubahan sudah ditulis ke branch PR #14 dan diperiksa secara statis pada potongan sumber.
- PHP lint, JavaScript syntax check, DOCX generation/round-trip parsing, pengujian transaksi identitas, dan acceptance UI belum dijalankan. PR tetap Draft.
