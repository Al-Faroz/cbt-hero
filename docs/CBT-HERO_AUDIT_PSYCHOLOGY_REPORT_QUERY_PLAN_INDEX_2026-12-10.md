# CBT-HERO — Audit Query Plan & Indeks Laporan Psikologi

Tanggal: 10 Desember 2026  
Branch: `feat/psychology-report-exports-spec`  
Target database: MariaDB 10.4.32 (sesuai dump lokal 10 Desember 2026)

## Temuan berbasis source dan dump

1. Query pemeriksaan Attempt FINISHED terbaru memfilter:
   - outer: `root_jadwal_id + status`;
   - correlated lookup: `root_jadwal_id + peserta_kegiatan_id + status`.
2. Dump lokal dan schema baseline sebelumnya hanya memiliki:
   - `idx_attempt_root_participant(root_jadwal_id, peserta_kegiatan_id)`;
   - `uq_attempt_number(root_jadwal_id, peserta_kegiatan_id, attempt_no)`.
   Kedua indeks tersebut tidak menempatkan `status` sebagai key part. Query masih dapat memakai prefix root/membership, tetapi filter status tidak seluruhnya terlayani indeks.
3. Antrean koreksi memakai `attempt_response(attempt_id, scoring_state)`; indeks ini sudah cocok untuk lookup response setelah Attempt ditemukan.
4. Official report lookup memakai `official_result_pointer(root_jadwal_id, peserta_kegiatan_id)`; unique index sudah sesuai.
5. Snapshot latest-version memakai `result_snapshot(attempt_id, snapshot_version)`; unique index sudah sesuai.
6. Dimension result memakai `psych_dimension_result(result_snapshot_id, psych_dimension_id)`; filter snapshot sudah terindeks. Sort `sort_order` masih berpotensi filesort, tetapi batch maksimum 500 snapshot dan belum ada bukti bahwa indeks tambahan akan memberi manfaat.

## Perbaikan

Ditambahkan indeks:

```sql
attempt(root_jadwal_id, status, peserta_kegiatan_id)
```

Indeks ini melayani filter root + FINISHED pada outer scan, sekaligus root + FINISHED + membership pada correlated lookup dan antrean Attempt untuk laporan. Primary key InnoDB tersedia sebagai suffix implisit pada secondary index untuk membantu lookup nilai MAX(id).

Perubahan sinkron:
- `docs/CBT-HERO_SCHEMA_v1.0.sql`
- `docs/CBT-HERO_DATABASE_ERD_FINAL.md`
- `docs/CBT-HERO_PHASE_5P_QUERY_PLAN_INDEX_UPGRADE_2026-12-10.sql`

Upgrade SQL hanya menambah satu indeks dan menggunakan `ADD INDEX IF NOT EXISTS`; jalankan setelah backup. Tidak ada perubahan data.

## Status EXPLAIN

Belum dapat dinyatakan PASS. Dump lokal berisi 0 Attempt, 0 Attempt Response, 0 Result Snapshot, 0 Official Result Pointer, dan 0 Dimension Result. Karena tabel hasil kosong, EXPLAIN lokal tidak dapat menguji distribusi kardinalitas dan performa pada beban nyata. Source repository juga tidak menyediakan koneksi ke MariaDB lokal.

Script read-only:
- `docs/CBT-HERO_PSYCHOLOGY_REPORT_QUERY_PLAN_DIAGNOSTICS_READONLY_2026-12-10.sql`

Script menjalankan SHOW INDEX dan EXPLAIN FORMAT=JSON untuk:
- missing official pointer;
- pending scoring queue;
- official pointer report;
- dimension result lookup.

## Kriteria audit lanjutan

Setelah indeks diterapkan pada DB lokal dan tersedia data uji yang representatif:
- pastikan key yang dipilih untuk tabel `attempt` adalah `idx_attempt_root_status_membership` pada query missing pointer/pending queue;
- pastikan `uq_official_result` atau prefix uniknya dipakai untuk pointer lookup;
- pastikan `uq_result_snapshot_version` dipakai untuk latest snapshot per Attempt;
- pastikan `idx_response_scoring` atau `uq_attempt_response` dipakai sesuai join order antrean;
- catat `rows`, `filtered`, `Extra`, dan estimasi biaya sebelum menambah indeks lain;
- jangan menambah indeks sort dimensi tanpa bukti EXPLAIN dan pengukuran.

## Kesimpulan

Gap indeks Attempt untuk filter status telah diperbaiki pada schema baseline dan disediakan upgrade SQL. Kesesuaian rencana eksekusi aktual serta performa pada data representatif masih menunggu hasil EXPLAIN dari MariaDB lokal; belum diklaim PASS.


## Audit lanjutan — batch query ringkasan dimensi dan memory XLSX

### Perbaikan source
- Query statistik dimensi pada halaman daftar sebelumnya mengirim seluruh ID snapshot COMPLETE (maksimum 10.000) ke satu `WHERE IN`.
- Query kini dipecah menjadi batch maksimum 500 snapshot, konsisten dengan pola export CSV/XLSX.
- Hasil setiap batch langsung digabung ke accumulator statistik per dimensi; array hasil query batch dilepas sebelum batch berikutnya.
- Tetap memakai indeks unik `psych_dimension_result(result_snapshot_id, psych_dimension_id)`; tidak perlu indeks baru untuk perubahan ini.

### Refactor memory XLSX — tahap 2
- XLSX tidak lagi memanggil `exportCsv()`; CSV string penuh tidak menjadi perantara.
- Query official pointer dibaca per halaman 200 peserta dengan urutan stabil rombel, nomor peserta, lalu ID pointer.
- Skor dimensi diambil hanya untuk snapshot pada halaman aktif, dengan `WHERE IN` yang dibatasi 500 ID; map skor dilepas setelah halaman selesai.
- Baris Ringkasan dan Dimensi dihasilkan sebagai Generator/iterable. Tidak dibuat array seluruh baris workbook.
- XML worksheet ditulis bertahap ke file sementara; ZIP menggunakan `ZipArchive::addFile`.
- Workbook disimpan sebagai file sementara dan controller menggunakan mekanisme download file CI4, bukan `file_get_contents` seluruh XLSX menjadi response body.
- File hasil dihapus pada shutdown setelah response dikirim; file worksheet sementara dibersihkan setelah ZIP ditutup.
- Format dua sheet, inline string, escaping XML, numeric cell, freeze header, dan auto-filter dipertahankan.
- Endpoint CSV tetap menghasilkan string CSV penuh; pembatasan ini hanya pada jalur XLSX.

### Batas refactor dan risiko tersisa
- Query memakai pagination LIMIT/OFFSET 200, bukan keyset. Dengan batas 50.000 peserta, jumlah halaman maksimum 250; EXPLAIN perlu memastikan biaya offset masih dapat diterima pada volume nyata.
- Pengambilan halaman dilakukan dua kali (sekali per sheet), sehingga data yang berubah selama proses export berpotensi menghasilkan perbedaan antar-sheet. Untuk dataset final yang stabil ini diharapkan jarang, tetapi snapshot konsistensi lintas halaman belum dijamin oleh transaksi read snapshot.
- Map skor dibatasi pada halaman aktif, tetapi ukuran halaman dikalikan jumlah dimensi masih menentukan peak memory.
- Batas 50.000 peserta dan 100.000 baris Dimensi tetap dipertahankan. Ini guard jumlah data, bukan jaminan RAM aman untuk semua hosting.
- Pengukuran peak memory dan uji volume representatif tetap wajib sebelum mempertimbangkan kenaikan batas.

