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


## Lanjutan audit — versi Prepared Assignment, SUSULAN, dan replacement Attempt

Pemeriksaan lanjutan dilakukan setelah commit `6957120` ditarik dan lolos lint lokal.

### Versi instrumen dan assignment
- `JadwalService::save()` memuat versi instrumen dengan row lock, memastikan versi berasal dari Kegiatan yang dipilih, berstatus READY/LOCKED, dan memiliki fingerprint.
- `psych_instrument_id` pada Jadwal diturunkan dari versi yang dipilih; pasangan ID instrumen/versi tidak diambil sebagai dua input bebas.
- `PsychologyPreparationService::buildAssignment()` menyimpan versi instrumen, source version, fingerprint, population key, item revision, section metadata, dan dimension map ke assignment.
- `readyAssignmentForStart()` mencari assignment berdasarkan Jadwal, peserta, versi instrumen, fingerprint peserta, dan status READY. Untuk SUSULAN, fingerprint juga mengikat target mode dan Attempt yang akan diganti.
- START memeriksa domain Jadwal dan status versi, lalu menggunakan assignment READY tersebut. Dengan demikian Attempt tidak mengambil ulang item dari versi instrumen terbaru setelah Preparation.

### SUSULAN dan replacement
- `SusulanService` mewarisi `psych_instrument_id` dan `psych_instrument_version_id` persis dari Jadwal utama.
- Target SUSULAN hanya menerima `FIRST_ATTEMPT` untuk peserta yang belum memiliki Attempt, atau `REPLACEMENT` yang menunjuk Attempt FINISHED terbaru.
- `PsychologyPreparationService::targets()` mengambil target aktif SUSULAN; assignment mengikat target mode dan `supersede_attempt_id`.
- START mengulang validasi: FIRST_ATTEMPT ditolak jika riwayat sudah ada; REPLACEMENT ditolak jika Attempt yang ditunjuk bukan riwayat FINISHED terbaru, bukan milik peserta tersebut, atau bukan bagian root Jadwal yang sama.
- Pembuatan Attempt baru, penandaan assignment sebagai used, dan perubahan Attempt lama menjadi SUPERSEDED berada dalam transaksi START.
- Finalisasi root mengunci Jadwal anak, menolak jika masih ada Attempt ACTIVE, memeriksa kesamaan domain dan versi semua Attempt FINISHED, dan hanya menyusun snapshot untuk Attempt yang masih FINISHED. Attempt lama berstatus SUPERSEDED tidak masuk sebagai hasil aktif final.

### Konsistensi Answer Sync dan snapshot MOST_LEAST
- Answer Sync menerima payload Most/Least, memvalidasi key opsi dan larangan memilih opsi sama.
- Respons kosong dinormalisasi menjadi unanswered; respons parsial disimpan sebagai draft dengan skor nol.
- Final snapshot memvalidasi ulang bentuk payload, key opsi, dan perbedaan Most/Least. Skor pasangan parsial tetap nol, sedangkan maksimum dimensi teoretis tetap masuk denominator normalisasi.
- Untuk pasangan lengkap, kedua jalur menggunakan rumus sama: Most mendapat skor SELECT normal; Least mendapat komplemen terhadap skor SELECT maksimum dimensi; IGNORE memberi nol.

### Hasil lanjutan
- Tidak ditemukan mismatch source yang memerlukan perubahan kode pada pemeriksaan versi Jadwal/Prepared Assignment, target SUSULAN, replacement, atau formula MOST_LEAST.
- Ini adalah hasil review statis. Race condition, transaksi MariaDB, foreign key, dan perilaku browser tetap perlu dibuktikan dengan fixture runtime.
- Pemeriksaan source ini tidak mengubah status audit menjadi PASS operasional.

### Checklist lanjutan
- [x] Versi instrumen Jadwal diturunkan dari versi yang dipilih.
- [x] Prepared Assignment mengikat versi, fingerprint, dan item revision.
- [x] Assignment START terikat pada versi/fingerprint dan target peserta.
- [x] SUSULAN mewarisi versi instrumen dari Jadwal utama.
- [x] FIRST_ATTEMPT dan REPLACEMENT divalidasi ulang pada START.
- [x] Replacement menandai Attempt sebelumnya SUPERSEDED secara transaksional.
- [x] Finalisasi mengunci root/child dan menolak Attempt ACTIVE.
- [x] Finalisasi memeriksa domain dan versi Attempt terhadap Jadwal utama.
- [x] ACK dan snapshot menggunakan rumus MOST_LEAST yang sama.
- [ ] Uji integrasi MariaDB untuk START bersamaan, SUSULAN, replacement, dan finalisasi.
- [ ] Uji perbandingan nilai ACK versus snapshot dengan fixture semua tipe item.


