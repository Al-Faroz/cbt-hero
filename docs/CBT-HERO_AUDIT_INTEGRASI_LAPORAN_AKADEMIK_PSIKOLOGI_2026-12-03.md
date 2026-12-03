# CBT-HERO — Audit Integrasi Laporan Akademik–Psikologi

Tanggal: 3 Desember 2026  
Branch: `feat/batch-5j-psychology-scoring-completion`  
PR: #9 — Batch 5J Psychology Scoring Completion

## Tujuan

Memastikan hasil Psikologi tidak masuk ke rekap/ekspor Akademik, hasil Akademik tidak dibaca sebagai hasil Psikologi, dan kedua domain tetap menggunakan sumber skor serta kontrak laporan masing-masing.

## Temuan dan pemeriksaan

### 1. Klasifikasi snapshot

`ResultSnapshotService::create()` menetapkan `result_type` dari identitas Attempt:
- Attempt dengan `psych_instrument_id` menghasilkan `PSYCHOLOGY`.
- Attempt tanpa `psych_instrument_id` menghasilkan `ACADEMIC`.

Hasil Psikologi juga menyimpan rincian dimensi pada `psych_dimension_result`. Jalur snapshot memakai satu pointer resmi, tetapi setiap pembaca laporan wajib memeriksa `result_type` dan konteks Jadwal.

### 2. Laporan hasil Akademik dan ekspor

`HasilUjianService` menjadi sumber untuk daftar, detail, filter, dan baris ekspor hasil Akademik. Audit menemukan bahwa query utama dan beberapa query opsi filter sebelumnya hanya memeriksa `result_type = ACADEMIC`, belum sekaligus membatasi Jadwal non-Psikologi.

Perbaikan pada audit ini:
- Semua query opsi Kegiatan, Jadwal, Mapel, dan Rombel membatasi `rootj.psych_instrument_id IS NULL`.
- Query dasar daftar/detail/ekspor juga membatasi `rootj.psych_instrument_id IS NULL`.
- Ekspor XLSX/printable hasil Akademik menggunakan `HasilUjianService::exportRows()`, sehingga mewarisi batas yang sama.

### 3. Rekap Nilai Akademik

`RekapNilaiService::matrix()` sudah membatasi kolom dan baris hasil dengan dua syarat: Jadwal non-Psikologi dan snapshot `ACADEMIC`. Query opsi Kegiatan juga sudah memiliki kedua batas tersebut.

Audit menemukan opsi filter Rombel belum join ke Jadwal dan belum menerapkan batas Jadwal non-Psikologi. Perbaikan menambahkan join root Jadwal serta `rootj.psych_instrument_id IS NULL`. Ekspor Rekap menggunakan hasil `matrix()`, sehingga tidak membuat jalur query skor tersendiri.

### 4. Laporan dan ekspor Psikologi

`PsychologyResultService` memiliki jalur terpisah:
- Daftar hasil membaca pointer resmi dengan `result_type = PSYCHOLOGY`.
- Ekspor CSV hanya membaca snapshot Psikologi.
- Detail hasil mensyaratkan snapshot Psikologi, konteks Kegiatan PSIKOLOGIS, dan pointer resmi yang cocok dengan Attempt.
- Versi instrumen Attempt diperiksa terhadap versi Jadwal utama. Ketidakcocokan menahan skor dari ringkasan atau membatalkan ekspor.
- Statistik ringkasan bersifat deskriptif; bukan norma atau diagnosis.
- Nilai normalisasi, population key, norma, interpretasi, dan skor dimensi diambil dari payload/snapshot hasil serta data dimensi yang terikat pada snapshot.

### 5. Batas laporan Analisis Soal dan Live Scoring

`AnalisisSoalService` memerlukan Jadwal akademik (root, non-Psikologi) dan membaca snapshot `ACADEMIC`. Daftar opsi Jadwal juga membatasi `psych_instrument_id IS NULL`. Ini menjaga analisis butir akademik tetap berada pada model soal dan formula Akademik.

Pemeriksaan sebelumnya pada batas Live Scoring juga memastikan Jadwal Psikologi tidak masuk ke publikasi skor langsung Akademik.

### 6. Sumber identitas peserta dan filter

Kedua domain mengambil identitas dari snapshot Attempt (nomor peserta, nama, rombel), bukan menggabungkan formula atau tabel skor. Pengelompokan laporan Akademik menggunakan peserta-kegiatan dan root Jadwal; laporan Psikologi menggunakan root Jadwal dan pointer resmi peserta. Filter Rombel merupakan filter tampilan/ekspor, bukan pengubah sumber skor.

## Perubahan kode dalam audit ini

- `app/Services/HasilUjianService.php`
  - Menambahkan pembatas Jadwal non-Psikologi pada query dasar dan seluruh query opsi Akademik.
- `app/Services/RekapNilaiService.php`
  - Menambahkan pembatas Jadwal non-Psikologi pada opsi Rombel.

## Status

- [x] Pemisahan snapshot melalui `result_type`.
- [x] Daftar/detail/ekspor hasil Akademik dibatasi ke Jadwal non-Psikologi.
- [x] Rekap Nilai dan opsi filternya dibatasi ke Jadwal non-Psikologi.
- [x] Laporan dan ekspor Psikologi menggunakan jalur `PSYCHOLOGY` terpisah.
- [x] Pemeriksaan konsistensi versi instrumen Psikologi pada hasil dan ekspor.
- [x] Analisis Soal Akademik tetap dibatasi ke Jadwal akademik.
- [ ] Uji runtime dengan fixture campuran Jadwal Akademik dan Psikologi.
- [ ] Uji ekspor XLSX/CSV dengan membuka hasil file dan membandingkan baris.
- [ ] Uji browser untuk filter Kegiatan/Jadwal/Mapel/Rombel dan hak akses.

## Kesimpulan

Secara statis, kontrak pemisahan laporan Akademik dan Psikologi sudah konsisten setelah hardening query opsi dan query dasar hasil Akademik. Tidak ditemukan jalur ekspor Akademik yang sengaja menggabungkan skor atau norma Psikologi. Pengujian runtime dan pemeriksaan file hasil ekspor masih menjadi prasyarat sebelum audit ini dinyatakan PASS operasional.

Tidak ada migrasi SQL baru pada audit ini.