### Status
Tahap 2 streaming XLSX end-to-end pada jalur file telah masuk source. Quality Gate untuk commit terbaru sedang berjalan. Pengukuran peak memory, EXPLAIN aktual, dan uji export pada volume besar belum dilakukan.

## Audit konsistensi snapshot lintas-sheet XLSX (10 Desember 2026)
- Temuan: generator Ringkasan dan Dimensi sebelumnya menjalankan dua traversal query terpisah tanpa snapshot transaksi bersama. Perubahan official pointer, snapshot terbaru, atau hasil dimensi di antara traversal dapat membuat dua sheet menggambarkan keadaan berbeda.
- Perbaikan source: export memulai transaksi dengan isolation level REPEATABLE READ sebelum membaca Jadwal, pointer, snapshot, dan skor dimensi. Kedua generator lazy memakai koneksi/transaksi yang sama; transaksi baru di-commit setelah workbook selesai ditulis. Jalur validasi awal dan exception melakukan rollback.
- Dampak: kedua sheet menggunakan consistent read view yang sama pada tabel InnoDB, tanpa menampung seluruh dataset di RAM. Transaksi baca dapat bertahan selama pembuatan XLSX; ini trade-off untuk konsistensi dan perlu dipantau pada dataset produksi.
- Batas verifikasi: belum ada DB fixture/concurrency test untuk membuktikan perilaku engine dan storage engine aktual. Jaminan REPEATABLE READ bergantung pada tabel sumber yang menggunakan InnoDB; tabel non-transactional tidak ikut snapshot. Belum ada pengukuran durasi transaksi/undo history pada dataset representatif.

## Audit konsistensi snapshot export CSV (10 Desember 2026)
- Temuan: export CSV sebelumnya membaca Jadwal, pemeriksaan missing pointer, official pointer/snapshot, dan skor dimensi tanpa satu consistent read view. Perubahan pointer atau snapshot di tengah query dapat membuat isi file berasal dari keadaan database yang berbeda.
- Perbaikan source: export CSV kini memulai transaksi REPEATABLE READ sebelum query Jadwal. Semua query validasi pointer, snapshot terbaru, dan skor dimensi berjalan pada transaksi/koneksi yang sama. Transaksi di-commit hanya setelah CSV lengkap dan audit export berhasil; seluruh return validasi, exception, dan kegagalan commit menjalankan rollback.
- Stream sementara ditutup pada jalur sukses maupun gagal. Exception internal menghasilkan error 500 generik; file CSV tidak dikembalikan jika proses gagal.
- Tahap streaming/memory: hasil pointer dihitung terlebih dahulu dan dibatasi maksimum 50.000 peserta. Baris kemudian dibaca per halaman 200 peserta dengan urutan stabil (rombel, nomor peserta, ID pointer); validasi integritas tetap dilakukan untuk setiap baris.
- Skor dimensi hanya diambil untuk snapshot pada halaman aktif, dengan IN-list maksimum 500 ID. Array hasil, ID snapshot, dan map skor dilepas setelah halaman ditulis.
- CSV ditulis langsung ke file sementara (termasuk BOM UTF-8 dan header yang sama); tidak lagi memakai php://temp, stream_get_contents(), atau satu string CSV penuh di RAM. Controller mengirim file melalui response download CI4, menetapkan no-store/private dan nosniff, lalu menghapus file pada shutdown. File sementara juga dihapus pada jalur gagal/rollback.
- Format, urutan kolom, urutan peserta, csvSafe/formula-injection protection, nilai kosong, dan label status dipertahankan. Tie-breaker ID pointer ditambahkan agar pagination deterministik.
- Batas: pagination masih LIMIT/OFFSET (maksimum 250 halaman), bukan keyset. Peak memory kini dibatasi oleh satu halaman peserta × jumlah dimensi ditambah metadata dimensi dan buffer driver DB; dimensi instrumen tetap harus dibatasi secara operasional.
- Transaksi REPEATABLE READ tetap terbuka selama seluruh proses pembuatan file dan audit log. Ini menjaga konsistensi lintas halaman, tetapi dapat memperpanjang umur read view/undo history pada export besar.
- Verifikasi CI, download end-to-end, concurrency berbasis MariaDB representatif, dan pengukuran peak memory masih menunggu. Konsistensi bergantung pada tabel sumber menggunakan InnoDB.


## Audit batas memory export berdasarkan jumlah dimensi (11 Desember 2026)

### Temuan
- Batas halaman tetap 200 peserta belum mengendalikan jumlah baris skor dimensi yang dibaca ke PHP. Beban aktual sebanding dengan peserta per halaman × jumlah dimensi, sehingga instrumen berdimensi banyak dapat membuat map skor membesar walaupun batas peserta dipatuhi.
- Query skor dimensi sebelumnya mengambil seluruh baris untuk snapshot pada halaman aktif, termasuk baris dimensi yang tidak termasuk versi instrumen yang sedang diekspor.
- CSV memiliki 13 kolom tetap dan 4 kolom per dimensi. File yang melebihi 16.384 kolom tidak dapat dibuka sebagai satu worksheet Excel secara utuh.

### Perbaikan source
- Ukuran halaman CSV dan XLSX kini adaptif: maksimum 200 peserta dan target maksimum 10.000 pasangan peserta-dimensi per halaman; rumus `max(1, min(200, floor(10000 / jumlah_dimensi)))`.
- Query `psych_dimension_result` dibatasi hanya pada ID dimensi yang tercatat pada versi instrumen aktif. Ini mencegah baris dimensi asing/korup memperbesar map skor export.
- CSV ditolak dengan HTTP 413 jika jumlah kolom melebihi batas worksheet Excel 16.384 kolom. Batas ini sesuai struktur CSV: 13 kolom tetap + 4 kolom per dimensi.
- Batas peserta 50.000, urutan kolom, urutan peserta, dan struktur output yang sudah ada tetap dipertahankan.

### Pengujian dan batas verifikasi
- Unit test mencakup ukuran halaman untuk 0, 50, 100, 10.000, dan 20.000 dimensi; serta batas lebar CSV pada 4.092 dan 4.093 dimensi.
- Batas 10.000 adalah pengendali jumlah record skor dimensi yang dimuat per halaman, bukan jaminan angka peak memory absolut. Payload snapshot, metadata dimensi, buffer driver database, ukuran teks interpretasi, serta runtime PHP masih memengaruhi RAM.
- Pengukuran peak memory, EXPLAIN aktual, dan export end-to-end pada MariaDB lokal representatif tetap belum dapat dinyatakan PASS tanpa data Attempt/Result yang memadai.


## Audit payload snapshot untuk export CSV/XLSX (11 Desember 2026)

### Temuan
- Query halaman export CSV dan XLSX sebelumnya memilih seluruh kolom `result_snapshot.payload_json`, padahal laporan hanya memakai enam atribut: status normalisasi, formula normalisasi, skor normalisasi total, kunci populasi, kategori norma total, dan interpretasi norma total.
- Payload snapshot dapat memuat metadata/hasil lain yang tidak dibutuhkan laporan. Mengambil seluruh LONGTEXT/JSON menambah transfer database dan pemakaian memory per halaman.

### Perbaikan
- Query export CSV dan XLSX sekarang mengambil hanya enam atribut laporan dengan `JSON_EXTRACT` dan `JSON_UNQUOTE` di MariaDB.
- Setiap ekstraksi dilindungi `JSON_VALID`; payload tidak valid diperlakukan sebagai atribut kosong, mengikuti perilaku `json_decode` lama yang menghasilkan nilai fallback.
- Service membentuk struktur payload ringkas dari alias kolom tersebut; logika status normalisasi dan format laporan tetap memakai struktur yang sama.
- Unit test memverifikasi pemetaan keenam atribut dan fallback payload kosong.

