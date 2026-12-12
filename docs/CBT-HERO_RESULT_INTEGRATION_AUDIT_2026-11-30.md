# CBT-HERO — Audit Integrasi Hasil Akademik & Psikologi

Tanggal: 30 November 2026  
Branch: `feat/batch-5g-integration-hardening`  
Status: **SOURCE AUDIT + FIXES APPLIED — FOCUSED CI PASS; FULL OPERATIONAL ACCEPTANCE DEFERRED**

## Cakupan audit

- Official result pointer dan snapshot
- Hasil Akademik aktif, detail, ekspor XLSX/PDF
- Rekap nilai lintas mata pelajaran
- Analisis soal dari official snapshot
- Hasil Psikologi, statistik deskriptif, detail, pending manual scoring, CSV
- Rescore, finalisasi, dan koreksi nilai
- Konsistensi hasil Jadwal utama dan Susulan

## Temuan dan perbaikan

### R01 — Scoring Akademik memakai revisi soal aktif

**Temuan:** `AcademicScoringService` sebelumnya join `soal_revision` melalui `soal.current_revision_no`. Ini memungkinkan perubahan soal setelah Preparation memengaruhi Rescore Attempt yang sudah menggunakan Prepared Assignment lama.

**Perbaikan:** scoring sekarang join langsung melalui `prepared_assignment_item.soal_revision_id`. Kunci jawaban, tipe, maksimum nilai, numeric tolerance, accepted answer, dan revision scoring mode berasal dari revisi yang dibekukan di assignment.

### R02 — Bobot tipe soal memakai konfigurasi Bank terkini

**Temuan:** scoring sebelumnya membaca `bank_type_config.weight_percent` saat Rescore, padahal Preparation sudah menyimpan bobot pada `prepared_assignment_item.metadata_json.weight_percent`.

**Perbaikan:** scoring menggunakan bobot yang tersimpan pada metadata Prepared Assignment. Perubahan konfigurasi Bank setelah assignment dipakai tidak mengubah bobot Attempt historis.

### R03 — Batas nilai koreksi manual memakai revisi soal terkini

**Temuan:** validasi nilai manual sebelumnya join revisi soal melalui `current_revision_no`, sehingga batas maksimum koreksi dapat berubah setelah ujian.

**Perbaikan:** validasi memakai `pai.soal_revision_id`; untuk domain Psikologi yang tidak memiliki `soal_revision_id` akademik, fallback tetap menggunakan `metadata_json.max_point` assignment.

### R04 — Live Scoring dan workspace Penilaian belum mengikuti revisi assignment

**Temuan:** Live Scoring, daftar soal Penilaian, dan daftar respons sebelumnya membaca revisi aktif atau mengelompokkan hanya berdasarkan ID soal. Hasil live board dan target koreksi berisiko berbeda dari Prepared Assignment yang sebenarnya dikerjakan.

**Perbaikan:** Live Scoring memakai revisi dan bobot metadata assignment. Penilaian Manager mengelompokkan soal berdasarkan `pai.soal_revision_id`, menghitung respons per revisi, dan mengirim `revision_id` saat membuka daftar jawaban.

## Perilaku laporan yang diverifikasi pada source

- Hasil Akademik mengambil snapshot yang ditunjuk `official_result_pointer`, bukan menghitung ulang nilai pada saat membuka laporan.
- Detail hasil membaca item snapshot dan revision ID yang tersimpan di payload; data soal historis ditampilkan dari revision tersebut.
- Ekspor XLSX menggunakan inline string XML untuk teks, sehingga teks peserta tidak menjadi formula spreadsheet. PDF/print menggunakan data laporan yang sama.
- Rekap Nilai hanya memasukkan nilai ke rata-rata jika snapshot `is_final=1` dan `final_score` tidak NULL; hasil provisional dibiarkan kosong.
- Analisis Soal menggunakan item pada official snapshot dan mengecualikan state pending dari denominator skor. Analisis sekarang dikelompokkan per `scoring_revision_id`, bukan hanya ID soal; detail dan ekspor menampilkan revisi agar statistik dari konten berbeda tidak tercampur.
- Hasil Psikologi dipisahkan melalui `result_type=PSYCHOLOGY`; statistik hanya memakai scoring COMPLETE; pending manual scoring tersedia terpisah.
- Ekspor Psikologi melindungi teks dari CSV formula injection dan mencatat audit export.
- Snapshot lama dipertahankan; official pointer memilih Attempt terbaru menurut ID dan tidak mundur saat snapshot Attempt lebih lama di-rescore.