## Lanjutan audit — Bootstrap, RESUME, dan penyelesaian Attempt

### Pemeriksaan source
- `AttemptBootstrapService` mengambil paket item melalui `QuestionRuntimeItemService`; service tersebut memilih `PsychologyRuntimeItemService` ketika Prepared Assignment berisi psych item.
- Runtime Psikologi membaca revision dan opsi dari Prepared Assignment, bukan dari soal Akademik. Jenis runtime MOST_LEAST ikut diteruskan beserta opsi.
- Bootstrap mengembalikan jawaban tersimpan berdasarkan ID Prepared Assignment Item; query metadata soal Akademik tidak memasangkan item Psikologi ke soal Akademik.
- Endpoint media memeriksa kepemilikan Attempt dan memastikan media termasuk manifest Prepared Assignment serta berstatus ACTIVE.
- `AttemptResumeService` memeriksa kepemilikan, status ACTIVE, akses Jadwal BUKA, client UUID/generation, token, dan status final root/child. Pause karena FULLSCREEN_EXIT hanya dapat dipulihkan melalui fullscreen guard.
- `AttemptFinalizeService` memilih PsychologyScoringService berdasarkan domain Attempt, membuat snapshot provisional, dan menyembunyikan nilai serta metadata progres scoring Psikologi dari respons peserta.
- Hasil provisional tetap terpisah dari perintah finalisasi manager.

### Catatan
Tidak ditemukan jalur Bootstrap/RESUME/Finish yang mengalihkan item Psikologi ke engine soal Akademik atau membocorkan skor/progres scoring Psikologi ke respons peserta pada source yang ditinjau.

### Checklist
- [x] Bootstrap memilih runtime berdasarkan domain Prepared Assignment.
- [x] Runtime Psikologi mengambil revision dan opsi dari assignment.
- [x] Resume memeriksa kepemilikan, client, akses Jadwal, dan status final.
- [x] Pemulihan fullscreen dipisahkan dari RESUME biasa.
- [x] Finish menggunakan scoring service sesuai domain.
- [x] Respons finish peserta tidak menampilkan skor/progres Psikologi.
- [ ] Uji browser nyata untuk bootstrap, refresh, resume, media, dan finish.
- [ ] Uji simulasi koneksi terputus, pause fullscreen, batas waktu, dan token rotation.


## Lanjutan audit — STRICT deadline dan batas akses hasil

### Deadline, pause, dan timeout
- START menetapkan `deadline_at` dari waktu server + durasi snapshot Attempt.
- Answer Sync memeriksa waktu server terhadap deadline otoritatif dengan aturan `now <= deadline` untuk mutation baru.
- Replay mutation yang sudah memiliki ACK server diproses melalui ledger sebelum pemeriksaan deadline; replay mengembalikan ACK asli dan tidak membuat mutation baru.
- Timestamp client dan elapsed time hanya metadata diagnostik, bukan dasar memperpanjang waktu.
- Reset Akses dan Fullscreen Guard mencatat pause event terpisah. Resume menghitung durasi pause server-side dan menggeser deadline sebesar durasi pause, sesuai aturan freeze timer pada dokumen acuan.
- START/RESUME menolak Jadwal TAHAN; Finish menolak Attempt yang masih paused.
- Timeout offline mempertahankan antrean lokal untuk rekonsiliasi, tetapi mutation baru yang tiba setelah deadline tetap ditolak; hanya replay ACK terdahulu yang idempotent.

### Temuan dan perbaikan STRICT
Ditemukan toleransi dua detik pada `AttemptFinalizeService`: permintaan TIMEOUT dapat diterima sampai dua detik sebelum deadline. Ini bertentangan dengan keputusan STRICT dan kontrak deadline server.

Perbaikan pada commit `f393e17`:
- Menghapus toleransi dua detik.
- Membandingkan `DateTimeImmutable` menggunakan timezone aplikasi yang sama dengan Attempt authority.
- TIMEOUT ditolak selama waktu server masih sebelum deadline.
- Pada atau setelah deadline, penyelesaian dinormalisasi menjadi TIMEOUT.
- Tidak ada grace period baru untuk mutation atau finalisasi timeout.