### Batas
- Database tetap harus membaca dokumen JSON untuk mengekstrak path yang diminta; optimasi ini mengurangi data yang dikirim ke PHP, bukan biaya baca fisik seluruh dokumen di storage.
- Belum ada pengukuran byte transfer, peak memory, atau EXPLAIN aktual pada MariaDB lokal dengan data representatif. Belum boleh menyimpulkan angka penghematan RAM/performa sebelum pengukuran.


## Audit pagination export CSV/XLSX (11 Desember 2026)

### Temuan
- Export CSV dan dua worksheet XLSX sebelumnya menggunakan `LIMIT page_size OFFSET n`. Pada halaman akhir, database tetap harus melewati baris yang sudah dilewati sehingga biaya paging membesar seiring bertambahnya jumlah peserta.
- Urutan resmi laporan adalah `rombel_snapshot ASC, nomor_peserta_snapshot ASC, official_result_pointer.id ASC`. Nomor peserta bersifat nullable; keyset harus mempertahankan urutan NULL lebih dahulu sesuai perilaku MariaDB ASC dan memakai ID pointer sebagai tie-breaker.

### Perbaikan
- CSV dan XLSX sekarang memakai keyset cursor dengan tiga komponen urutan yang sama: rombel, nomor peserta, dan ID pointer.
- Predicate menangani nomor peserta NULL secara eksplisit: setelah cursor NULL, baris nomor peserta non-NULL dilanjutkan, sedangkan baris NULL dilanjutkan berdasarkan ID pointer. Setelah cursor non-NULL, perbandingan nomor peserta dan ID pointer dipakai sebagai tie-breaker.
- Kedua export tetap membaca dalam transaksi REPEATABLE READ, mempertahankan ukuran halaman adaptif dan batas 50.000 peserta. Dua worksheet XLSX menjalankan generator secara terpisah dengan cursor awal masing-masing, sehingga keduanya membaca urutan snapshot yang sama.
- Tidak ada perubahan pada urutan, header, atau isi baris laporan.

### Pengujian dan batas
- Unit test mengompilasi predicate untuk cursor nomor peserta NULL dan non-NULL, serta memeriksa tie-breaker ID pointer.
- Belum ada benchmark EXPLAIN/time comparison pada data produksi representatif. Keyset menghindari OFFSET, tetapi sort berdasarkan kolom Attempt snapshot tetap dapat memerlukan filesort; indeks tambahan tidak ditambahkan tanpa EXPLAIN.
- Perubahan data selama export tetap dikendalikan oleh transaksi REPEATABLE READ dan asumsi tabel InnoDB.


## Audit kesetaraan output CSV dan XLSX (11 Desember 2026)

### Pemeriksaan
- Kedua format membaca Jadwal, official pointer, Attempt, snapshot, versi instrumen, status FINAL/provisional, payload normalisasi, dan skor dimensi melalui validasi yang sama.
- Urutan peserta sama: rombel, nomor peserta, lalu ID official pointer. CSV menampilkan skor dimensi sebagai empat kelompok kolom; sheet Dimensi XLSX menampilkan dimensi sebagai baris. Keduanya merujuk snapshot dan daftar dimensi versi instrumen yang sama.
- Ringkasan kedua format menggunakan status scoring yang sama, fallback `SCORE_MISSING`, label status yang sama, dan syarat normalisasi yang sama. Sheet Dimensi XLSX menulis angka sebagai numeric cell; CSV menulis representasi tekstual CSV. Nilai kosong tetap kosong pada kedua format.
- Kedua sheet XLSX memulai cursor sendiri dan membaca dalam transaksi REPEATABLE READ yang sama. CSV memakai cursor satu traversal dan transaksi REPEATABLE READ tersendiri.

### Gap yang ditemukan dan diperbaiki
- CI sebelumnya gagal pada assertion test yang mengharapkan identifier ber-backtick, padahal Query Builder sengaja menulis ekspresi `IS NULL/IS NOT NULL` sebagai raw SQL tanpa quoting. Assertion diperbaiki agar memeriksa SQL aktual yang dihasilkan.
- Ditemukan guard halaman kosong ganda pada generator XLSX setelah migrasi keyset; duplikasi dihapus. Satu guard tetap menghentikan traversal saat tidak ada baris berikutnya.

### Batas verifikasi
- Pemeriksaan source memastikan pemetaan field dan aturan status konsisten, tetapi belum merupakan perbandingan byte-for-byte file CSV dan XLSX dari dataset database yang sama.
- Belum ada fixture integrasi MariaDB berisi peserta lintas rombel, nomor peserta NULL/duplikat, dimensi lengkap/tidak lengkap, snapshot FINAL/provisional, dan hasil Susulan. Uji end-to-end dua format tetap perlu dilakukan pada DB lokal dengan data uji representatif.


## Audit integritas cakupan skor dimensi export (11 Desember 2026)

### Temuan
- Export sebelumnya hanya mengambil baris `psych_dimension_result` yang cocok dengan daftar dimensi versi instrumen. Baris dimensi yang hilang dapat berubah menjadi sel kosong; baris asing di luar versi instrumen tidak terdeteksi.
- Skema menetapkan pasangan `(result_snapshot_id, psych_dimension_id)` unik dan `raw_score` NOT NULL. `normalized_score`, kategori, dan interpretasi boleh NULL sesuai konfigurasi normalisasi/norma dan maksimum dimensi.

### Perbaikan
- CSV dan XLSX sekarang mengambil seluruh baris hasil dimensi untuk snapshot pada halaman aktif, lalu memvalidasi cakupan terhadap seluruh dimensi versi instrumen sebelum menulis output.
- Export ditolak dengan HTTP 409 jika ada dimensi yang hilang, dimensi asing di luar versi, baris ganda, atau baris merujuk snapshot di luar batch.
- Nilai normalisasi/kategori/interpretasi NULL tetap diizinkan; NULL tersebut tidak otomatis dianggap kerusakan karena dapat sah ketika normalisasi/norma tidak tersedia atau maksimum dimensi nol.
- Validasi dilakukan per batch snapshot maksimal 500, tetap dalam transaksi REPEATABLE READ. Batas ukuran halaman berdasarkan jumlah dimensi tetap berlaku.

### Pengujian
- Unit test mencakup cakupan lengkap, dimensi hilang, dimensi asing, duplikasi, dan versi tanpa dimensi.
- Integrasi database dengan baris yang sengaja dihapus/diubah belum dijalankan pada MariaDB lokal; CI menjalankan unit test dan lint.


## Audit rekonsiliasi total snapshot dengan agregat skor dimensi (11 Desember 2026)

### Temuan dan aturan integritas
- Scoring Psikologi membentuk `final_score` dari total skor butir dan `total_raw_score` dari total yang sama.
- Skor dimensi dialokasikan dari kontribusi setiap butir; seluruh alokasi dimensi harus menjumlah tepat ke total raw (toleransi desimal 0,0001).
- `total_max_score` harus numerik, tidak negatif, dan tidak lebih kecil dari skor total. Snapshot COMPLETE juga wajib memiliki `total_raw_score` dan `final_score` yang sama.
- Skor normalisasi dimensi tidak dijumlahkan untuk rekonsiliasi karena setiap dimensi dapat memiliki maksimum berbeda.

### Perbaikan
- CSV dan XLSX mengambil `total_raw_score` serta `total_max_score` dari payload snapshot.
- Sebelum menulis hasil, validasi memastikan `final_score = total_raw_score = jumlah raw_score seluruh dimensi`, seluruh nilai numerik finite, dan total berada dalam rentang maksimum.
- Ketidaksesuaian membatalkan export dengan HTTP 409; snapshot non-COMPLETE tetap mengikuti perilaku status/skor kosong yang sudah ada.
- Pemeriksaan berjalan bersama validasi cakupan dimensi dalam batch yang sama dan transaksi REPEATABLE READ.