### R05 — Answer Sync Akademik masih membaca revisi soal aktif

**Temuan:** jalur Answer Sync sebelumnya join `soal_revision` melalui `soal.current_revision_no` dan mengambil scoring mode dari konfigurasi Bank terkini. Ini tidak konsisten dengan Prepared Assignment yang sudah membekukan revisi.

**Perbaikan:** Answer Sync sekarang join langsung `soal_revision.id = prepared_assignment_item.soal_revision_id` dan memakai scoring mode dari revisi tersebut. Validasi jawaban offline yang baru disinkronkan mengikuti kontrak soal yang benar-benar diberikan kepada peserta.

### R06 — Label dimensi Psikologi masih bergantung pada master yang dapat berubah

**Temuan:** versi instrumen hanya menyimpan ID dimensi. Scoring dan halaman hasil membaca `code`/`name` dari master `psych_dimension`; rename dimensi dapat mengubah label pada hasil historis.

**Perbaikan:** ditambahkan migration snapshot label dimensi pada `psych_version_dimension` dan `psych_dimension_result`. Versi instrumen, fingerprint, scoring, detail, ringkasan, dan CSV menggunakan label snapshot. Data lama di-backfill memakai label master saat migration dijalankan sebagai best-effort karena nama historis sebelumnya tidak disimpan.

### R07 — Jawaban tertulis kosong Psikologi masuk antrean koreksi manual

**Temuan:** `PsychologyAnswerService::validate()` menandai payload `null` pada mode `TEXT` sebagai `PENDING_MANUAL`, sedangkan `PsychologyScoringService` sudah memperlakukan jawaban kosong sebagai `AUTO_ZERO`. Akibatnya, antrean koreksi dapat menampilkan jawaban kosong seolah-olah perlu dinilai manual.

**Perbaikan:** payload null untuk mode TEXT kini menghasilkan `AUTO_ZERO` dengan skor nol. Antrean koreksi juga menyaring respons TEXT kosong/whitespace yang tersimpan dengan status lama `PENDING_MANUAL`, tetapi tetap mempertahankan jawaban tertulis nonkosong dan item `NEEDS_REVIEW`.

### R08 — Perubahan BUKA/TAHAN membuat Prepared Assignment stale

**Temuan:** fingerprint Preparation Akademik dan Psikologi sebelumnya memasukkan `access_state`. Perubahan operasional BUKA/TAHAN dapat membuat assignment READY dianggap stale walaupun isi soal/instrumen dan kontrak assignment tidak berubah.

**Perbaikan:** `access_state` dikeluarkan dari fingerprint Preparation Akademik dan Psikologi. Status BUKA/TAHAN tetap diperiksa pada jalur START; perubahan akses tidak memerlukan rebuild assignment. Pengaturan `tampilkan_nilai_saat_selesai` Akademik juga dikeluarkan karena hanya mengatur visibilitas hasil pada respons selesai, bukan kontrak assignment. Acceptance 5G-32 dan 5G-33 mencakup kedua perubahan.

### R09 — Portal peserta hanya memeriksa status READY, bukan fingerprint

**Temuan:** discovery portal peserta sebelumnya menganggap setiap `prepared_assignment` berstatus READY sebagai assignment yang siap START. Jika struktur Jadwal/Preparation berubah sehingga fingerprint tidak lagi cocok, portal dapat menampilkan tombol mulai walaupun `AttemptStartService` akan menolak dengan `NOT_PREPARED`.

**Perbaikan:** discovery kini memanggil readiness gate yang sama dengan START melalui `PreparationService::readyAssignmentForStart()`, termasuk dispatch ke Psychology Preparation. Assignment stale tidak lagi ditampilkan sebagai siap dimulai. Acceptance 5G-34 ditambahkan.

### R10 — Media pada opsi instrumen Psikologi belum praktis dari builder

**Temuan:** layanan attachment media Psikologi sudah menerima token media pada konten pertanyaan maupun opsi, dan Preparation sudah memasukkan referensi media revisi Psikologi ke manifest assignment. Namun UI builder hanya menyediakan tombol upload yang menyisipkan token ke konten pertanyaan; pengguna belum mendapat cara praktis untuk mengarahkan upload ke opsi tertentu.

