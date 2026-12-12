# CBT-HERO — Implementasi Awal Batch 5P Psychology Report & Export

Tanggal: 9 Desember 2026  
Branch: `feat/psychology-report-exports-spec`  
PR: #15 (Draft)

## Perubahan source

### XLSX
- `PsychologyResultService::exportXlsx()` membangun workbook dengan dua sheet:
  - `Ringkasan`: identitas, instrumen/versi, skor total, status normalisasi/scoring/final, populasi, norma total.
  - `Dimensi`: satu baris per peserta per dimensi, termasuk raw, normalized, kategori, interpretasi.
- Data memakai jalur CSV official pointer yang sama, bukan query scoring tersendiri.
- Numeric cells ditulis sebagai numeric OpenXML cells. Null tetap blank.
- Formula injection ditangani dengan inline string + sanitasi teks CSV yang dipakai sebagai sumber.
- Batas maksimum 50.000 peserta; query mengambil maksimum 50.001 untuk mendeteksi overflow.
- XLSX memerlukan ekstensi PHP `zip`; jika tidak tersedia endpoint mengembalikan error konfigurasi server.
- Audit action XLSX terpisah dari CSV.

### Printable PDF
- `printableSchedule()` membangun data laporan jadwal dari service hasil yang sama dengan halaman daftar/statistik.
- `printableIndividual()` memakai `detail()`, sehingga hanya snapshot yang masih ditunjuk official pointer, Attempt FINISHED, dan versi yang konsisten yang dapat dicetak.
- View `manager/psychology/print.php` menyediakan tombol browser Print / Save as PDF; tidak ada generator PDF server-side.
- Header no-store/private, pragma no-cache, dan nosniff.
- PDF jadwal tidak menyertakan baris identitas individu jika actor tidak memiliki permission melihat respons.
- PDF individual memerlukan kedua permission: export dan melihat respons.

### Grafik profil
- Detail UI dan PDF individual menggambar bar hanya untuk skor normalisasi numerik dalam rentang 0–100 dan scoring COMPLETE.
- Null tidak diperlakukan sebagai 0.
- Bila normalisasi tidak tersedia, tidak ada grafik raw-score lintas dimensi; tabel skor menjadi fallback.
- Hasil scoring pending tidak menampilkan skor internal sementara sebagai nol pada daftar, detail UI, export, atau PDF.

### Audit
- XLSX, PDF jadwal, dan PDF individual dicatat sebagai aktivitas export terpisah.
- CSV tetap menggunakan audit action yang sudah ada.

## File utama
- `app/Services/PsychologyResultService.php`
- `app/Controllers/Api/Manager/Psychology/PsychologyResultController.php`
- `app/Config/Routes.php`
- `app/Views/manager/psychology/print.php`
- `app/Views/manager/psychology/results.php`
- `assets/js/manager-psychology-results.js`
- `tests/unit/PsychologyReportExportTest.php`

### Koreksi source saat audit akhir

- Statistik deskriptif sekarang mengabaikan nilai `NULL`, string kosong, nilai non-numerik, dan nilai non-finite; nilai yang tidak tersedia tidak dikonversi menjadi skor 0.
- Ditambahkan unit test terarah untuk memastikan nilai hilang tidak memengaruhi jumlah, rata-rata, median, minimum, dan maksimum.
- Pengujian tersebut baru ditambahkan ke source dan belum dijalankan.

### Konsistensi label status FINAL

- Label `FINAL` hanya ditampilkan jika `scoring_status = COMPLETE` dan snapshot ditandai final.
- Snapshot yang belum lengkap tetap menampilkan status scoring sebenarnya, sekalipun flag final pada data lama/inkonsisten bernilai true.
- Satu helper service dipakai oleh daftar hasil, CSV, dan PDF; UI menggunakan label status hasil dari service.
- Ditambahkan unit test untuk kombinasi pending, complete provisional, dan complete final. Belum dijalankan.

## Status verifikasi

Belum dijalankan:
- PHP lint dan JS syntax check.
- PHPUnit.
- Membuka XLSX pada Microsoft Excel/LibreOffice.
- Browser Print / Save as PDF.
- Runtime MySQL dan fixture official pointer, Susulan, mismatch versi, pending/provisional.
- Permission tests, formula injection, dan privacy acceptance.

Status: **IMPLEMENTED SOURCE / VERIFICATION PENDING**. Tidak boleh dianggap operational PASS.


### Batas data skor maksimum per dimensi

- Snapshot tabel `psych_dimension_result` saat ini menyimpan raw score, normalized score, kategori, interpretasi, dan urutan; belum menyimpan maksimum per dimensi.
- Karena itu kolom maksimum dimensi belum ditampilkan pada XLSX/PDF. Nilai maksimum tidak direka dari skor peserta atau skala instrumen umum.
- Jika Master Dokumen nantinya mensyaratkan maksimum per dimensi sebagai keluaran wajib, tambahkan nilai tersebut secara eksplisit ke payload snapshot (atau skema yang disetujui) sebelum dipakai laporan.


### Audit lanjutan — konsistensi laporan individual dan ketahanan XLSX

- Label status pada PDF individual kini mengikuti status scoring: `FINAL` hanya untuk `COMPLETE` + final; hasil yang belum lengkap menampilkan status scoring sebenarnya, bukan `PROVISIONAL` secara keliru.
- Skor per item pada tampilan detail dan PDF individual disembunyikan selama scoring keseluruhan belum `COMPLETE`. Ini mencegah skor parsial terlihat seolah hasil akhir.
- Pembuatan workbook XLSX kini menghapus file sementara juga ketika proses penulisan ZIP melempar exception.
- Sheet Dimensi menolak export jika melewati batas maksimum baris Excel (1.048.576 termasuk header), bukan menghasilkan workbook yang tidak valid.
- Batas peserta tetap 50.000; batas baris sheet Dimensi merupakan guard tambahan karena satu peserta dapat menghasilkan beberapa baris dimensi.

Verifikasi runtime dan syntax tetap pending; perubahan ini adalah source review/fix, bukan klaim functional PASS.

- Ringkasan jumlah `pending_count` kini hanya menghitung hasil dengan versi instrumen yang konsisten tetapi scoring belum COMPLETE. Hasil mismatch dihitung terpisah sehingga tidak menggandakan angka pending.

- Snapshot berstatus `COMPLETE` tetapi `final_score` kosong tidak dihitung sebagai FINAL/PROVISIONAL; dimasukkan ke pending agar ringkasan tidak mengklaim skor lengkap yang tidak tersedia.

### Audit integritas snapshot dan izin export

