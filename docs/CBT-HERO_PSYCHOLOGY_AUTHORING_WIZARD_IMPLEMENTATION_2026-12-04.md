# CBT-HERO — Catatan Implementasi Wizard Authoring Psikologi

**Tanggal:** 4 Desember 2026  
**Batch:** 5O — Fondasi Wizard Authoring  
**Baseline:** Master Dokumen v1.6 dan `CBT-HERO_PSYCHOLOGY_AUTHORING_REDESIGN_SPEC.md`  
**Status:** IN PROGRESS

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

### 2.2 File yang berubah

- `app/Services/PsychologyInstrumentService.php`
- `app/Views/manager/psychology/instruments.php`
- `assets/js/manager-psychology-instruments.js`

## 3. Batas status — belum boleh dianggap selesai

Perubahan di atas baru menyelesaikan fondasi identitas. Belum berarti seluruh Wizard 8 tahap selesai.

Belum selesai:
- navigasi wizard terpadu dan indikator tahap;
- edit identitas yang aman pada versi DRAFT/unlocked;
- pengelolaan Bagian sebagai langkah wizard dengan ringkasan planned count;
- pengelolaan Dimensi sebagai langkah wizard;
- pemilihan MATRIX/MANUAL sebagai konfigurasi versi yang konsisten dan penjelasan kontekstual;
- ringkasan kesiapan yang menautkan masalah ke tahap terkait;
- Template Word dinamis berdasarkan konfigurasi;
- penutupan endpoint Excel Psikologi;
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

1. Jadikan Bagian dan Dimensi sebagai tahap wizard yang saling terhubung tanpa mengganti kontrak service yang sudah ada.
2. Tambahkan tahap konfigurasi penskoran dan ringkasan instrumen.
3. Pastikan navigasi antar tahap mempertahankan data yang sudah tersimpan.
4. Lanjutkan Batch C untuk generator Template Word MATRIX/MANUAL.
5. Lanjutkan Batch D untuk Word-only import dan penutupan endpoint Excel Psikologi.
6. Lanjutkan parity Manual Editor, preflight, dan acceptance sesuai dokumen redesign.

**Prinsip:** jangan mengubah scoring engine, Answer Sync, Attempt, Preparation, result snapshot, official result pointer, atau aturan finalisasi sebagai bagian dari pekerjaan UI wizard ini.