**Perbaikan:** builder kini menyediakan target `option_key`. Jika diisi, upload memvalidasi bahwa tepat satu opsi pada JSON opsi cocok, lalu menyisipkan token ke `content_html` opsi tersebut. Jika kosong, perilaku lama menyisipkan ke konten pertanyaan. Acceptance 5G-35 ditambahkan. Ini melengkapi jalur input; verifikasi tampilan aktual pada renderer tetap bagian dari uji browser/mobile menyeluruh.

## Batasan / tindak lanjut

1. Statistik Psikologi saat ini statistik deskriptif skor mentah, bukan norma, diagnosis, atau interpretasi klinis.
2. Label dimensi Psikologi sudah dibekukan pada `psych_version_dimension` saat versi instrumen disimpan dan disalin ke `psych_dimension_result` saat snapshot hasil dibuat. Migration Phase 5G melakukan backfill best-effort untuk data lama; untuk hasil lama, label historis sebelum migration tidak dapat dipulihkan bila sebelumnya sudah berubah.
3. Hasil Psikologi saat ini tidak ditampilkan ke peserta pada halaman selesai; hanya manager yang memiliki permission dapat melihat hasil. Perlakuan ini adalah default privasi saat ini.
4. Rekap Akademik dan hasil Psikologi memang dua ruang laporan terpisah; belum ada agregasi lintas-domain dan tidak boleh mencampur skor Psikologi ke rata-rata nilai akademik.
5. Acceptance 5G-25 sampai 5G-31 memverifikasi pemisahan revisi pada analisis item, Live Scoring, dan workspace Penilaian.
6. Media opsi Psikologi kini dapat diunggah melalui target `option_key`; tampilan token/media di browser dan mobile tetap harus diverifikasi pada tahap pengujian.\n7. Riwayat koreksi kini tersedia per response pada workspace Penilaian melalui endpoint terlindungi; data menampilkan nilai lama/baru, alasan, waktu, dan ID manager. Nama manager belum ditampilkan, hanya ID.\n8. Belum dijalankan PHP lint, SQL migration, PHPUnit, API integration, concurrency, browser/mobile/offline, fixture export, dan regression test. Migration `CBT-HERO_PHASE_5G_PSYCHOLOGY_DIMENSION_SNAPSHOT_UPGRADE.sql` serta `CBT-HERO_PHASE_6D_ANSWER_SYNC_PAYLOAD_HASH_UPGRADE.sql` wajib diterapkan sesuai urutan dokumentasi sebelum deployment.

## Acceptance tambahan

- 5G-24: perubahan revisi soal/bobot Bank setelah assignment dipakai tidak mengubah hasil Rescore atau batas koreksi manual Attempt lama.
- 5G-32: perubahan operasional BUKA/TAHAN tidak mengubah fingerprint Prepared Assignment Akademik maupun Psikologi; START tetap tunduk pada access state terbaru.
- 5G-33: perubahan `tampilkan_nilai_saat_selesai` tidak mengubah fingerprint Prepared Assignment Akademik; respons selesai mengikuti pengaturan Jadwal terbaru.
- 5G-34: portal peserta memakai pemeriksaan fingerprint Preparation yang sama dengan server START sehingga assignment stale tidak ditampilkan siap dimulai.
- 5G-35: media upload Psychology builder dapat diarahkan ke opsi melalui `option_key`; media direferensikan pada revisi item dan Prepared Assignment manifest.

**Jangan merge/deploy sebelum tahap pengujian menyeluruh.**


### R11 — Rekap dan operasi hasil Psikologi belum menolak versi instrumen lintas Susulan yang menyimpang

**Temuan:** root Jadwal dan Susulan semestinya memakai satu versi instrumen Psikologi yang sama. Namun rekap dimensi dan CSV sebelumnya mengandalkan asumsi tersebut tanpa memeriksa versi yang benar-benar dipakai Attempt. Jika data jadwal menyimpang akibat data lama atau perubahan manual, statistik dapat mencampur versi; detail juga belum memastikan versi Attempt sama dengan root.

**Perbaikan:** daftar hasil menandai Attempt dengan versi berbeda dan mengeluarkannya dari statistik; UI memberi peringatan serta menonaktifkan export. Export server menolak seluruh berkas jika ditemukan ketidaksesuaian versi. Detail hanya dibuka bila Attempt dan root memakai versi yang sama. Antrean koreksi dibatasi ke versi root. Rescore dan finalisasi juga memeriksa domain serta versi setiap Attempt sebelum membuat snapshot; operasi dibatalkan jika ada campuran domain/versi. Pemeriksaan ini bersifat fail-closed, bukan auto-migrasi data.