### Batas akses hasil Psikologi
Route menggunakan permission terpisah:
- daftar/aggregate hasil: `psychology.results.view`;
- detail individu dan respons: `psychology.responses.view`;
- antrean scoring dan koreksi: `psychology.scoring.manage`;
- export: `psychology.results.export`;
- audit history: `psychology.audit.view`;
- finalisasi: `psychology.results.finalize`.

Service hasil juga membatasi daftar peserta: role yang hanya memiliki permission aggregate menerima ringkasan statistik, bukan baris skor individual. Detail, export, pending scoring, dan audit history masing-masing berada pada route permission khusus. Participant finish page hanya mengembalikan skor akademik bila konfigurasi menampilkan nilai mengizinkan; Psikologi tidak mengirim skor atau progres scoring ke peserta.

### Checklist
- [x] Mutation baru hanya diterima pada atau sebelum deadline server.
- [x] Replay ACK lama tetap idempotent setelah deadline.
- [x] Tidak ada grace 2 detik untuk TIMEOUT.
- [x] Pause Reset Akses/Fullscreen Guard membekukan timer sesuai durasi pause yang tercatat.
- [x] Jadwal TAHAN memblokir START/RESUME.
- [x] Peserta tidak menerima skor/progres Psikologi.
- [x] Permission hasil agregat, respons, scoring, export, audit, dan finalisasi dipisah di route.
- [ ] Uji batas waktu presisi (sebelum, tepat, sesudah deadline) pada MariaDB.
- [ ] Uji timeout offline dan reconnect dengan mutation ACK dan non-ACK.
- [ ] Uji seluruh endpoint hasil dengan ADMIN dan OPERATOR.

## 2026-12-03 — Offline mutation and replacement-pointer follow-up

### Answer Sync / offline reconciliation

- A mutation already present in `attempt_answer_mutations` is checked before current item lookup and deadline authority. Replay is ACKed only when item ID, client revision, and SHA-256 payload fingerprint match the original mutation; reused IDs with different payloads fail with `IDEMPOTENCY_CONFLICT`.
- New mutations are accepted only while server time is at or before the authoritative Attempt deadline. Client timestamps and elapsed-time fields are diagnostic only.
- New mutations after deadline return `TIME_EXPIRED`. The browser removes permanent rejects from retry queue and records their mutation ID, item ID, client revision, and reason in local runtime state. They are not silently acknowledged as saved.
- ACKed mutations can replay after deadline without applying a second write. Invalid or stale mutations remain explicit negative acknowledgements.
- Static source review only; browser offline/online transition and concurrent duplicate-request tests remain pending.

### Replacement result pointer consistency

- A REPLACEMENT start marks the previous FINISHED Attempt as `SUPERSEDED` and creates the new ACTIVE Attempt in the same transaction.
- The previous implementation left `official_result_pointer` targeting the now-SUPERSEDED Attempt until the replacement finished. Result list/detail/export paths could therefore continue treating the superseded snapshot as the current official result during the replacement attempt.
- Fixed in commit `1510414`: when the replacement transition succeeds, delete only the pointer matching the same root Jadwal, participant membership, and superseded Attempt ID. Historical result snapshots remain intact for audit/history.
- The replacement becomes the official result only when its own finish creates a new snapshot and pointer. If it has not finished, there is no current official result pointer for that participant.
- Root finalization continues to include only `FINISHED` Attempts and excludes `SUPERSEDED` history. A new replacement cannot start after root finalization.
- Static source review only; DB transaction, pointer uniqueness, and full replacement lifecycle still require runtime verification.

### Replacement history and rescore boundary confirmation

- `RescoreService` selects only Attempts with status `FINISHED`; a `SUPERSEDED` Attempt cannot be rescored and therefore cannot recreate an official pointer after the replacement transition removes it.
- Result finalization uses the same `FINISHED` filter and rejects finalization while any Attempt in the root group remains `ACTIVE`.
- `ResultSnapshotService` pointer upsert is monotonic by Attempt ID: a rescore of an older still-FINISHED Attempt cannot move the pointer backwards when a newer Attempt already owns it.
- Combined with the replacement-start pointer deletion, the official result remains absent during an unfinished replacement and moves to the replacement only when its result snapshot is written.
- Static source review only; concurrent manager rescore/replacement and finalization transaction behavior still require database runtime tests.