### Pengujian
- Unit test mencakup total cocok, final score berbeda, total payload hilang, maksimum lebih kecil dari skor, agregat dimensi berbeda, dan snapshot non-COMPLETE.
- Uji integrasi MariaDB dengan data snapshot riil belum tersedia pada dump lokal yang diberikan.


## Audit konsistensi normalisasi dan norma dimensi (11 Desember 2026)

### Temuan
- Snapshot menyimpan dua status yang berbeda: `normalization_status` untuk formula skor normalisasi (`PERCENT_OF_MAX`) dan `norm_status` untuk pencocokan norma populasi. Keduanya tidak boleh disamakan.
- Skor normalisasi dimensi dihitung dari raw score / maksimum dimensi. NULL tetap sah bila maksimum dimensi nol; kategori/interpretasi norma dapat NULL ketika norma tidak tersedia atau tidak cocok.
- Export sebelumnya hanya menyaring skor normalisasi di luar rentang menjadi kosong. Nilai total yang tidak cocok dengan rumus snapshot dan metadata status yang kontradiktif belum memblokir export.

### Perbaikan
- CSV dan XLSX kini mengambil `norm_status` dari payload snapshot bersama metadata normalisasi yang sudah dipilih.
- Validasi bersama menolak status `APPLIED/PERCENT_OF_MAX` jika skor normalisasi total hilang, di luar 0–100, atau tidak sama dengan `final_score / total_max_score × 100` (toleransi 0,0001).
- Nilai normalisasi dimensi non-NULL wajib finite dan berada pada 0–100. NULL tetap diperbolehkan karena maksimum per dimensi tidak disimpan pada kontrak snapshot.
- Status selain APPLIED tidak boleh menyimpan nilai normalisasi; kombinasi formula/status yang bertentangan ditolak.
- Konsistensi norma diperiksa terpisah: `NO_MATCH` dan `POPULATION_KEY_MISSING` tidak boleh memiliki kategori norma; `APPLIED/PARTIAL` harus memiliki setidaknya satu kategori hasil norma. Kunci populasi juga harus konsisten dengan statusnya.
- Kategori per dimensi tidak diwajibkan selalu terisi karena suatu dimensi dapat tidak memiliki cakupan norma, termasuk pada status norma parsial.

### Pengujian dan batas
- Regression unit mencakup normalisasi cocok/tidak cocok, nilai dimensi di luar rentang, norma parsial, no-match, populasi kosong, serta NULL yang sah.
- Validasi rasio normalisasi per dimensi secara matematis belum dapat dilakukan: maksimum tiap dimensi belum disimpan dalam `psych_dimension_result` maupun kontrak snapshot. Tidak ada maksimum yang direka.
- Fixture MariaDB dan ekspor CSV/XLSX dengan snapshot riil masih menunggu DB berisi data representatif.


## Rekonsiliasi salinan dimensi payload dengan tabel hasil (11 Desember 2026)
- `PsychologyScoringService` menulis daftar dimensi ke `payload_json.dimensions`; `ResultSnapshotService` juga menyalin nilai yang sama ke `psych_dimension_result`.
- Export CSV/XLSX kini mengambil array dimensi payload untuk batch snapshot aktif dan membandingkan ID, kode/nama snapshot, urutan, raw score, normalized score, kategori, serta interpretasi terhadap baris tabel.
- Mismatch, duplikasi, dimensi hilang/asing, atau JSON dimensi tidak valid membatalkan export (HTTP 409). Nilai NULL dibandingkan secara eksplisit; NULL tidak disamakan dengan nol atau string kosong.
- Dampak performa: validasi membaca salinan array dimensi payload selain baris tabel. Ukuran halaman tetap adaptif pada target 10.000 pasangan peserta-dimensi; pengukuran peak memory pada data representatif masih diperlukan.


## Konsistensi normalisasi pada detail, ringkasan, dan PDF (11 Desember 2026)

### Temuan
- Export CSV/XLSX sudah menolak ketidaksesuaian payload snapshot dengan `psych_dimension_result`, tetapi detail individual masih membaca kedua sumber secara terpisah tanpa rekonsiliasi.
- Ringkasan jadwal menghitung statistik skor mentah/normalisasi langsung dari tabel dimensi dan payload total. Snapshot yang rusak dapat memengaruhi statistik meskipun export sudah menolaknya.
- PDF individual mengikuti detail; PDF jadwal mengikuti ringkasan.

### Perbaikan
- Detail individual sekarang memvalidasi kelengkapan dimensi, total raw/max, formula normalisasi, status norma, serta salinan nilai dimensi payload terhadap tabel hasil sebelum mengembalikan data.
- Ringkasan jadwal memvalidasi setiap snapshot COMPLETE per kelompok 500 ID. Snapshot yang tidak konsisten diberi status `SNAPSHOT_NORMALIZATION_MISMATCH`, skor tidak disajikan, dan dikeluarkan dari statistik agregat.
- Validasi dilakukan per snapshot di dalam batch agar satu snapshot rusak tidak membuat peserta lain dalam batch ikut ditandai.
- PDF individual otomatis mengikuti guard detail; PDF jadwal dibatalkan jika ditemukan mismatch snapshot.
- Perhitungan statistik mentah dan normalisasi hanya memakai snapshot COMPLETE yang lolos validasi.

### Batas
- PDF jadwal saat ini tetap berupa ringkasan statistik dan daftar skor mentah, bukan laporan norma individual. Tidak ditambahkan interpretasi psikologis yang belum diminta atau tidak tersedia pada kontrak PDF.
- Validasi formula normalisasi per dimensi tetap belum dapat dihitung ulang karena maksimum dimensi tidak disimpan sebagai data immutable.
- Belum ada fixture database berisi snapshot nyata pada dump lokal untuk uji integrasi end-to-end.


## Audit aturan rentang skor dan cakupan norma (11 Desember 2026)

### Temuan
- `saveNorm()` sudah memeriksa nilai numerik finite, minimum tidak melebihi maksimum, serta overlap inklusif terhadap semua baris pada scope yang sama.
- Validasi READY sebelumnya mengurutkan rentang, tetapi selalu mengganti rentang pembanding dengan baris terakhir. Rentang luar yang memuat beberapa rentang dalam dapat menyebabkan overlap berikutnya terlewat. Contoh: [0,100], [10,20], [30,40] — overlap terakhir terhadap [0,100] tidak terdeteksi.
- Pemeriksaan READY terhadap data legacy belum memastikan dimensi norma masih termasuk versi, format kunci populasi baku, kategori/interpretasi, atau sort_order.
- ID dimensi negatif pada endpoint save dapat dipetakan ke 0 oleh helper positive(), lalu keliru diperlakukan sebagai norma total.

### Perbaikan
- Validasi rentang dipusatkan pada `validateNormRangeRows()` dan dipakai saat transisi versi ke READY.
- Pemeriksaan mempertahankan maksimum rentang aktif (running maximum), sehingga nested ranges tidak dapat menyembunyikan overlap lanjutan.
- Batas min/max nullable tetap berarti terbuka ke arah tak terbatas; nilai non-null wajib numerik dan finite; min harus <= max.
- Batas bersifat inklusif. Rentang [0,20] dan [20,40] bertumpang tindih pada skor 20 dan ditolak.
- Gap antarrentang tetap warning, bukan error, karena cakupan norma boleh sengaja parsial.
- READY kini menolak dimensi asing/ID nol non-null, population key kosong atau tidak kanonik, kategori/interpretasi tidak valid, serta sort_order negatif/tidak valid.
- Endpoint save menolak dimension_id negatif/tidak valid, tidak mengubahnya menjadi scope norma total.