- Snapshot dengan `scoring_status=COMPLETE` tetapi `final_score` kosong kini diberi status laporan `SCORE_MISSING` pada daftar dan detail; CSV/XLSX tidak mengeluarkan skor/norma/dimensi parsial sebagai hasil lengkap. Kondisi ini masuk hitungan pending, bukan FINAL/PROVISIONAL.
- Export CSV dan XLSX memuat identitas serta skor per peserta. Karena itu controller kini mensyaratkan dua izin sekaligus: `PSYCHOLOGY_EXPORT` dan `PSYCHOLOGY_RESPONSES_VIEW`. Filter route export tetap menjadi lapisan pertama; controller menegakkan izin detail sebagai lapisan kedua.
- PDF individual sudah memakai dua izin yang sama. PDF Jadwal tetap dapat menampilkan ringkasan agregat bagi pemegang izin export tanpa izin melihat respons, sementara baris individual disembunyikan.
- Pemeriksaan source terhadap jalur pointer tetap mensyaratkan pointer cocok pada root jadwal, attempt, dan snapshot; Attempt harus `FINISHED`, hasil `PSYCHOLOGY`, serta versi Attempt harus sama dengan versi Jadwal utama.

Belum dilakukan uji runtime untuk matriks role/permission atau data Susulan; status verifikasi tetap pending.

- Unit test status helper ditambah kasus `SCORE_MISSING` agar status snapshot tanpa skor resmi tidak dapat salah dilabeli sebagai FINAL.

## Audit lanjutan: relasi Jadwal utama dan Susulan

- Query daftar hasil dan CSV/XLSX kini membaca ID Jadwal Attempt beserta `parent_jadwal_id`.
- Sebuah Attempt hanya dianggap terhubung ke root Jadwal jika Attempt berada langsung pada Jadwal utama atau Jadwal Attempt memiliki `parent_jadwal_id` yang menunjuk tepat ke Jadwal utama tersebut.
- Attempt dengan relasi jadwal yang tidak cocok tidak ikut statistik COMPLETE/FINAL/PROVISIONAL; skor individualnya dikosongkan dan dihitung terpisah sebagai `schedule_link_mismatch_count`.
- CSV/XLSX menolak seluruh export jika menemukan relasi Jadwal Attempt yang tidak sah.
- Detail individual menolak snapshot dengan relasi Jadwal yang tidak sah meskipun official pointer ditemukan.
- PDF Jadwal ikut diblokir bila ringkasan mendeteksi mismatch relasi Jadwal.
- Pemeriksaan ini melengkapi validasi versi instrumen; ia tidak menggantikan validasi official pointer, Attempt FINISHED, dan result_type PSYCHOLOGY.
- Perubahan masih source-level. Fixture DB untuk Attempt pada Jadwal utama, Susulan valid, Susulan salah-parent, dan versi berbeda belum dijalankan.

## Audit lanjutan: pointer yang masih menunjuk Attempt pengganti lama

- Query daftar hasil dan CSV/XLSX tidak lagi diam-diam membuang pointer hanya karena Attempt yang ditunjuk bukan FINISHED.
- Status Attempt ikut dibaca dari baris pointer. Pointer yang menunjuk Attempt SUPERSEDED/selain FINISHED ditandai sebagai mismatch status Attempt dan tidak boleh menyumbang skor, statistik COMPLETE, FINAL, atau PROVISIONAL.
- Ringkasan memisahkan `attempt_status_mismatch_count` dari mismatch versi dan relasi Jadwal.
- CSV/XLSX ditolak jika pointer resmi menunjuk Attempt yang bukan FINISHED.
- PDF Jadwal juga diblokir jika ada pointer stale; detail individual sejak awal hanya menerima Attempt FINISHED dan pointer yang tepat.
- Ini menjaga agar hasil Attempt lama tidak tampil sebagai hasil resmi setelah replacement. Saat pengganti belum memiliki snapshot final, laporan tidak menghidupkan kembali skor lama.
- Belum diuji dengan fixture DB replacement berantai; status masih source-level.


## Audit kardinalitas pointer dan konsistensi membership (9 Desember 2026)

### Kontrak skema yang diverifikasi
- `official_result_pointer` memiliki unique key `uq_official_result (root_jadwal_id, peserta_kegiatan_id)`, sehingga secara skema hanya ada satu baris pointer untuk satu membership peserta pada satu Jadwal root.
- `peserta_kegiatan` memiliki unique key `uq_pk_kegiatan_peserta (kegiatan_id, peserta_id)`, sehingga satu peserta hanya mempunyai satu membership pada satu Kegiatan.
- Pointer menyimpan FK terpisah ke root Jadwal, membership, Attempt, dan snapshot; skema belum memiliki composite FK yang memaksa keempat relasi itu cocok satu sama lain.

### Temuan source
Query daftar dan ekspor sebelumnya menghubungkan pointer ke Attempt melalui root dan attempt ID, tetapi tidak membuktikan bahwa `op.peserta_kegiatan_id` sama dengan `attempt.peserta_kegiatan_id`, bahwa membership tersebut milik `attempt.peserta_id`, dan bahwa membership berada pada Kegiatan root. Dengan demikian, pointer yang korup atau tertukar dapat mengaitkan hasil seorang peserta ke membership peserta lain. Unique key saja tidak mencegah ketidakcocokan lintas kolom tersebut.

### Perbaikan source pada PR ini
- Daftar hasil menghitung `membership_mismatch_count`; hasil mismatch tidak masuk statistik COMPLETE/FINAL/PROVISIONAL, agregat skor, atau detail individual yang ditampilkan.
- CSV/XLSX ditolak dengan `PSYCHOLOGY_MEMBERSHIP_MISMATCH` jika pointer, Attempt, identitas peserta, dan Kegiatan membership tidak cocok.
- Detail individual menolak mismatch yang sama; PDF individual mengikuti guard detail.
- Validasi memakai membership ID pointer, membership ID Attempt, `peserta_id`, dan `kegiatan_id` terhadap Kegiatan Jadwal root.

### Batas
Audit ini statis. Belum ada fixture database untuk pointer membership silang, peserta tidak cocok, membership lintas Kegiatan, unique-key collision, atau transaksi konkurensi. Tidak ada klaim operational PASS.


## Regression guard tambahan
- Helper validasi pointer/membership dipusatkan dan diberi unit test untuk mismatch membership ID, peserta, Kegiatan root, serta membership yang tidak ditemukan.
- PDF Jadwal juga menolak laporan ketika daftar menemukan pointer membership mismatch.