### R12 — Nilai snapshot yang versi instrumennya menyimpang masih terlihat pada tabel hasil

**Temuan:** setelah deteksi mismatch versi ditambahkan, baris masih menampilkan skor snapshot lama walaupun statistik dan detail sudah diblokir. Ini berisiko dibaca sebagai nilai resmi Jadwal utama.

**Perbaikan:** untuk Attempt mismatch, daftar hasil kini mengosongkan skor dan mengganti status menjadi `VERSION_MISMATCH`. Baris tetap terlihat agar operator dapat mengidentifikasi data yang perlu ditelusuri, tetapi tidak menampilkan angka sebagai hasil resmi. Acceptance 5G-37 ditambahkan.

### R13 — Pengamanan cache dan audit akses antrean koreksi Psikologi

**Temuan:** endpoint API sudah mengirim `Cache-Control: no-store, private`, tetapi halaman shell manager belum menetapkan kebijakan cache. Cabang antrean koreksi yang sudah FINAL juga kembali lebih awal sebelum mencatat akses.

**Perbaikan:** halaman Hasil Psikologi manager kini menetapkan `no-store, private`. Akses antrean koreksi tetap dicatat di audit log meskipun Jadwal sudah FINAL dan antrean kosong. Acceptance 5G-38 ditambahkan.

### Hak akses hasil Psikologi — keputusan kebijakan masih diperlukan

Seluruh halaman dan API Hasil Psikologi saat ini dilindungi permission `master.exam.manage`, sama dengan modul ujian lain. Ini mencegah akses publik/tanpa otorisasi, tetapi belum memisahkan hak melihat hasil Psikologi dari hak mengelola ujian. Karena hasil Psikologi bersifat sensitif, granular role (misalnya petugas Psikologi khusus) tidak akan saya ciptakan sepihak. Sebelum produksi, pemilik sistem perlu menetapkan siapa yang boleh melihat, mengoreksi, dan mengekspor hasil. Sampai ada keputusan, akses tetap mengikuti permission manager yang sudah ada dan harus dianggap sebagai batasan kebijakan yang belum diselesaikan.


### R14 — Koreksi manual belum menolak Attempt Susulan yang domain/versi instrumennya menyimpang

**Temuan:** finalisasi dan rescore sudah fail-closed untuk grup root/Susulan yang mencampur domain atau versi instrumen. Namun jalur koreksi manual masih dapat menulis skor dan snapshot untuk Attempt Susulan yang menyimpang sebelum finalisasi ditolak.

**Perbaikan:** koreksi manual kini mengunci root lalu child, membandingkan domain, ID instrumen, dan ID versi instrumen sebelum mengubah respons. Ketidaksesuaian ditolak dengan `PSYCHOLOGY_VERSION_MISMATCH`; tidak ada perubahan skor/log/snapshot. Acceptance 5G-39 ditambahkan.

### R15 — Gate Exambro sebelumnya hanya memeriksa keberadaan string proof

**Temuan:** START/RESUME hanya menolak proof kosong. String sembarang yang tidak kosong berpotensi lolos, padahal verifier signature/challenge APK belum dibuat. Acceptance E65 sudah menyebut verifier sebagai syarat, tetapi implementasi belum memenuhi verifikasi tersebut.

**Perbaikan pengamanan sementara:** Jadwal dengan `exam_browser_required=1` kini fail-closed. Proof kosong ditolak `EXAM_BROWSER_REQUIRED`; proof non-kosong ditolak `EXAM_BROWSER_VERIFIER_UNAVAILABLE` sampai verifier APK/server tersedia. Tidak ada klaim bahwa Exambro sudah tervalidasi. Implementasi verifier dan acceptance E65 positif/negatif tetap menjadi pekerjaan batch APK tersendiri.


## Focused CI follow-up — 12 December 2026

Batch 5G workflow run `48962719169`: PHP 8.2/8.3 changed-file lint, JavaScript syntax, PHPUnit (16 tests / 72 assertions per PHP version), ordered MariaDB 10.4 migrations and Psychology runtime regression (1 test / 30 assertions) PASS. This evidence does not claim full HTTP/browser, concurrency/fault-injection, media lifecycle, physical mobile/Exambro, export-fixture or operational-scale load acceptance; those remain deferred as recorded in the Batch 5G acceptance document.