### Regression tests
- Open-ended ranges, ranges berurutan, gaps, inclusive shared boundary, nested overlap, dan scope populasi/dimensi terpisah.
- Min > max, non-numeric bound, invalid dimension ID, missing/noncanonical population key, category/interpretation length, serta invalid sort order.
- `saveNorm()` negative dimension ID rejected before DB access.

### Batas
- Audit dan unit test memvalidasi aturan source. Dump lokal belum memiliki data norma instrumen representatif untuk membuktikan hasil transisi READY pada MariaDB.


## Audit batas rentang norma terhadap skor teoretis (11 Desember 2026)

### Temuan
- Pemeriksaan rentang sebelumnya hanya memeriksa urutan batas dan overlap. Norma total/dimensi dapat berada di luar skor yang mungkin dihasilkan instrumen.
- Pemeriksaan rentang norma lama sempat ditempatkan pada jalur `detail()`, bukan `preflight()`. Jalur detail juga tidak memiliki variabel akumulasi `$errors` / `$warnings`; validasi tersebut dipindahkan ke preflight agar benar-benar menjadi gerbang READY.
- Akumulasi maksimum dimensi harus mengikuti cara runtime scoring membagi skor: MATRIX berdasarkan kontribusi maksimum matriks; MANUAL berdasarkan bobot alokasi dimensi.

### Perbaikan
- Preflight menghitung batas maksimum total sebagai jumlah `max_point` seluruh butir.
- Model MANUAL menghitung maksimum tiap dimensi dari `max_point × weight_percent / 100` untuk seluruh butir.
- Model MATRIX menghitung maksimum kontribusi dimensi yang benar-benar dapat dicapai per opsi untuk SINGLE_CHOICE (termasuk pembalikan skor), menjumlahkan seluruh opsi untuk MULTIPLE_CHOICE, dan memakai dua kontribusi maksimum untuk MOST_LEAST (Sesuai dan Tidak Sesuai).
- Rentang norma total dibandingkan dengan maksimum total; norma dimensi dibandingkan dengan maksimum dimensi terkait.
- Batas eksplisit negatif atau melebihi maksimum teoretis ditolak. Batas null tetap didukung sebagai rentang terbuka; secara domain skor, batas bawah terbuka tidak mengizinkan skor negatif dan batas atas terbuka tidak membuat skor di atas maksimum menjadi mungkin.
- Pemeriksaan ini berjalan pada `preflight()` yang menjadi syarat transisi versi ke READY. Detail instrumen hanya menyajikan data dan tidak menjalankan validasi READY.

### Regression tests
- Batas total dan dimensi tepat pada maksimum teoretis diterima.
- Batas maksimum total/dimensi yang melampaui maksimum teoretis ditolak.
- Batas negatif ditolak.
- Batas terbuka null tetap diterima.

### Batas
- Perhitungan unit-level memeriksa algoritme akumulasi dan aturan rentang. Data instrumen nyata di MariaDB tetap diperlukan untuk memverifikasi hasil preflight end-to-end, khususnya kombinasi matriks dan bobot MANUAL.


## Audit konsistensi scoring runtime dan normalisasi dimensi (11 Desember 2026)

### Temuan
- Scoring per butir sudah membatasi nilai terhadap `max_point`, dan model MANUAL membagi skor melalui bobot dimensi 100%.
- Namun, sebelum snapshot dibentuk belum ada satu pemeriksaan akhir yang mengikat hasil akumulasi total, maksimum total, skor raw per dimensi, dan maksimum teoretis tiap dimensi.
- Normalisasi total dan dimensi dihitung sebagai persentase maksimum, tetapi hasil persentase belum diperiksa kembali sebagai nilai finite dalam rentang 0–100.

### Perbaikan source
- `PsychologyScoringService` kini menjalankan postcondition snapshot setelah seluruh butir dihitung, untuk semua model scoring.
- Total wajib finite, tidak negatif, dan tidak melampaui jumlah maksimum butir.
- Setiap skor raw dimensi wajib finite, tidak negatif, dan tidak melampaui maksimum teoretis dimensi yang dihitung dari alokasi MANUAL atau matriks MATRIX/MOST_LEAST.
- Jumlah skor raw seluruh dimensi wajib sama dengan skor total (toleransi 0,0001).
- Skor normalisasi total dan dimensi yang dihitung dengan `PERCENT_OF_MAX` wajib finite dan berada pada 0–100.
- Snapshot ditolak dengan exception jika salah satu invariant gagal; hasil yang tidak konsisten tidak diteruskan sebagai snapshot resmi.

### Regression tests
- Agregat valid diterima.
- Skor dimensi di atas maksimum teoretis ditolak.
- Skor total di atas maksimum teoretis ditolak.
- Jumlah skor dimensi yang tidak sama dengan total ditolak.
- Maksimum dimensi non-finite ditolak.

### Batas verifikasi
- Unit regression ditambahkan pada `PsychologyAnswerMatrixGridTest`.
- CI dan lint harus selesai pada head terbaru sebelum status test dinyatakan PASS.
- Belum ada uji end-to-end scoring lintas MATRIX, MANUAL, SINGLE_CHOICE, MULTIPLE_CHOICE, MOST_LEAST, dan TEXT dengan data instrumen nyata pada MariaDB lokal.


## Audit kesetaraan scoring peserta, koreksi manual, rescore, dan finalisasi (11 Desember 2026)

### Hasil penelusuran jalur snapshot
| Jalur | Pembentuk snapshot | Hasil |
|---|---|---|
| Peserta menyelesaikan Attempt | `AttemptFinalizeService` → `PsychologyScoringService::snapshot()` | Satu sumber scoring |
| Force finish oleh manager | `AttemptFinalizeService::forceFinishLocked()` → `PsychologyScoringService::snapshot()` | Satu sumber scoring |
| Koreksi nilai manual | `ManualOverrideService` → `PsychologyScoringService::snapshot()` | Satu sumber scoring |
| Rescore | `RescoreService` → `PsychologyScoringService::snapshot()` | Satu sumber scoring |
| Finalisasi hasil manager | `ResultFinalizationService` → `PsychologyScoringService::snapshot()` | Menghitung ulang melalui sumber yang sama |

Semua jalur menyimpan hasil melalui `ResultSnapshotService::create()`, termasuk baris item, dimensi, versi snapshot, dan official result pointer. Dengan demikian, tidak ada implementasi rumus snapshot paralel yang berpotensi berbeda antarjalur.

### Perbandingan skor saat jawaban diterima dan snapshot resmi
- `PsychologyAnswerService` menghitung skor sementara untuk ACK jawaban.
- `PsychologyScoringService` menghitung ulang dari jawaban tersimpan dan matriks pada revision yang dipatok Prepared Assignment.
- SINGLE_CHOICE: keduanya menggunakan maksimum per dimensi dari opsi SELECT, peran REVERSE, serta pembalikan skor tingkat item.
- MULTIPLE_CHOICE: keduanya menjumlahkan kontribusi SELECT; REVERSE tidak diperbolehkan.
- MOST_LEAST: keduanya menggunakan kontribusi Most ditambah selisih maksimum dimensi dan nilai opsi Least; skor snapshot juga membagi hasil per dimensi.
- MANUAL dan TEXT: snapshot memakai `effective_score` yang telah divalidasi terhadap maksimum butir dan dialokasikan menurut `dimension_map`.
- Normalisasi dan norma diterapkan ketika snapshot dihitung, bukan dari skor ACK peserta.