## Audit relasi silang pointer (lanjutan)
- Query daftar dan export kini memakai LEFT JOIN untuk mempertahankan baris pointer yang Attempt atau snapshot targetnya hilang/tidak cocok; sebelumnya inner join berpotensi menyembunyikan pointer rusak dari laporan.
- Ditambahkan `pointer_relation_mismatch_count` dan guard untuk memastikan Attempt benar-benar milik Jadwal root yang diminta, snapshot benar-benar milik Attempt yang ditunjuk, serta snapshot bertipe PSYCHOLOGY.
- CSV/XLSX dan PDF Jadwal diblokir jika relasi pointer–Attempt–snapshot rusak. Detail individual tetap fail-closed (hasil tidak ditemukan atau mismatch), bukan menampilkan data yang salah.


## Audit relasi silang pointer–Attempt–snapshot
- Query daftar dan ekspor menggunakan LEFT JOIN agar pointer dengan Attempt/snapshot yang hilang atau tidak cocok tidak hilang diam-diam.
- `pointer_relation_mismatch_count` memeriksa root Attempt, snapshot target, kepemilikan snapshot oleh Attempt, dan `result_type=PSYCHOLOGY`.
- CSV/XLSX dan PDF Jadwal diblokir jika relasi pointer–Attempt–snapshot rusak; detail individual tetap fail-closed.
- Helper relasi dipusatkan dan regression unit test mencakup root berbeda, snapshot hilang, snapshot milik Attempt lain, dan result_type salah. Belum dijalankan.


## Siklus pointer saat replacement (konfirmasi source)
- `AttemptStartService` mengubah Attempt lama dari FINISHED ke SUPERSEDED dan menghapus `official_result_pointer` untuk root + membership + Attempt lama dalam transaksi START yang sama.
- Snapshot Attempt pengganti dibuat ketika Attempt pengganti selesai; `ResultSnapshotService` menulis pointer baru dalam transaksi finalisasi Attempt yang sama. Dengan demikian, skor Attempt lama tidak tetap tampil resmi selama replacement aktif.
- Konsekuensi UI saat ini: peserta tersebut sementara tidak muncul pada daftar hasil berbasis official pointer sampai Attempt pengganti menghasilkan snapshot. Ini bukan kehilangan riwayat—snapshot lama tetap tersimpan—tetapi daftar hasil bukan daftar lengkap seluruh membership selama replacement sedang berjalan. Perlu dipertimbangkan sebagai status operasional terpisah bila Master Dokumen mengharuskan semua peserta selalu terlihat.


## Proteksi finalisasi dan UX integrity mismatch
- UI hasil kini menampilkan rincian semua jenis mismatch pointer/membership/Attempt/Jadwal/versi, serta menonaktifkan export CSV/XLSX, PDF Jadwal, detail terkait, dan finalisasi saat ditemukan mismatch.
- `ResultFinalizationService` menambahkan pemeriksaan server-side untuk jadwal Psikologi sebelum membuat snapshot FINAL. Pointer yang tidak cocok dengan root Attempt, relasi jadwal, membership peserta/Kegiatan, snapshot pemilik, atau result_type ditolak; pemeriksaan tidak mengubah alur finalisasi Akademik.


## Audit koreksi manual → snapshot → pointer → finalisasi
- `ManualOverrideService` mengunci Jadwal utama sebelum koreksi, menolak koreksi setelah FINAL, hanya menerima Attempt FINISHED, dan membuat snapshot baru dalam transaksi yang sama dengan perubahan nilai serta audit log.
- `ResultSnapshotService` memperbarui pointer hanya bila Attempt yang membuat snapshot bukan Attempt yang lebih lama dari target pointer. Koreksi/rescore Attempt lama tidak dapat menggantikan hasil Susulan yang lebih baru; snapshot historis tetap disimpan.
- Finalisasi root mengunci Jadwal utama dan Jadwal Susulan, menolak Attempt aktif, menghitung ulang seluruh Attempt FINISHED, lalu menulis snapshot FINAL dan pointer dalam transaksi finalisasi. Snapshot FINAL hanya dapat dibuat dari scoring COMPLETE.
- Guard pointer finalisasi diperketat: pointer harus menunjuk Attempt FINISHED, membership peserta/Kegiatan yang tepat, Jadwal root/Susulan dalam Kegiatan yang sama, dan snapshot Psikologi milik Attempt yang tepat.
- Ditemukan duplikasi nama method unit test pada file laporan (yang pertama hanya assertion placeholder). Placeholder dihapus; hanya regression test yang benar-benar memanggil helper validasi yang dipertahankan. PHPUnit belum dijalankan.


## Guard terpusat sebelum snapshot Psikologi
- `ResultSnapshotService::create()` kini memvalidasi konteks Attempt Psikologi sebelum menyimpan snapshot/pointer: Attempt harus FINISHED, Jadwal root harus MAIN tanpa parent, Jadwal Attempt harus root atau Susulan langsung dari root, Kegiatan root dan Susulan harus sama, serta membership harus cocok dengan peserta dan Kegiatan root.
- Guard ini mencakup jalur finalize peserta, Paksa Selesai, koreksi manual, rescore, dan finalisasi manager karena semuanya memakai `ResultSnapshotService`.
- Regression unit test helper ditambahkan untuk status SUPERSEDED, peserta membership berbeda, Kegiatan berbeda, parent Susulan salah, dan Kegiatan Jadwal Attempt berbeda. Belum dijalankan.


## Audit rantai Susulan berulang dan finalisasi (10 Desember 2026)

### Konsistensi START dan riwayat Attempt
- START mengambil lock Jadwal root lebih dahulu sebelum mengunci Jadwal yang dipilih. Ini menyelaraskan urutan lock dengan finalisasi root dan membuat START lintas Jadwal utama/Susulan dalam satu kelompok berjalan serial terhadap root yang sama.
- Jadwal Susulan hanya menerima peserta yang tercatat sebagai target aktif (jadwal_peserta_target.status=TARGETED).
- Satu membership peserta hanya dapat memiliki satu Attempt pada satu Jadwal tertentu; source menolak START kedua pada Jadwal yang sama jika riwayat Attempt sudah ada.
- FIRST_ATTEMPT menolak peserta yang sudah mempunyai riwayat Attempt pada root tersebut. REPLACEMENT hanya menerima Attempt terbaru dalam riwayat (urutan attempt_no, lalu ID) jika statusnya masih FINISHED dan membership/root-nya sama dengan target penggantian.
- START replacement membuat Attempt baru, menandai Attempt yang diganti SUPERSEDED, dan menghapus pointer lamanya dalam satu transaksi. Attempt pengganti baru menjadi resmi setelah selesai dan menghasilkan snapshot.
- Rantai penggantian lintas beberapa Jadwal Susulan dimungkinkan selama setiap target replacement menunjuk Attempt FINISHED terbaru. Setiap Jadwal Susulan tetap hanya dapat dipakai sekali oleh membership yang sama.