### Participant boundary — superseded Attempt finish surface

- A final review found that the participant finish page accepted every non-ACTIVE Attempt and loaded its latest snapshot. Since a replaced Attempt has status `SUPERSEDED`, a participant who opened its old finish URL could still see its historical academic score when result visibility was enabled.
- The finalize API's idempotent response also reused the ordinary finished response for `SUPERSEDED`, which could expose the old academic score on a replay request.
- Fixed in commits `b232e71` and `0225009`:
  - Participant finish page redirects `SUPERSEDED` Attempts to the exam list; historical result remains manager-side history.
  - Finalize response exposes scores only when Attempt status is exactly `FINISHED`, in addition to the existing academic result-visibility setting.
- Psychology score/progress remains hidden independently of Attempt status.
- Static source review only; participant browser navigation and idempotent finalize replay still require runtime verification.


### Participant boundary — runtime status metadata

- Review of participant-facing routes confirmed that Attempt ownership is checked for workspace, finish page, and runtime APIs. SUPERSEDED Attempts cannot be resumed: workspace redirects to finish, finish redirects to the exam list, RESUME requires status ACTIVE, and revisions return an empty change set for non-ACTIVE Attempts.
- The participant exam discovery query selects only the latest Attempt per participant/Jadwal, so a replacement Attempt supersedes the prior Attempt in the participant agenda. Historical snapshots remain outside the participant finish surface.
- One remaining metadata leak was found in GET /api/attempt/{id}/status: it returned the internal scoring_status for Psychology Attempts. This status is not a score, but still reveals scoring progress.
- Fixed in commit a4a084a: participant runtime status now returns NOT_APPLICABLE for Psychology scoring status while preserving the runtime fields needed by the exam client. Academic behavior is unchanged.
- Static source review only; endpoint response assertions and participant navigation still require runtime verification.


### Participant boundary — media dari Attempt nonaktif

- Pemeriksaan endpoint media menemukan bahwa ownership dan keanggotaan media pada Prepared Assignment sudah divalidasi, tetapi status Attempt belum diperiksa. URL media lama masih dapat dipanggil oleh pemilik Attempt setelah Attempt FINISHED atau SUPERSEDED.
- Fixed in commit b0c3307: layanan media hanya melayani Attempt berstatus ACTIVE. Attempt nonaktif menerima ATTEMPT_NOT_ACTIVE; media pada Attempt aktif yang sedang pause tetap dapat diakses untuk mendukung pemulihan sesi.
- Answer Sync dan Bootstrap sudah mensyaratkan ACTIVE; RESUME juga menolak status non-ACTIVE. Pemeriksaan ini menyelaraskan akses media dengan batas lifecycle yang sama.
- Static source review only; perlu verifikasi HTTP 409 untuk FINISHED/SUPERSEDED dan HTTP 200 untuk ACTIVE yang memiliki media pada uji runtime.

### Follow-up — validasi target SUSULAN sebelum Preparation Psikologi

- Review menemukan Preparation Psikologi belum menyaring target SUSULAN yang sudah tidak valid, berbeda dari Preparation Akademik. START tetap melakukan validasi ulang sehingga target tersebut tidak dapat membuat Attempt, tetapi assignment READY dapat terbentuk untuk target yang tidak lagi eligible.
- Commit `9e25b19` menambahkan preflight target SUSULAN pada `PsychologyPreparationService` sebelum assignment dibuat.
- Preflight memeriksa keaktifan peserta/membership, Attempt ACTIVE pada Jadwal lain, histori root untuk `FIRST_ATTEMPT`, serta status FINISHED-terbaru dan kepemilikan root/peserta untuk `REPLACEMENT`.
- Target invalid dikeluarkan dari Preparation massal; Preparation SELECTED mengembalikan konflik yang meminta operator memperbaiki target pada halaman Susulan. Validasi START tetap dipertahankan sebagai batas otoritatif kedua.
- Pemeriksaan ini merupakan source review dan patch statis. Sintaks PHP dan perilaku query harus dikonfirmasi setelah branch ditarik ke lingkungan lokal.