### Pengamanan yang sudah ada
- Matrix contract memeriksa grid opsi × dimensi, peran, nilai, maksimum teoretis, dan kesesuaian `max_point` saat jawaban diterima.
- Snapshot menghitung ulang dari jawaban tersimpan dan memeriksa grid serta maksimum teoretis lagi.
- Koreksi manual menolak MATRIX yang tidak memakai model MANUAL dan menolak respons kosong.
- Rescore dan finalisasi menolak campuran domain atau versi instrumen pada grup Jadwal root–Susulan.
- Finalisasi menghitung ulang semua Attempt FINISHED dan menolak jika masih ada scoring IN_PROCESS.

### Kesimpulan audit
Tidak ditemukan jalur snapshot dengan rumus berbeda. Perbedaan skor sementara dan skor resmi memang disengaja: skor ACK bukan sumber hasil resmi; snapshot menghitung ulang dari data jawaban dan versi instrumen immutable. Tidak dilakukan perubahan rumus pada tahap ini karena tidak ada bukti ketidaksesuaian yang dapat dibenarkan.

### Batas verifikasi
- Penelusuran source dilakukan pada semua jalur di atas.
- Belum ada pengujian integrasi MariaDB dengan fixture instrumen nyata yang menjalankan input identik melalui ACK peserta, koreksi manual, rescore, dan finalisasi, lalu membandingkan seluruh kolom snapshot dan `psych_dimension_result`.
- Oleh karena itu, kesimpulan ini adalah PASS pada kesamaan jalur implementasi/source, bukan klaim PASS untuk uji integrasi runtime.


## Pemeriksaan dump MariaDB lokal untuk fixture integrasi scoring (11 Desember 2026)

### Sumber yang diperiksa
- Berkas Library terbaru yang tersedia: `cbt_hero (3).sql`.
- Dump memakai InnoDB dan `utf8mb4_unicode_ci`; struktur inti CBT-HERO dan FK psikologi/Attempt tersedia.
- Database aplikasi tetap MariaDB/MySQLi. Konfigurasi PHPUnit `tests` saat ini memakai SQLite in-memory sebagai default isolasi unit test; ini bukan database aplikasi.

### Data yang benar-benar tersedia pada dump
- `psych_instrument`: hanya satu record, ID 1, status DRAFT, scoring MATRIX.
- `psych_instrument_version`: hanya satu record, ID 1, status DRAFT, konfigurasi/fingerprint/locked_at NULL.
- Tidak ada data item/revision/option/matrix/section/dimension/version-item/norm yang membentuk instrumen psikologi siap pakai.
- Tidak ada fixture Attempt psikologi dan hasil: `attempt`, `attempt_response`, `result_snapshot`, `psych_dimension_result`, dan `official_result_pointer` tidak memiliki baris operasional untuk skenario ini (sesuai hitungan dump yang diperiksa pada audit sebelumnya).

### Keputusan implementasi
- Dump lokal **tidak boleh** dipakai sebagai fixture scoring langsung: instrumen yang tersedia masih DRAFT dan tidak memiliki struktur item/dimensi/matriks yang diperlukan.
- Database lokal `cbt_hero` tidak disentuh. Fixture integrasi harus dibuat pada database CI terisolasi berbasis MariaDB 10.4, memakai DDL baseline CBT-HERO dan seed deterministik yang dibangun khusus pengujian.
- Jangan mengalihkan koneksi aplikasi ke SQLite atau mengubah default PHPUnit unit test secara global. Tambahkan jalur MariaDB terpisah agar unit test yang ada tetap terisolasi.

### Status
- **FIXED:** sumber dump terbaru berhasil ditemukan dan diperiksa; asumsi bahwa berkas tidak tersedia dikoreksi.
- **BLOCKED:** fixture end-to-end empat jalur belum dapat dinyatakan selesai hanya dari dump ini. Seed harus membangun graph FK lengkap: instrumen/version READY, section, dimension, item/revision/option/matrix, Jadwal + membership + Prepared Assignment + Attempt + responses, lalu jalankan layanan aktual dan bandingkan snapshot/pointer.
- Tidak ada klaim runtime PASS pada tahap ini.


## Setup integrasi MariaDB 10.4 untuk fixture Psikologi (11 Desember 2026)

### Perubahan
- Konfigurasi koneksi PHPUnit kini mendukung opt-in `CBT_HERO_TEST_DB_*` untuk database pengujian khusus MariaDB/MySQLi. Default unit test tetap terisolasi seperti sebelumnya; koneksi aplikasi tidak diubah.
- CI menambahkan job MariaDB 10.4 terpisah dengan database disposable `cbt_hero_psychology_test`.
- Job mengimpor schema baseline lalu menerapkan rantai upgrade Psikologi berurutan Phase 5F → 5G → 5H → 5I dan upgrade idempotensi Phase 9.
- Test memverifikasi driver benar-benar MySQLi, server MariaDB, keberadaan tabel instrumen/versioning/item/dimensi/norma/Attempt/snapshot/pointer, engine InnoDB, dan rollback transaksi.
- Test MariaDB-only otomatis SKIP pada PHPUnit unit job biasa, sehingga tidak mengubah database default unit tests.

### Verifikasi CI
- Workflow run #446 (commit `039e3d1c4335f23224a1e49a095e43922a97d715`): job **MariaDB 10.4 — Psychology integration database PASS**, PHPUnit 2 tests / 27 assertions.
- PHP lint dan PHPUnit unit suite: PHP 8.2 PASS, PHP 8.3 PASS; JavaScript syntax PASS.
- Job MariaDB Phase 9 idempotency migration yang sudah ada tetap FAIL pada run ini dan belum diperbaiki dalam langkah setup ini; kegagalannya terpisah dari job integrasi Psikologi yang PASS.

### Batas hasil
- **FIXED / TESTED:** jalur koneksi MariaDB terisolasi, instalasi schema + upgrade Psikologi berurutan, pemeriksaan tabel InnoDB, dan rollback transaksi.
- **BLOCKED / NOT YET TESTED:** fixture instrumen READY, graph Prepared Assignment/Attempt/response, lalu eksekusi layanan aktual untuk empat jalur peserta FINALIZE, koreksi manual, rescore, dan finalisasi manager. Belum ada klaim kesetaraan snapshot/scoring runtime.


## Fixture scoring Psikologi MariaDB dan persistensi snapshot (11 Desember 2026)

### Fixture deterministik
- Test menanam graph sementara dalam transaksi rollback pada database CI MariaDB 10.4: rombel/peserta/Kegiatan/membership, instrumen MATRIX + versi READY/fingerprint, dua dimensi, section, item/revision, dua opsi dan grid matrix lengkap, jadwal MAIN, Prepared Assignment + item, Attempt FINISHED, dan respons.
- Input SINGLE_CHOICE memilih opsi A; aturan matrix memberi 1 poin ke D1 dan 0 ke D2. Maksimum total 1.
- Konfigurasi normalisasi `PERCENT_OF_MAX`; populasi snapshot `7_CI`.
- Seluruh fixture di-rollback; tidak menyentuh database lokal maupun data aplikasi.

### Hasil runtime yang diuji
- `PsychologyScoringService::snapshot()`: COMPLETE, total raw 1/1, normalized total 100, D1 raw/normalized 1/100, D2 0/0, normalisasi APPLIED.
- `ResultSnapshotService::create()`: snapshot PSYCHOLOGY provisional tersimpan; dua `psych_dimension_result` sesuai payload.
- Snapshot version bertambah 1 → 2 pada Attempt yang sama.
- `official_result_pointer` menunjuk snapshot terbaru untuk root Jadwal + membership yang sama.
- Test MariaDB: **3 tests / 50 assertions PASS** pada run CI #457; PHP 8.2, PHP 8.3, JavaScript, dan Phase 9 migration job juga PASS.