### Konsistensi pointer dan finalisasi
- Skema attempt.id adalah AUTO_INCREMENT; attempt_no unik untuk pasangan root + membership. Pointer unik untuk pasangan root + membership.
- ResultSnapshotService mempertahankan pointer pada Attempt ID terbesar. Snapshot baru untuk Attempt yang sama memperbarui pointer ke snapshot versi baru; rescore Attempt yang lebih lama tidak dapat memundurkan pointer dari Attempt yang lebih baru.
- Finalisasi mengunci root dan seluruh Jadwal Susulan langsung, menolak jika masih ada Attempt ACTIVE, lalu mengambil Attempt FINISHED. Dalam alur START yang diperiksa, Attempt terdahulu pada rantai replacement sudah SUPERSEDED, sehingga tidak ikut diambil; Attempt replacement terakhir yang FINISHED menjadi target pointer resmi.
- Bila data historis menyimpang dan terdapat lebih dari satu Attempt FINISHED untuk satu membership/root, finalisasi tetap membuat snapshot FINAL bagi setiap Attempt FINISHED. Pointer tetap mengarah ke Attempt dengan ID terbesar, dan laporan berbasis pointer hanya menyajikan Attempt yang ditunjuk. Skema tidak memiliki constraint unik bersyarat yang melarang dua Attempt FINISHED; jaminan satu Attempt FINISHED saat ini bergantung pada transaksi dan aturan service START/replacement.

### Kesimpulan dan batas verifikasi
- Source mendukung Susulan berulang melalui rantai replacement dan menjaga satu pointer resmi per membership/root. Tidak ditemukan kebutuhan perubahan source pada audit statis ini.
- Ketahanan terhadap dua START replacement bersamaan didukung oleh lock root yang sama, tetapi belum dibuktikan melalui uji konkurensi database.
- Fixture berantai (MAIN → SUSULAN 1 → SUSULAN 2), replacement berulang, rescore Attempt lama, replay finalisasi, serta anomali dua Attempt FINISHED belum dijalankan. Status tetap SOURCE AUDIT / VERIFICATION PENDING, bukan operational PASS.


## Audit seluruh pemanggil ResultSnapshotService (10 Desember 2026)
- Jalur peserta FINALIZE memakai AttemptOwnershipService yang memuat domain instrumen; domain Psikologi diteruskan ke snapshot service.
- Jalur Paksa Selesai mengambil domain dari Jadwal Attempt sebelum scoring dan pembuatan snapshot.
- Jalur koreksi manual mengambil psych_instrument_id dari konteks response/Jadwal, lalu mengisinya pada data Attempt sebelum membuat snapshot.
- Jalur finalisasi manager mengisi psych_instrument_id dari Jadwal Attempt yang di-join sebelum memanggil snapshot service.
- Dengan demikian, seluruh pemanggil yang ditemukan mengirimkan domain Psikologi sehingga guard terpusat tidak dilewati karena field domain hilang. Query guard kemudian membaca ulang status FINISHED dan relasi root/Jadwal/membership langsung dari database, bukan mempercayai status pada array pemanggil.
- Pemeriksaan ini statis pada semua pemanggil source yang ditemukan; belum ada test runtime. Jika kelak menambah pemanggil baru, wajib memastikan psych_instrument_id diisi dari sumber Jadwal tepercaya.


## Audit koreksi manual, rescore, dan replay operasi (10 Desember 2026)

### Konsistensi koreksi terhadap FINAL
- ManualOverrideService mengunci Jadwal utama terlebih dahulu; bila Attempt berada pada Susulan, service mengunci Jadwal Susulan setelah root. Ini konsisten dengan urutan lock finalisasi/rescore.
- Koreksi ditolak jika root atau Jadwal Susulan sudah memiliki results_finalized_at, Attempt bukan FINISHED, soal VOID, atau domain/versi instrumen Susulan tidak sama dengan root.
- Psikologi MATRIX tidak dapat dikoreksi manual; TEXT harus berisi jawaban, sedangkan model MANUAL harus memiliki respons yang terisi. Nilai dibatasi 0 sampai max_point dan alasan wajib.
- Perubahan response, score_adjustment_log, snapshot baru, pointer update, dan audit log dilakukan dalam transaksi yang sama. Kegagalan transaksi membatalkan rangkaian perubahan.

### Rescore dan finalisasi berulang
- Rescore dan finalisasi menggunakan jadwal_operations dengan Idempotency-Key, action, root Jadwal, dan payload hash.
- Replay operasi yang sudah COMPLETED tidak membuat snapshot tambahan. Replay finalisasi juga menyelaraskan cap FINAL pada Jadwal Susulan yang belum tercap.
- Rescore menolak hasil yang sudah FINAL; finalisasi menolak Attempt ACTIVE dan scoring yang belum COMPLETE. Kedua operasi mengunci root dan child Jadwal sebelum memproses Attempt.
- Finalisasi membuat snapshot FINAL untuk seluruh Attempt FINISHED. Pointer official tetap hanya menunjuk Attempt terbaru; Attempt FINISHED lama yang masih ada karena anomali historis tidak menjadi hasil resmi jika ID-nya lebih rendah.

### Temuan: koreksi manual belum idempotent
- Endpoint POST manual-score tidak membaca Idempotency-Key dan tabel score_adjustment_log tidak memiliki kolom/unique key operasi. Frontend manager-scoring.js juga mengirim koreksi tanpa key.
- Jika request koreksi berhasil di server tetapi respons hilang lalu operator mengirim ulang, service dapat menulis baris audit koreksi dan snapshot baru lagi untuk nilai/alasan yang sama. Nilai akhir tetap sama, tetapi riwayat dan jumlah snapshot menjadi duplikat.
- Ini tidak mengubah hasil peserta lain dan tidak dapat memundurkan pointer ke Attempt lama, tetapi belum memenuhi ketahanan replay yang sama dengan rescore/finalisasi.
- Perbaikan yang disarankan: tambahkan idempotency key per submit koreksi, payload hash yang mencakup response ID/nilai/alasan, serta penyimpanan key unik dalam transaksi. Perlu upgrade SQL additive dan penyesuaian frontend/controller/service + regression tests. Belum diterapkan pada audit ini agar tidak menambahkan perubahan skema tanpa batch implementasi dan preflight yang sesuai.