Checklist:
- [x] Preparation Psikologi menyaring target SUSULAN invalid sebelum membuat assignment.
- [x] START tetap memvalidasi ulang FIRST_ATTEMPT/REPLACEMENT.
- [ ] Lint lokal `PsychologyPreparationService.php`.
- [ ] Uji MariaDB untuk target FIRST_ATTEMPT, REPLACEMENT basi, peserta nonaktif, dan peserta dengan Attempt ACTIVE di Jadwal lain.

### Follow-up — Preparation setelah finalisasi root Jadwal

- Audit menemukan Preparation Psikologi sebelumnya tidak memeriksa status FINAL root/child Jadwal. START tetap menolak Attempt baru pada Jadwal FINAL, tetapi operator masih dapat menjalankan Preparation dan memperoleh assignment READY yang tidak mungkin digunakan.
- Commit `1ed8985` menutup jalur tersebut:
  - Preparation mengunci root Jadwal lebih dahulu, kemudian child Jadwal, mengikuti urutan lock START dan finalisasi.
  - Preparation menolak root atau child yang sudah FINAL dengan `RESULT_ALREADY_FINAL`.
  - Endpoint status menampilkan `results_finalized` dan mematikan `can_start` bila root/child FINAL.
- Lock root -> child membuat Preparation tidak dapat berlomba melewati finalisasi root; finalisasi juga mengunci root dan seluruh child sebelum menetapkan FINAL.
- Pemeriksaan ini source review. Lint lokal dan uji konkurensi MariaDB tetap perlu dilakukan pada tahap ujicoba menyeluruh.

Checklist:
- [x] Preparation Psikologi menolak root FINAL.
- [x] Preparation Psikologi menolak child Jadwal FINAL.
- [x] Status Preparation tidak lagi menyatakan `can_start` untuk Jadwal FINAL.
- [ ] Lint lokal `PsychologyPreparationService.php`.
- [ ] Uji konkurensi Preparation vs finalisasi root pada MariaDB.


## Follow-up — idempotent replay Preparation setelah finalisasi

### Temuan
Pemeriksaan urutan precondition menemukan Preparation memeriksa status FINAL root/child sebelum membaca ledger idempotensi. Akibatnya, request Preparation yang sudah sukses dan memiliki operasi `COMPLETED` dapat menerima `RESULT_ALREADY_FINAL` ketika diulang setelah Jadwal difinalisasi. Ini tidak konsisten dengan START, Rescore, dan Finalisasi yang lebih dahulu mengenali replay operasi yang sudah selesai.

### Perbaikan
Commit `67c65fc` memindahkan pemeriksaan status FINAL root/child dan kesiapan versi ke setelah validasi ledger serta cabang replay `COMPLETED`.
- Root tetap dikunci lebih dahulu, kemudian child.
- Replay dengan key/action/root/payload hash yang sama mengembalikan status Preparation terkini (termasuk `results_finalized=true`) dan `replayed=true`.
- Key yang sama dengan payload berbeda tetap ditolak sebagai `IDEMPOTENCY_CONFLICT`.
- Request baru setelah root/child FINAL tetap ditolak dengan `RESULT_ALREADY_FINAL`; tidak ada assignment baru yang dibangun.
- Operasi baru yang gagal karena FINAL di-rollback, sehingga tidak meninggalkan ledger `IN_PROGRESS`.

### Status
- [x] Replay operasi Preparation yang sudah COMPLETED diprioritaskan sebelum precondition FINAL.
- [x] Preparation baru tetap diblokir setelah root/child FINAL.
- [ ] Lint lokal `PsychologyPreparationService.php`.
- [ ] Uji replay key sama setelah finalisasi dan key sama dengan payload berbeda pada MariaDB.


## Follow-up — official result wajib berasal dari Attempt FINISHED

### Temuan
Official pointer normalnya dibuat saat snapshot Attempt disimpan dan dihapus saat Attempt lama diganti. Namun query daftar hasil, detail snapshot, dan ekspor sebelumnya hanya memercayai keberadaan pointer; ketiganya belum memeriksa status Attempt yang ditunjuk. Jika terjadi inkonsistensi data pointer di luar alur transaksi normal, Attempt berstatus SUPERSEDED masih berpotensi terbaca sebagai hasil resmi.

### Perbaikan
Commit `ddd943a` menambahkan syarat `attempt.status = FINISHED` pada:
- daftar hasil Psikologi dan agregatnya;
- detail snapshot hasil;
- ekspor CSV.

