# CBT-HERO — Audit Integrasi Lintas Alur Psikologi

Tanggal: 3 Desember 2026  
Branch: `feat/batch-5j-psychology-scoring-completion`  
PR: #9 — Batch 5J Psychology Scoring Completion

## Cakupan pemeriksaan

Penelusuran statis dilakukan dari authoring instrumen sampai hasil:
1. Jadwal Psikologi dan pemilihan versi instrumen.
2. Psychology Preparation dan immutable Prepared Assignment.
3. START, Attempt ownership, Bootstrap, runtime item.
4. Answer Sync, validasi payload, ACK scoring.
5. Final snapshot, rescore, koreksi manual, finalisasi hasil.
6. Result pointer, laporan, ekspor, dan endpoint scoring generik.

Audit ini merupakan source review; belum menggantikan uji runtime MariaDB/browser.

## Kontrak alur yang terverifikasi pada source

### Authoring, versi, dan Jadwal
- Jadwal Psikologi dibuat dari versi instrumen READY/LOCKED yang dipilih.
- `JadwalService::save()` mengambil `psych_instrument_id` dari versi yang dipilih, bukan menerima ID instrumen terpisah dari payload.
- Preparation memerlukan Kegiatan PSIKOLOGIS, instrumen, versi, fingerprint, dan versi READY/LOCKED.
- Versi dikunci ketika Preparation dimulai; assignment menyimpan version ID, source version, fingerprint, population key, item revision, section metadata, dan dimension map.
- START membedakan domain Akademik dan Psikologi serta menolak Jadwal Psikologi tanpa versi READY/LOCKED.
- Prepared Assignment harus READY dan terikat ke versi Jadwal.

### Runtime dan Answer Sync
- Bootstrap memilih PsychologyRuntimeItemService ketika assignment memiliki psych item.
- Runtime menyajikan item revision dan opsi dari assignment, bukan dari bank soal Akademik.
- Answer Sync memilih PsychologyAnswerService berdasarkan domain Attempt.
- MOST_LEAST menggunakan payload `{most, least}`; pilihan harus berbeda, pilihan kosong menjadi unanswered, pasangan parsial tetap draft dan belum dihitung lengkap.
- ACK scoring dan final snapshot menggunakan kontrak matrix yang sama untuk item Psikologi.
- Jawaban dibatasi ke item dalam Prepared Assignment Attempt tersebut.

### Scoring dan finalisasi
- PsychologyScoringService membaca item revision dan versi instrumen dari Prepared Assignment.
- Snapshot menyimpan total raw score, normalized score/status, population key, norm summary, dan dimensi.
- Finalisasi memeriksa domain serta versi Attempt terhadap Jadwal utama dan Susulan, menghitung ulang semua Attempt FINISHED, mensyaratkan scoring COMPLETE, lalu menulis snapshot FINAL dan mengunci Jadwal.
- Rescore dan koreksi manual menghasilkan snapshot baru, tidak mengubah snapshot lama.
- Koreksi manual Psikologi dibatasi untuk respons tertulis terisi atau instrumen dengan scoring model MANUAL; MATRIX tidak dapat dioverride manual.
- Result pointer tidak mundur ketika Attempt lama di-rescore.

## Temuan keamanan lintas endpoint generik

### Temuan
Endpoint scoring generik berikut menggunakan filter route `master.exam.manage`:
- `GET manager/api/results/attempts/{attemptId}`
- `GET manager/api/scoring/responses/{responseId}/history`
- `POST manager/api/scoring/jadwal/{jadwalId}/rescore`

Sebelum perbaikan, `ScoringQueryService::attemptDetail()` dapat mengembalikan snapshot, respons, dan detail item Psikologi tanpa pemeriksaan permission `psychology.responses.view`. `adjustmentHistory()` juga tidak membedakan response Akademik dan Psikologi. Selain itu, `RescoreService` dapat menjalankan rescore Jadwal Psikologi tanpa pemeriksaan permission `psychology.scoring.manage`.

Ini penting karena OPERATOR memiliki `master.exam.manage`, tetapi tidak memiliki permission khusus untuk melihat respons atau mengelola scoring Psikologi.

### Perbaikan
- `ScoringQueryService::attemptDetail()` sekarang memeriksa domain Jadwal dan mensyaratkan `PSYCHOLOGY_RESPONSES_VIEW` untuk Attempt Psikologi.
- `ScoringQueryService::adjustmentHistory()` sekarang mengambil domain melalui Attempt/Jadwal dan mensyaratkan `PSYCHOLOGY_RESPONSES_VIEW` untuk riwayat respons Psikologi.
- `ScoringController` meneruskan role manager ke query service.
- `RescoreService` sekarang mensyaratkan `PSYCHOLOGY_SCORING` sebelum memproses Jadwal Psikologi.
- Pemeriksaan berada di service layer, sehingga tidak bergantung hanya pada filter route.

## Perubahan source pada audit ini

- `app/Services/ScoringQueryService.php`
- `app/Controllers/Api/Manager/Scoring/ScoringController.php`
- `app/Services/RescoreService.php`

## Status

- [x] Domain Jadwal menentukan jalur runtime/Answer Sync.
- [x] Prepared Assignment mengikat versi dan revisi item.
- [x] Snapshot Psikologi terpisah dari snapshot Akademik.
- [x] Finalisasi memeriksa domain dan versi Jadwal utama/Susulan.
- [x] Endpoint detail Attempt generik dibatasi permission respons Psikologi.
- [x] Riwayat koreksi generik dibatasi permission respons Psikologi.
- [x] Rescore generik dibatasi permission scoring Psikologi.
- [ ] Uji role ADMIN/OPERATOR untuk endpoint generik dan khusus Psikologi.
- [ ] Uji fixture campuran Jadwal Akademik/Psikologi dan Susulan.
- [ ] Uji runtime Answer Sync ACK dibanding final snapshot untuk setiap jenis item.
- [ ] Uji offline replay, partial MOST_LEAST, manual scoring, rescore, dan finalisasi.
- [ ] Uji media, browser rendering, dan ekspor CSV.

## Kesimpulan

Source review menemukan dan memperbaiki tiga jalur otorisasi yang sebelumnya melewati batas permission khusus Psikologi melalui endpoint scoring generik. Setelah perbaikan, akses detail Attempt dan riwayat respons Psikologi memerlukan permission melihat respons, sedangkan rescore Psikologi memerlukan permission pengelolaan scoring.

Alur lintas layanan konsisten secara statis terhadap pemisahan domain dan version-bound assignment. Audit belum dinyatakan PASS operasional sebelum uji runtime dan uji role dijalankan.