### Batas verifikasi
- Pemeriksaan ini source-level. Belum dijalankan uji runtime untuk koreksi setelah FINAL, koreksi Attempt Susulan, replay POST koreksi, replay rescore/finalisasi, rollback transaksi, dan konkurensi koreksi vs finalisasi.
- Status: SOURCE AUDIT / VERIFICATION PENDING.


## Perbaikan idempotensi koreksi manual (10 Desember 2026)

- Endpoint manual-score sekarang menerima header `Idempotency-Key`; format dibatasi 8–128 karakter.
- Frontend membuat satu key untuk kombinasi response ID, nilai, dan alasan. Jika request gagal/timeout lalu isi form tidak berubah, retry memakai key yang sama. Perubahan payload menghasilkan key baru; keberhasilan menghapus key tertunda.
- Service membentuk SHA-256 dari response ID, nilai ternormalisasi empat desimal, dan alasan. Key + hash disimpan pada baris `score_adjustment_log` yang sama dengan adjustment.
- Unique index global mencegah dua request bersamaan dengan key yang sama menulis adjustment ganda. Jika terjadi collision, request yang kalah memuat hasil yang sudah committed; payload berbeda dengan key sama ditolak sebagai `IDEMPOTENCY_KEY_REUSED`.
- Baris log menyimpan `result_snapshot_id` sehingga replay mengembalikan referensi snapshot hasil pertama tanpa membuat adjustment, snapshot, pointer, atau audit log baru.
- Pemeriksaan izin Psikologi tetap dilakukan sebelum replay mengembalikan metadata hasil.
- Upgrade additive: `docs/CBT-HERO_PHASE_9_MANUAL_SCORE_IDEMPOTENCY_UPGRADE.sql`. Kolom baru nullable agar histori lama tetap utuh; unique index mengizinkan banyak NULL.
- **Penting:** jalankan SQL upgrade sebelum deploy source ini. SQL belum dijalankan pada database lokal/hosting.
- Verifikasi PHP lint, JS syntax, PHPUnit, replay request, key reuse dengan payload berbeda, concurrent duplicate, rollback, dan runtime DB masih pending. Status: IMPLEMENTED SOURCE / VERIFICATION PENDING.

- Regression unit test tambahan memeriksa hash stabil untuk skor ekuivalen empat desimal serta perubahan hash saat response ID, skor, atau alasan berubah.
- Replay atas koreksi yang sudah committed tetap mengembalikan hasil yang sama walaupun Jadwal kemudian difinalisasi; pemeriksaan izin Psikologi tetap mendahului replay.


## Audit lanjutan snapshot historis, pointer resmi, PROVISIONAL/FINAL (10 Desember 2026)

### Temuan dan perbaikan export pointer
- Daftar hasil memakai official pointer dan LEFT JOIN sehingga pointer rusak tetap terlihat sebagai mismatch; detail individu hanya menerima snapshot yang persis ditunjuk pointer dan Attempt FINISHED.
- Audit menemukan query CSV/XLSX memakai INNER JOIN untuk Attempt dan snapshot. Pointer yang Attempt/snapshot-nya hilang atau relasinya rusak berpotensi lenyap dari hasil query, sehingga export dapat tampak lengkap padahal baris pointer invalid tidak ikut diperiksa.
- Query export diperbaiki menjadi LEFT JOIN untuk Attempt, Jadwal Attempt, dan snapshot. Filter result_type Psikologi dipindahkan ke kondisi JOIN agar snapshot hilang/salah tipe tetap muncul sebagai baris mismatch dan ditolak oleh guard integritas.
- Ditemukan pula bahwa query export memanggil helper `isPointerRelationConsistent()` tetapi belum memilih alias `matched_attempt_id`, `attempt_root_jadwal_id`, `matched_snapshot_id`, `snapshot_attempt_id`, dan `snapshot_result_type`. Karena helper membaca field tersebut, field yang tidak dipilih menjadi nilai default dan dapat membuat export selalu ditolak. Alias yang dibutuhkan kini dipilih secara eksplisit.
- Unit regression relation diperluas untuk memastikan target Attempt/snapshot yang hilang dinyatakan tidak konsisten.

### Snapshot version dan status final
- Snapshot baru menggunakan `MAX(snapshot_version) + 1` per Attempt. Untuk jalur Psikologi, `ResultSnapshotService` mengunci row Attempt melalui query konteks `FOR UPDATE` sebelum menghitung versi; pemanggil kemudian membuat snapshot dalam transaksi yang sama. Ini menyerialkan pembuatan snapshot pada Attempt yang sama di jalur tersebut.
- Snapshot koreksi/rescore menghasilkan versi baru; snapshot historis tidak ditimpa. Official pointer menunjuk snapshot terbaru dari Attempt resmi, sedangkan guard Attempt ID mencegah snapshot Attempt lebih lama memundurkan pointer dari Attempt Susulan yang lebih baru.
- Finalisasi membuat snapshot baru bertanda FINAL hanya setelah scoring COMPLETE dan final_score tersedia. Snapshot PROVISIONAL sebelumnya tetap menjadi histori, tidak diubah menjadi FINAL; pointer diarahkan ke snapshot FINAL Attempt resmi.
- Daftar, export, dan detail membaca status FINAL dari snapshot yang ditunjuk pointer, bukan dari sekadar keberadaan snapshot FINAL historis lain pada Attempt. Detail juga mensyaratkan snapshot ID yang diminta sama dengan target official pointer.
- Audit source tidak menemukan jalur normal yang mengubah snapshot historis menjadi hasil resmi setelah replacement; Attempt lama ditandai SUPERSEDED dan pointer lamanya dihapus saat replacement dimulai.

### Batas verifikasi
- Perbaikan query export dan regression test sudah masuk source, tetapi PHP lint, PHPUnit, query DB dengan pointer hilang/salah, ekspor CSV/XLSX, dan alur koreksi → rescore → finalisasi belum dijalankan. Status tetap SOURCE FIX / VERIFICATION PENDING.


## Audit 1 dari 2 — konsistensi laporan dan izin ekspor (10 Desember 2026)