Dengan demikian, official pointer dan status lifecycle Attempt harus sama-sama valid. Snapshot historis tetap tersimpan untuk audit, tetapi tidak disajikan sebagai hasil resmi setelah Attempt menjadi SUPERSEDED.

### Pemeriksaan lintas batas
- [x] Result list hanya membaca pointer milik Attempt FINISHED.
- [x] Detail hanya membuka snapshot resmi milik Attempt FINISHED.
- [x] CSV hanya mengekspor pointer milik Attempt FINISHED.
- [x] Replacement tetap menghapus pointer lama secara transaksional.
- [x] Snapshot historis tidak dihapus.
- [ ] Lint lokal `PsychologyResultService.php`.
- [ ] Uji MariaDB: pointer valid pada FINISHED, pointer sengaja stale pada SUPERSEDED, dan pointer baru setelah replacement FINISHED.


## Security & integration follow-up — participant runtime and manager boundaries

### Temuan keamanan runtime
Review payload `PsychologyRuntimeItemService` menemukan bahwa objek `psychology` pada setiap item peserta mengirim `reverse_scoring`. Ini adalah metadata konfigurasi scoring server-side dan tidak dibutuhkan renderer peserta. Commit `fe6453a` menghapus field tersebut dari SELECT dan payload runtime.

Efek:
- Renderer tetap menerima konten, opsi, tipe item, dan informasi section yang diperlukan.
- Formula normal/reverse tetap dijalankan server-side oleh `PsychologyAnswerService` dan `PsychologyScoringService`.
- Tidak ada scoring matrix, role SELECT/REVERSE, atau nilai per dimensi yang dikirim melalui item runtime.

### Batas akses manager yang ditinjau
- Endpoint hasil Psikologi: permission hasil; identitas dan baris hasil individual hanya dikirim bila role juga memiliki permission respons.
- Detail respons: permission respons.
- Antrean koreksi dan manual score: permission scoring.
- Rescore: permission scoring diperiksa di service sebelum idempotency replay.
- Finalisasi: permission finalisasi Psikologi diperiksa di service sebelum replay/operasi.
- Export: permission export.
- Riwayat audit: permission audit.
- Generic scoring detail/history juga memeriksa permission respons ketika Attempt termasuk domain Psikologi.
- Operator hanya memiliki permission hasil ringkasan Psikologi; Admin wildcard. Operator tidak otomatis memperoleh akses respons individual, scoring, export, finalisasi, atau audit.

### Batas integrasi peserta dan domain
- Answer Sync memverifikasi ownership, Attempt ACTIVE, status pause, client generation, batas revisi, item assignment, validasi payload, dan payload hash mutation idempotency.
- Status runtime peserta menyamarkan `scoring_status` untuk Attempt Psikologi sebagai `NOT_APPLICABLE`.
- Bootstrap hanya melayani Attempt ACTIVE dan jadwal berstatus BUKA; media lokal hanya dapat diambil dari assignment aktif dan Attempt ACTIVE.
- Resume/fullscreen guard memerlukan Attempt ACTIVE; Answer Sync ditolak saat pause.
- Live Scoring hanya menawarkan Jadwal tanpa `psych_instrument_id`; query peserta dan agregatnya tetap pada domain Akademik.
- Laporan Hasil Ujian/Rekap Nilai Akademik sudah dibatasi non-Psikologi dan Attempt FINISHED.

### Status audit sumber
- [x] Reverse-scoring flag tidak lagi dikirim ke peserta (commit `fe6453a`).
- [x] Batas route dan service permission manager ditinjau.
- [x] Answer Sync dan idempotency mutation ditinjau.
- [x] Runtime status, bootstrap, media, resume, fullscreen, dan Live Scoring ditinjau.
- [x] Pemisahan laporan Akademik/Psikologi ditinjau.
- [ ] Lint lokal `PsychologyRuntimeItemService.php`.
- [ ] Uji runtime browser dan API role matrix.
- [ ] Uji Answer Sync replay/conflict, timeout, pause, dan concurrency pada MariaDB.

Kesimpulan tahap ini: source-level guard yang ditinjau konsisten dengan pemisahan Akademik/Psikologi dan prinsip least privilege. Belum dinyatakan lulus runtime sebelum uji database, browser, dan matriks role dilakukan.