### Hasil uji empat jalur layanan runtime
- Fixture diperluas dengan satu Attempt yang memuat item MATRIX SINGLE_CHOICE dan respons TEXT yang memerlukan koreksi manual.
- `AttemptFinalizeService::finalize()` peserta menyelesaikan Attempt dan menghasilkan snapshot provisional `IN_PROCESS` karena respons TEXT belum diberi nilai.
- `ManualOverrideService::apply()` memberi nilai 1 pada respons TEXT, menghasilkan snapshot COMPLETE versi 2. Payload tersimpan diverifikasi: total raw 2, total maksimum 3.
- `RescoreService::execute()` memproses Attempt yang sama dan menghasilkan snapshot provisional versi 5.
- `ResultFinalizationService::finalize()` menghasilkan snapshot FINAL/COMPLETE versi 6 serta menandai Jadwal root FINAL.
- Perhitungan resmi setelah koreksi: total raw 2/3, normalized total 66.6667; D1 raw 1/normalized 100; D2 raw 1/normalized 33.3333. Perbedaan maksimum dimensi mengikuti kontribusi matriks objective dan alokasi item TEXT.
- Persistensi `psych_dimension_result`, payload JSON, urutan versi snapshot 1–6, serta `official_result_pointer` ke snapshot FINAL terbaru diperiksa dalam transaksi fixture.
- MariaDB 10.4 CI run #473: **3 tests / 71 assertions PASS**. PHP 8.2, PHP 8.3, JavaScript syntax, dan Phase 9 migration job juga PASS.

### Kesimpulan cakupan
- **PASS runtime:** keempat entry point layanan peserta, koreksi manual, rescore, dan finalisasi manager sudah dipanggil pada MariaDB 10.4 dengan fixture deterministik.
- Semua jalur menggunakan `PsychologyScoringService::snapshot()`; setelah koreksi manual, hasil rescore dan snapshot FINAL mempertahankan total/dimensi yang sama. Versi snapshot dan pointer resmi bergerak sesuai urutan dan berakhir pada FINAL.
- Cakupan ini adalah fixture integrasi satu Attempt MATRIX + TEXT. Pengujian variasi MOST_LEAST, beberapa Attempt root–Susulan, serta concurrency antar-transaksi masih merupakan skenario terpisah dan belum diklaim lulus.


## Integrasi Jadwal MAIN → beberapa Susulan Psikologi (11 Desember 2026)

### Pembuatan Susulan melalui service aktual
- Fixture MariaDB menjalankan `SusulanService::create()` dua kali untuk satu Jadwal MAIN dan membership peserta yang sama; kedua Jadwal SUSULAN memiliki `parent_jadwal_id` ke MAIN yang sama.
- Target pertama bertipe `REPLACEMENT` dan menunjuk Attempt MAIN berstatus `FINISHED`. Hasil service memuat relasi target dan `supersede_attempt_id` yang sesuai.
- Replay request pertama dengan `Idempotency-Key` dan payload identik mengembalikan Jadwal Susulan yang sama (`replayed=true`), bukan membuat duplikat.
- Selama target Susulan pertama masih pending, `candidates()` menandai peserta tidak eligible untuk dipilih lagi.
- Setelah Attempt Susulan pertama tercatat FINISHED, `candidates()` mengizinkan replacement berikutnya dan menunjuk Attempt Susulan pertama sebagai Attempt terbaru.
- Replacement dengan referensi Attempt MAIN yang sudah bukan Attempt terbaru ditolak `VALIDATION_FAILED`.
- Susulan kedua berhasil dibuat dengan target replacement yang menunjuk Attempt Susulan pertama.

### Siklus Attempt dan rekonsiliasi hasil
- Fixture membuat dua Attempt Susulan FINISHED dengan relasi root yang sama; perpindahan status lama ke `SUPERSEDED` dan penghapusan official pointer lama mengikuti kontrak `AttemptStartService::start()`.
- **Batas penting:** pembuatan Jadwal Susulan diuji melalui `SusulanService::create()`, tetapi pembuatan Attempt Susulan pada fixture masih menggunakan seed database deterministik. Endpoint/service `AttemptStartService::start()` belum dijalankan end-to-end pada skenario ini.
- Karena `RescoreService::execute(MAIN)` hanya memilih Attempt berstatus `FINISHED`, hasil rescore memproses **1 Attempt**, yaitu replacement terbaru. Attempt MAIN dan Susulan pertama yang sudah `SUPERSEDED` tidak ikut di-rescore.
- Official pointer lama dihapus ketika Attempt digantikan; setelah rescore, pointer menunjuk Attempt Susulan kedua dan snapshot miliknya.
- `ResultFinalizationService::finalize(MAIN)` memfinalisasi Attempt FINISHED terbaru saja. Snapshot Attempt Susulan kedua menjadi FINAL/COMPLETE versi 2; snapshot historis MAIN tetap provisional, sedangkan Attempt Susulan pertama yang superseded tidak memiliki snapshot hasil rescore/final.
- Kedua Jadwal SUSULAN tetap menerima `results_finalized_at` yang sama dengan finalisasi root.
- Pemeriksaan memastikan pointer final menunjuk snapshot FINAL dari Attempt Susulan kedua, serta snapshot terikat ke Attempt dan `jadwal_id` yang benar.

### MOST_LEAST pada fixture
- Satu item MOST_LEAST dengan tiga opsi dan dua dimensi ikut diuji.
- Jawaban satu sisi (Most tanpa Least) tetap `IN_PROCESS`.
- Pasangan lengkap menghasilkan total raw 4/7 dan normalized total 57.1429; kedua dimensi raw 2 dengan normalized 66.6667 dan 40.
- Payload snapshot dan `psych_dimension_result` diverifikasi.

### Verifikasi CI
- Test commit: `9eadcc13a69a4d5f7d031ba39489dc49b7fb43bf`.
- Workflow run #505: **semua job PASS** — PHP 8.2 lint/PHPUnit, PHP 8.3 lint/PHPUnit, JavaScript syntax, MariaDB Phase 9 idempotency migration, dan MariaDB 10.4 Psychology integration.
- MariaDB Psychology integration: **3 tests / 102 assertions PASS**.
- PR #15 tetap Draft/Open dan tidak di-merge. Fixture berjalan di database CI terisolasi dan di-rollback; database lokal tidak disentuh.

### Batas verifikasi tersisa
- **PASS:** pembuatan dua Jadwal SUSULAN melalui `SusulanService::create()`, idempotency replay, pending-target exclusion, replacement terhadap Attempt FINISHED terbaru, penolakan referensi replacement usang, rescore/finalisasi root, dan official pointer ke Attempt pengganti terbaru.
- **Belum diuji end-to-end:** `AttemptStartService::start()` untuk memulai replacement sungguhan, konsumsi target, pembuatan Attempt ACTIVE, finalisasi peserta, lalu Susulan berikutnya.
- **Belum diuji:** race condition multi-connection antara START Susulan dengan finalisasi MAIN, serta dua transaksi rescore/finalisasi bersamaan.


## Audit integrasi AttemptStartService untuk Susulan Psikologi (11 Desember 2026)