### Hasil pemeriksaan
- Daftar hasil dan ringkasan agregat bersumber dari official pointer. Statistik hanya mengambil snapshot yang lolos pemeriksaan relasi pointer–Attempt–snapshot, membership, status FINISHED, Jadwal utama/Susulan, dan versi instrumen.
- CSV menjadi jalur data dasar XLSX; XLSX membentuk sheet Ringkasan dan Dimensi dari baris CSV yang sama. Dengan demikian keduanya berbagi validasi pointer, membership, status Attempt, relasi Jadwal, versi, serta batas 50.000 peserta.
- PDF Jadwal memakai ringkasan dari service daftar hasil. PDF ditolak bila ditemukan mismatch integritas. Baris identitas/skor individual hanya disertakan bila actor memiliki izin melihat respons; statistik agregat tetap tersedia untuk actor yang hanya berhak export.
- PDF individual mengambil detail melalui validasi pointer resmi dan Attempt FINISHED, kemudian controller mensyaratkan izin export sekaligus izin melihat respons.
- Controller CSV/XLSX juga mensyaratkan kedua izin tersebut. Cache-Control no-store/private dipasang pada endpoint laporan; PDF menambah Pragma no-cache dan X-Content-Type-Options.

### Temuan dan perbaikan
- UI sebelumnya menampilkan tombol CSV/XLSX hanya berdasarkan izin PSYCHOLOGY_EXPORT, sedangkan endpoint dengan benar mensyaratkan PSYCHOLOGY_EXPORT + PSYCHOLOGY_RESPONSES_VIEW. Actor export-only akan melihat tombol yang selalu berakhir 403.
- Tombol CSV dan XLSX kini hanya dirender bila kedua izin tersedia. Tombol PDF Jadwal tetap dapat tampil dengan izin export karena PDF Jadwal mendukung mode agregat tanpa identitas individu.

### Batas dan status
- Audit ini source-level; belum menjalankan acceptance dengan role export-only, response-view-only, gabungan, maupun tanpa kedua izin.
- Belum menjalankan perbandingan dataset runtime antara ringkasan, CSV, XLSX, dan PDF pada fixture yang sama. Source menunjukkan CSV/XLSX berbagi jalur, sedangkan PDF menggunakan ringkasan service yang sama; kesetaraan hasil tetap perlu dibuktikan dengan DB fixture.
- Status: SOURCE AUDIT + UI PERMISSION FIX / VERIFICATION PENDING.


## Audit 2 dari 2 — batas data individual, agregat, dan detail peserta (10 Desember 2026)

### Hasil pemeriksaan
- Endpoint daftar hasil memakai izin `psychology.results.view`; service hanya mengembalikan baris peserta dan snapshot ID bila actor juga memiliki `PSYCHOLOGY_RESPONSES_VIEW`. Tanpa izin tersebut, actor menerima ringkasan agregat saja dan `items=[]`.
- Endpoint detail memakai filter `psychology.responses.view`. Service mensyaratkan snapshot yang diminta tepat sama dengan official pointer, Attempt FINISHED, result_type PSYCHOLOGY, root MAIN, membership peserta/Kegiatan cocok, Jadwal Attempt adalah root atau Susulan langsung, dan versi instrumen sama.
- PDF individual dilindungi filter export dan pemeriksaan controller yang mensyaratkan kedua izin: export + response-view. Tombol PDF Individual juga hanya ditampilkan saat kedua izin tersedia.
- PDF Jadwal mempertahankan mode agregat bagi actor export-only. Saat response-view tidak ada, template menampilkan pemberitahuan dan tidak merender tabel identitas/skor individual.
- Detail UI dan PDF menyembunyikan skor total, normalisasi, norma, interpretasi, serta skor item ketika scoring belum COMPLETE. COMPLETE tanpa final_score dinormalisasi menjadi SCORE_MISSING pada service detail.
- Seluruh output dinamis pada template cetak menggunakan escaping; detail jawaban ditampilkan sebagai teks JSON, bukan HTML aktif. Cache laporan menggunakan no-store/private dan PDF menambahkan no-cache.
- Route memisahkan izin results-view, response-view, export, scoring, dan audit. Pemeriksaan controller menambah lapisan kedua untuk export individual/PDF individual.

### Kesimpulan
- Tidak ditemukan jalur pada source yang membuat actor tanpa response-view menerima daftar skor individual melalui endpoint hasil, detail, CSV/XLSX, atau PDF.
- Tidak ditemukan jalur PDF Jadwal yang menampilkan baris individual kepada actor export-only; mode agregat tetap tersedia sesuai pemisahan izin.
- Guard detail menolak snapshot historis yang tidak lagi ditunjuk official pointer, termasuk Attempt yang sudah digantikan.

### Batas verifikasi
- Kesimpulan ini berdasarkan pembacaan source dan route, bukan uji role matrix runtime. Masih perlu uji actor: results-view saja; results-view + response-view; export saja; export + response-view; response-view saja; serta akses tanpa izin.
- Belum ada fixture DB untuk membandingkan satu peserta yang sama pada index/detail/CSV/XLSX/PDF, termasuk status PENDING, SCORE_MISSING, PROVISIONAL, FINAL, dan Attempt replacement.
- Belum dilakukan uji browser print, cache browser/proxy, atau inspeksi file hasil di Excel/LibreOffice.
- Status: SOURCE AUDIT COMPLETE FOR THIS PASS / RUNTIME VERIFICATION PENDING.


## Audit integrasi 1 dari 2 — koreksi manual dan refresh UI (10 Desember 2026)

### Temuan
- Setelah POST koreksi manual berhasil, frontend memanggil `loadResponses(question_id)` tanpa `scoring_revision_id`.
- Fungsi `loadResponses(questionId, revisionId)` mencari pasangan question + revision secara ketat. Nilai revision yang hilang menjadi `NaN`, sehingga baris soal tidak ditemukan dan panel respons tidak memuat ulang hasil koreksi yang baru tersimpan.
- Dampaknya bukan kehilangan transaksi: koreksi, snapshot, dan pointer tetap tersimpan; masalah berada pada refresh UI setelah server mengembalikan sukses.

### Perbaikan
- Pemanggilan refresh kini mengirim `state.selectedQuestion.scoring_revision_id` bersama question ID.
- Perbaikan dilakukan di `assets/js/manager-scoring.js` pada commit `972c952acc07becd77b82a334e4e52e035eca162`.

### Verifikasi
- Source diff telah diperiksa untuk memastikan parameter revisi dikirim.
- Belum menjalankan browser acceptance atau uji koreksi manual terhadap database. Status: SOURCE FIXED / RUNTIME PENDING.

## Audit integrasi 2 dari 2 — transaksi koreksi, snapshot, pointer, dan finalisasi (10 Desember 2026)

