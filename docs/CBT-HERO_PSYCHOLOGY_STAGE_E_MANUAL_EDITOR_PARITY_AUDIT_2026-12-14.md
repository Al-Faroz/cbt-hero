# Tahap E — Manual Editor Parity

Tanggal: 14 Desember 2026  
Acuan utama: `docs/CBT-HERO_DOKUMEN_ACUAN_UTAMA.md` v1.6  
Acuan turunan: `docs/CBT-HERO_PSYCHOLOGY_AUTHORING_REDESIGN_SPEC.md`  
Baseline: `main` setelah PR #38 / Stage D merge  
Branch: `feat/psychology-manual-editor-parity-stage-e`

## Temuan source

1. Manual Editor dan Word Import mempunyai validasi terpisah. Manual Editor sebelumnya belum memeriksa kelengkapan seluruh tuple opsi × dimensi, keunikan tuple, cakupan alokasi dimensi, serta kesesuaian skor maksimum teoretis.
2. Editor MOST_LEAST membuat dua baris (MOST dan LEAST) untuk setiap tuple opsi × dimensi. Ini bertentangan dengan kontrak Stage D: satu tuple hanya memiliki satu role MOST, LEAST, atau IGNORE.
3. Petunjuk UI menyebut alokasi dimensi opsional, padahal kontrak Word Import mewajibkan setiap dimensi versi dicantumkan tepat sekali dan total bobot 100%, termasuk model MANUAL.
4. Jalur reviseItem memakai validasi domain yang sama lemahnya dengan createItem; karena itu keduanya harus melewati validator kontrak yang sama.

## Perbaikan

- Menambahkan `PsychologyItemContractValidator` sebagai validator normalized item contract.
- `PsychologyInstrumentService::createItem` dan `reviseItem` kini memanggil validator yang sama sebelum menulis item/revisi.
- `PsychologyImportService::validate` juga memanggil validator yang sama setelah kode dimensi DOCX dipetakan ke ID dimensi versi.
- MATRIX memerlukan tepat satu baris untuk setiap kombinasi opsi × dimensi; tuple duplikat ditolak.
- MANUAL menolak score matrix dan tetap mewajibkan alokasi seluruh dimensi dengan total 100%.
- MOST_LEAST memakai satu role eksplisit per tuple: MOST, LEAST, atau IGNORE. Sesuai guard Answer Sync yang sudah ada, setiap opsi tetap harus memiliki role MOST dan LEAST pada dimensi yang berbeda; tidak ada dua role pada tuple yang sama. Poin LEAST negatif tetap sah; tidak ada clamp atau komplemen.
- Skor maksimum MATRIX diverifikasi terhadap maksimum teoretis, termasuk aturan MOST_LEAST dan reverse scoring yang telah berlaku.
- Reverse scoring tingkat item hanya diperbolehkan pada SINGLE_CHOICE; model MANUAL dan MOST_LEAST tidak menggunakannya. Role REVERSE pada matriks dibatasi pada SINGLE_CHOICE agar tidak melampaui guard Answer Sync yang ada; tipe V1 yang tersedia di UI tidak menawarkan SINGLE_CHOICE.
- Editor MOST_LEAST menampilkan satu pilihan role per tuple dan tidak lagi membuat dua tuple role untuk opsi-dimensi yang sama.
- Petunjuk UI menjelaskan alokasi dimensi wajib untuk MATRIX dan MANUAL.

## Batas

- Tidak ada perubahan schema/migrasi database.
- Tidak mengubah runtime peserta, Answer Sync, Preparation, scoring runtime, Result Snapshot, finalisasi, official result pointer, atau laporan.
- Tidak mengubah template/import Excel Akademik; Psychology V1 tetap Word DOCX saja.
- Perubahan item tetap tunduk pada DRAFT/unlocked dan audit revision existing.

## Pengujian

Unit contract tests ditambahkan untuk:
- MATRIX valid, tuple hilang, tuple duplikat, dan alokasi dimensi tidak lengkap;
- MANUAL tanpa matrix serta penolakan matrix pada MANUAL;
- MOST_LEAST dengan LEAST negatif dan larangan reverse scoring;
- reverse scoring hanya pada SINGLE_CHOICE;
- item TEXT/MANUAL tanpa opsi dan matrix dengan alokasi dimensi lengkap;
- kontrak UI MOST_LEAST satu role eksplisit per tuple.

## Hasil CI PR #39

Commit head terverifikasi: `a1bb3313f0a1b10fea4721fa5f0a841ddc310ec8`

- PHP 8.2 lint + JavaScript syntax + regression tests: PASS.
- PHP 8.3 lint + JavaScript syntax + regression tests: PASS.
- PHPUnit Psychology unit acceptance PHP 8.2: PASS (32 tests, 167 assertions).
- PHPUnit Psychology unit acceptance PHP 8.3: PASS (32 tests, 166 assertions).
- Batch 5G regression + full unit suite PHP 8.2: PASS (60 tests, 436 assertions).
- Batch 5G regression + full unit suite PHP 8.3: PASS (60 tests, 435 assertions).
- MariaDB 10.4 Psychology versioning migration/runtime: PASS.
- MariaDB 10.4 ordered migrations + Psychology runtime acceptance: PASS, termasuk MOST_LEAST negative LEAST preflight.

Browser/operator acceptance belum dilakukan dan tidak diklaim.