### Perbaikan fixture dan cakupan uji
- Fixture MariaDB kini menyiapkan kredensial peserta READY, nomor peserta, dan konfigurasi token nonaktif agar memenuhi preflight START tanpa mengandalkan token yang tidak relevan.
- Susulan pertama dipersiapkan melalui `PsychologyPreparationService::prepare()`, bukan dengan menyisipkan Prepared Assignment buatan.
- Attempt Susulan pertama dimulai melalui `AttemptStartService::start()` dengan idempotency key dan client UUID yang valid.
- Assertion memverifikasi Attempt baru berstatus ACTIVE, menunjuk Attempt MAIN yang diganti, Attempt MAIN berubah menjadi SUPERSEDED, official pointer MAIN terhapus, dan active lock menunjuk Attempt Susulan.
- Status target Susulan tetap `TARGETED` setelah START; target tidak diubah menjadi status `CONSUMED`. Keberadaan Attempt pada Jadwal Susulan menjadi penentu bahwa target tersebut sudah dimulai dan tidak lagi pending.
- Setelah START, fixture mengubah Attempt menjadi FINISHED secara langsung agar rangkaian pengujian replacement berikutnya dapat berjalan. Perubahan ini adalah seeded state transition, **bukan** pengujian `AttemptFinalizeService` untuk Attempt Susulan. Pengujian finalisasi yang sudah ada tetap terpisah.

### Hasil CI
- Commit: `d179d4856c74b2e6d76a7c38c2cae9af712001e6`.
- Quality Gate run #515: seluruh lima job PASS, termasuk PHP 8.2, PHP 8.3, JavaScript syntax, MariaDB 10.4 Phase 9 migration, dan MariaDB 10.4 Psychology integration.
- MariaDB Psychology integration: **3 tests, 114 assertions PASS**.
- Tidak ada perubahan pada database lokal pengguna; seluruh integrasi berjalan pada database MariaDB sementara di CI.

### Batas verifikasi
- Jalur START aktual untuk replacement Susulan sudah diuji bersama Preparation aktual.
- Finalisasi Attempt Susulan pertama masih memakai perubahan status fixture langsung sebelum pengujian replacement kedua. End-to-end START → Answer Sync → Finalize untuk Attempt Susulan belum dinyatakan PASS.


## Audit End-to-End START → Answer Sync → Finalize Susulan Psikologi (11 Desember 2026)

### Implementasi pengujian
- Jalur Susulan pertama menggunakan `PsychologyPreparationService::prepare()` dan `AttemptStartService::start()` aktual.
- Jawaban untuk setiap item Prepared Assignment dikirim melalui `AnswerSyncService::sync()`, dengan payload dibentuk dari metadata item yang benar (pilihan tunggal, teks, dan MOST_LEAST).
- Tiga mutasi jawaban diterima dan dicatat dalam `attempt_answer_mutations`; server revision bertambah sesuai jumlah mutasi.
- Replay mutasi dengan ID dan payload yang sama menghasilkan `DUPLICATE_ACK` tanpa menaikkan server revision.
- Penggunaan ulang mutation ID dengan payload berbeda ditolak sebagai `IDEMPOTENCY_CONFLICT`.
- `AttemptFinalizeService::finalize()` aktual berhasil setelah revision sinkronisasi cocok. Attempt berubah menjadi `FINISHED`, active lock dilepas, dan snapshot PSYCHOLOGY provisional tercipta.
- Replay Finalize dengan idempotency key dan payload yang sama berhasil tanpa membuat snapshot duplikat. Penggunaan ulang key dengan request berbeda ditolak sebagai `IDEMPOTENCY_CONFLICT`.
- Ketika Attempt Susulan pertama kemudian digantikan Susulan kedua, snapshot provisional historisnya tetap tersimpan; official pointer tidak lagi menunjuk Attempt yang sudah SUPERSEDED.
- Fixture diperbaiki agar item tertulis berada di section `WRITTEN/TEXT`, item objektif berada di section `OBJECTIVE/SINGLE_CHOICE`, dan item tertulis memiliki alokasi dimensi 100%.

### Perbaikan lingkungan integrasi CI
- Job MariaDB Psychology sebelumnya belum menerapkan dua upgrade Answer Sync Phase 6D sehingga tabel mutation ledger/payload hash tidak tersedia.
- Workflow kini menerapkan `CBT-HERO_PHASE_6D_ANSWER_SYNC_IDEMPOTENCY_UPGRADE.sql` dan `CBT-HERO_PHASE_6D_ANSWER_SYNC_PAYLOAD_HASH_UPGRADE.sql` pada database MariaDB sementara sebelum PHPUnit.
- Tidak ada perubahan pada database lokal pengguna.

### Hasil CI terverifikasi
- Commit pengujian: `3f324f4060c09b1277ddf9c2f607f5d8b50fa600`.
- Quality Gate run #? pada commit tersebut: seluruh job PHP 8.2, PHP 8.3, JavaScript, MariaDB Phase 9, dan MariaDB Psychology PASS.
- MariaDB Psychology integration: **3 tests, 142 assertions PASS**.

### Batas cakupan
- START → Answer Sync → Finalize untuk Susulan pertama sudah diuji melalui service aktual, termasuk idempotency replay/conflict.
- Pembuatan Susulan kedua dan rangkaian Rescore/replacement berikutnya masih menggunakan Attempt fixture untuk Susulan kedua. Pengujian START → Answer Sync → Finalize aktual untuk setiap generasi Susulan belum seluruhnya dilakukan.
- Finalisasi Hasil Manager dan official pointer root–Susulan tetap diverifikasi oleh pengujian integrasi yang ada, tetapi pengujian ini tidak menggantikan uji operasional browser peserta.


## Verifikasi integrasi MAIN → dua Susulan (11 Desember 2026)

### Cakupan yang dijalankan pada MariaDB 10.4 CI terisolasi
- Susulan pertama dan kedua dibuat melalui `SusulanService::create()`; Susulan kedua menargetkan Attempt Susulan pertama.
- Susulan kedua menjalani `PsychologyPreparationService::prepare()` dan `AttemptStartService::start()`, bukan fixture Attempt selesai yang di-seed langsung.
- Transisi supersede diverifikasi: Attempt MAIN dan Susulan pertama tidak lagi menjadi Attempt aktif; official pointer lama dilepas dan active lock mengarah ke Attempt Susulan kedua.
- Answer Sync Susulan kedua mengirim tiga tipe jawaban: single choice, teks tertulis, dan MOST_LEAST. Jalur idempotensi serta konflik payload tetap diuji.
- Finalize peserta menghasilkan snapshot provisional dan melepas active lock. Replay finalize yang sama tidak menggandakan snapshot; replay dengan payload berbeda ditolak.
- Jawaban teks tertulis dilanjutkan melalui `ManualOverrideService::apply()`, sehingga scoring dapat lengkap sebelum finalisasi manager.
- Rescore dan finalisasi manager dijalankan; snapshot final dan `official_result_pointer` diverifikasi menunjuk Attempt serta snapshot Susulan kedua. Snapshot historis MAIN dan Susulan pertama tetap tersimpan dan tidak ditandai FINAL.

### Hasil CI
- Workflow commit `69b658c00b8a4366938999d1d384325f1b0d92f8` selesai dengan seluruh 5 job PASS.
- MariaDB 10.4 Psychology integration: **3 tests, 169 assertions, PASS**.
- MariaDB 10.4 Phase 9 idempotency migration: PASS.
- PHP 8.2 lint/PHPUnit: PASS.
- PHP 8.3 lint/PHPUnit: PASS.
- JavaScript syntax: PASS.

### Batas klaim
- Ini adalah integrasi service-level pada MariaDB 10.4 CI terisolasi, bukan browser/UI participant end-to-end.
- Hasil ini tidak menjalankan migrasi atau perubahan apa pun pada database MariaDB lokal pengguna.
- Hasil CI ini tidak menggantikan verifikasi EXPLAIN pada dump lokal yang datanya representatif, uji beban, atau pengukuran peak memory export.