### Hasil source audit
- Koreksi manual mengunci Jadwal utama terlebih dahulu, kemudian Jadwal Susulan bila ada, lalu response/Attempt. Finalisasi mengunci Jadwal utama dan seluruh Jadwal Susulan sebelum memeriksa Attempt aktif dan membangun snapshot. Pola ini konsisten dengan urutan lock root → child yang dipakai pada START Susulan.
- Koreksi manual hanya menerima Attempt FINISHED; menolak Jadwal utama/Susulan yang sudah FINAL, item VOID, MATRIX Psikologi, respons kosong, versi/domain instrumen yang tidak cocok, dan skor di luar rentang 0..max_point.
- Idempotency key manual terikat pada response ID, skor yang dinormalisasi 4 desimal, dan alasan. Replay dengan payload sama mengembalikan snapshot koreksi terdahulu; payload berbeda ditolak. Unique key di `score_adjustment_log` menjadi perlindungan request bersamaan. Audit log, response update, snapshot, pointer, dan idempotency record berada dalam transaksi yang sama.
- Snapshot Psikologi memeriksa ulang Attempt FINISHED, root MAIN, hubungan Jadwal root/Susulan, Kegiatan, dan membership peserta sebelum insert.
- Official pointer tidak mundur ke Attempt ID lebih kecil; snapshot baru pada Attempt yang sama dapat memperbarui pointer. Ini menjaga rescore Attempt lama agar tidak menggantikan hasil Susulan yang lebih baru.
- Finalisasi hanya dari Jadwal MAIN, menolak Attempt ACTIVE, memvalidasi official pointer dan konsistensi domain/versi, serta menolak scoring yang belum COMPLETE. Snapshot FINAL dan status finalisasi root/Susulan ditulis dalam satu transaksi.
- Replay finalisasi tetap memvalidasi operasi idempotency setelah Jadwal FINAL; request key yang sama dapat mengembalikan state final, sedangkan konflik key ditolak.

### Batas verifikasi dan risiko tersisa
- Belum menjalankan uji concurrency nyata untuk koreksi vs finalisasi, START Susulan vs finalisasi, dua koreksi bersamaan, dan replay key bersamaan.
- Upgrade SQL Phase 9 untuk kolom/index idempotency manual masih wajib dijalankan sebelum source terkait di-deploy; belum dieksekusi pada database pengguna.
- Belum menjalankan PHPUnit, PHP lint, DB fixture, maupun end-to-end correction → rescore → finalization.
- Source audit tidak membuktikan perilaku lock engine/database pada instalasi aktual. Status: SOURCE AUDIT COMPLETE / DATABASE AND CONCURRENCY VERIFICATION PENDING.

## Audit integritas finalisasi snapshot terhadap Jadwal root

Audit lanjutan menemukan bahwa jalur laporan sebelumnya memvalidasi pointer, Attempt, membership, relasi Jadwal, dan versi instrumen, tetapi belum memastikan status is_final dan finalized_at snapshot cocok dengan jadwal.results_finalized_at pada Jadwal utama. Akibatnya, data historis yang korup berpotensi diberi label FINAL/PROVISIONAL hanya dari flag snapshot.

Perbaikan source:
- PsychologyResultService::index() kini menghitung finalization_mismatch_count; snapshot FINAL wajib scoring_status=COMPLETE, final_score tersedia, dan finalized_at identik dengan results_finalized_at Jadwal root.
- Snapshot PROVISIONAL hanya sah bila Jadwal root belum difinalisasi dan finalized_at snapshot kosong.
- Mismatch dikeluarkan dari statistik COMPLETE/FINAL/PROVISIONAL dan tidak menampilkan skor sebagai hasil resmi.
- CSV/XLSX, PDF Jadwal, detail hasil, dan PDF individual menolak mismatch finalisasi.
- UI memblokir ekspor/finalisasi serta akses detail untuk baris yang memiliki mismatch finalisasi.
- PDF Jadwal menampilkan indikator mismatch finalisasi.

Unit test untuk FINAL cocok/tidak cocok, PROVISIONAL sebelum/sesudah finalisasi, dan snapshot FINAL yang belum COMPLETE telah ditambahkan. PHPUnit dan pengujian database belum dijalankan; status tetap source-level / verification pending.

## Audit latest Attempt dan latest snapshot pada official pointer

Audit lanjutan menemukan bahwa pemeriksaan relasi pointer sebelumnya hanya membuktikan baris Attempt dan snapshot yang ditunjuk memang saling terhubung. Pemeriksaan itu belum membuktikan pointer menunjuk Attempt FINISHED terbaru untuk membership peserta dan snapshot dengan snapshot_version tertinggi pada Attempt tersebut. Pointer stale dapat menyebabkan laporan membaca hasil lama meskipun relasi FK valid.

Perbaikan source:
- Query hasil dan CSV/XLSX menghitung latest_finished_attempt_id per root Jadwal + membership dan latest_snapshot_version per Attempt.
- Index menandai attempt_pointer_latest dan snapshot_pointer_latest; keduanya menjadi syarat statistik COMPLETE/FINAL/PROVISIONAL.
- CSV/XLSX, PDF Jadwal, detail, dan PDF individual menolak pointer ke Attempt pengganti lama atau snapshot versi lama.
- UI menampilkan kedua mismatch dan memblokir ekspor, finalisasi, serta detail pada baris yang terdampak.
- Printable report menampilkan jumlah mismatch pointer Attempt dan snapshot.
- Unit test helper ditambahkan untuk pointer valid, pointer Attempt lama, dan snapshot versi lama.

Catatan: pemeriksaan ini menggunakan MAX(id) untuk urutan Attempt FINISHED dan MAX(snapshot_version) untuk riwayat snapshot dalam Attempt, sesuai kontrak ID Attempt yang meningkat dan unique (attempt_id, snapshot_version). Fixture DB replacement berantai dan PHPUnit belum dijalankan.

## Audit kontrak skor normalisasi pada laporan

Audit terhadap PsychologyScoringService memastikan formula V1 yang didukung adalah PERCENT_OF_MAX dan payload menyimpan normalization_formula serta normalization_status. Jalur laporan sebelumnya hanya memeriksa nilai normalized_score tidak NULL/numerik; payload lama atau rusak dapat membawa nilai normalisasi walau status formula tidak APPLIED.

Perbaikan source:
- Statistik total dan dimensi hanya mengagregasi normalisasi jika normalization_status=APPLIED dan normalization_formula=PERCENT_OF_MAX.
- Detail UI/PDF individual menyamarkan skor normalisasi bila formula tidak benar-benar diterapkan.
- CSV/XLSX hanya mengisi sel normalisasi untuk formula yang APPLIED; nilai null, non-finite, atau di luar 0–100 menjadi kosong.
- Statistik dimensi memakai hanya nilai normalisasi valid 0–100 dari snapshot yang memenuhi kontrak formula.
- Ditambahkan unit test untuk status/formula, batas 0 dan 100, nilai di luar rentang, INF, dan null.

PHPUnit dan fixture DB belum dijalankan; status tetap source-level / verification pending.

## Quality Gate setelah audit laporan (10 Desember 2026)
- Commit: ed072f5e6bf360df4cdfe6569e22492d5b1f7905.
- GitHub Actions run #215: PHP lint PASS pada PHP 8.2 dan 8.3; PHPUnit PASS 42 tests / 106 assertions pada kedua versi; JavaScript syntax PASS.
- Run sebelumnya gagal karena satu regression test memanggil nama helper dan signature yang tidak sesuai pada ResultSnapshotService. Test diperbaiki agar menguji isAttemptContextConsistent dengan kedua argumen yang diwajibkan; run #215 kemudian PASS.
- CI ini hanya quality gate static/unit. DB integration, fixture replacement/pointer, MySQL/MariaDB query execution, Excel/LibreOffice opening, browser Print, permission matrix, dan concurrency masih pending.

## Audit batas dataset dan performa export (10 Desember 2026)

Audit menemukan daftar hasil (`index`) dan PDF Jadwal menggunakan seluruh pointer tanpa batas baris. Export CSV/XLSX sudah memiliki batas peserta, tetapi query skor dimensi sebelumnya membentuk satu `WHERE IN` hingga 50.000 snapshot ID. XLSX juga baru memeriksa kapasitas sheet dimensi setelah membangun sebagian besar baris di memori.

Perbaikan source:
- Daftar hasil dan PDF Jadwal dibatasi maksimal 10.000 baris; query mengambil maksimal 10.001 untuk mendeteksi overflow dan mengembalikan HTTP 413 `REPORT_TOO_LARGE` secara fail-closed.
- Export CSV/XLSX dibatasi maksimal 50.000 peserta dengan query limit 50.001 untuk mendeteksi overflow.
- Pengambilan `psych_dimension_result` dipecah menjadi kelompok maksimal 500 snapshot ID per query, menghindari satu IN-list sangat besar.
- XLSX menghitung kapasitas sheet Dimensi sebelum membentuk array worksheet; batas operasional ditetapkan 100.000 baris per workbook (lebih rendah dari batas teknis Excel 1.048.576) untuk menjaga penggunaan memori, selain tetap mematuhi batas teknis Excel.
- `result_count` internal ditambahkan pada hasil export CSV agar XLSX dapat melakukan preflight tanpa menghitung baris CSV secara keliru saat isi teks mengandung newline.
- Regression test ditambahkan untuk batas dataset dan batas kapasitas worksheet Excel.

Indeks schema yang mendukung jalur ini sudah ditemukan: unique `(attempt_id, snapshot_version)` pada `result_snapshot`, index `(root_jadwal_id, peserta_kegiatan_id)` pada `attempt`, unique `(root_jadwal_id, peserta_kegiatan_id)` pada `official_result_pointer`, dan unique `(result_snapshot_id, psych_dimension_id)` pada `psych_dimension_result`. Query plan aktual tetap perlu diperiksa pada DB lokal.

Catatan: ini membatasi ukuran hasil yang dimuat ke memori, tetapi implementasi XLSX masih membangun CSV, array worksheet, XML, dan bytes workbook di memori/temp secara berurutan. Untuk export skala besar, streaming XLSX ke file/temp storage masih menjadi optimasi lanjutan. Query plan, penggunaan memori, dan pengujian DB belum dijalankan.

### Pemeriksaan Attempt FINISHED tanpa official pointer
- Ditambahkan pemeriksaan terhadap Attempt FINISHED terbaru per root Jadwal + membership yang tidak memiliki baris `official_result_pointer` yang menunjuk Attempt tersebut.
- Ringkasan UI menampilkan `missing_official_pointer_count`; mismatch memblokir ekspor/finalisasi melalui flag integritas.
- CSV/XLSX dan PDF Jadwal ditolak HTTP 409 jika ada Attempt FINISHED terbaru yang belum memiliki official pointer, sehingga daftar hasil yang tampak lengkap tidak menyembunyikan Attempt yang hilang.
- Pemeriksaan mencakup seluruh Attempt FINISHED terbaru dalam kelompok root Jadwal + membership, termasuk jika relasi Jadwal Attempt ternyata malformed; kondisi malformed tidak boleh membuat Attempt hilang dari rekonsiliasi.
- Query memakai index existing `attempt(root_jadwal_id, peserta_kegiatan_id)` dan unique `official_result_pointer(root_jadwal_id, peserta_kegiatan_id)`; execution plan belum diperiksa di DB aktual.

## Quality Gate batas dataset dan pointer hilang (10 Desember 2026)
- Commit: `5d5b3567f462ac066bf4f29963956dd3ee58be7a`.
- GitHub Actions run #243: PHP lint PASS pada PHP 8.2 dan 8.3; PHPUnit PASS 43 tests / 112 assertions pada kedua versi; JavaScript syntax PASS.
- Perubahan mencakup limit index 10.000 baris, export 50.000 peserta, chunk query dimensi 500 snapshot ID, batas operasional XLSX 100.000 baris Dimensi, dan deteksi Attempt FINISHED terbaru tanpa official pointer.
- Run #237 pada commit sebelum pengetatan query missing-pointer juga PASS 43 tests / 112 assertions; run #243 adalah quality gate untuk source akhir setelah query missing-pointer disederhanakan.
- DB integration, EXPLAIN/query plan, pengukuran memori, validasi file Excel/LibreOffice, browser Print, dan concurrency tetap pending.

### Batas antrean koreksi manual
- Audit menemukan `pendingScoring()` juga mengambil seluruh respons NEEDS_REVIEW/PENDING_MANUAL tanpa limit.
- Query kini mengambil maksimal 10.001 baris untuk mendeteksi overflow dan menolak antrean di atas 10.000 respons dengan HTTP 413; tidak mengembalikan antrean terpotong yang berisiko memberi kesan semua koreksi sudah tampil.
- Audit history sudah memiliki batas tetap 200 record; detail individual dibatasi pada item dalam satu Attempt.

## Quality Gate final audit batas dataset (10 Desember 2026)
- Commit: `4d3c6369f02d9b67d9efe0f27213a022222202ae`.
- GitHub Actions run #251: PHP lint PASS pada PHP 8.2 dan 8.3; PHPUnit PASS 43 tests / 113 assertions pada kedua versi; JavaScript syntax PASS.
- Run ini mencakup batas antrean koreksi manual 10.000 respons selain semua pengamanan dataset dan pointer yang dicatat di atas.
- Pengujian DB, EXPLAIN/query plan, pengukuran memori aktual, Excel/LibreOffice, browser Print, dan concurrency tetap pending.
