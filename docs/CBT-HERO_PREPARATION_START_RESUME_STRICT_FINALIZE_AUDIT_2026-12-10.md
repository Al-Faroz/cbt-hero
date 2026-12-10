# CBT-HERO — Audit Preparation, START/RESUME, STRICT Deadline, dan Finalisasi

Tanggal: 10 Desember 2026  
Branch: `feat/psychology-report-exports-spec`  
Cakupan: Pemeriksaan lanjutan alur peserta dari Preparation sampai hasil snapshot.  
Status: SOURCE REVIEW COMPLETE — RUNTIME VERIFICATION PENDING.

## 1. Preparation lintas domain

- `PreparationService::readyAssignmentForStart()` melakukan dispatch berdasarkan `jadwal.psych_instrument_id`: Akademik memakai Preparation akademik, Psikologi memakai `PsychologyPreparationService`.
- Preparation Akademik memvalidasi fingerprint Bank, target peserta, dan assignment READY.
- Preparation Psikologi memvalidasi versi instrumen READY/LOCKED, fingerprint versi, target MAIN/SUSULAN, assignment READY, serta versi instrumen yang sama.
- START memanggil dispatcher yang sama; tidak ada jalur START yang melewati Prepared Assignment.
- Psychology Preparation membuat item runtime dari immutable `psych_instrument_version_id`, menyimpan revision dan metadata per item di Prepared Assignment, bukan membaca item draft saat runtime.

## 2. START dan gate peserta

Source `AttemptStartService::start()` diperiksa:
- Kegiatan tidak menjadi runtime gate; domain diverifikasi dari pasangan field jadwal yang konsisten.
- Jadwal harus BUKA dan berada dalam rentang Mulai–Batas Mulai untuk START baru.
- Peserta harus menjadi membership ACTIVE, memiliki nomor peserta dan credential READY.
- Target Susulan harus berstatus TARGETED.
- Urutan ujian diperiksa per peserta melalui `JadwalOrderService`; hanya jadwal MAIN pada slot waktu dan Kegiatan yang sama yang menjadi blocker.
- Satu active attempt/client dikunci melalui `attempt_active_lock`.
- Prepared Assignment READY wajib tersedia sebelum Attempt dibuat.
- FIRST_ATTEMPT dan REPLACEMENT diverifikasi terhadap histori root; Attempt lama hanya di-SUPERSEDED dan pointer dihapus dalam transaksi replacement.

## 3. RESUME dan pause

Source `AttemptResumeService`, `AttemptRuntimeService`, dan `AttemptFullscreenGuardService` diperiksa:
- RESUME tidak menggunakan Batas Mulai sebagai gate; ini sesuai kontrak bahwa Batas Mulai hanya membatasi START baru.
- RESUME tetap memerlukan Attempt ACTIVE, Jadwal BUKA, root/child belum FINAL, token valid untuk request baru, serta client UUID dan generation yang cocok.
- Replay idempotent RESUME tetap dapat dikembalikan tanpa meminta token yang sudah berotasi setelah operasi awal berhasil.
- Pause operator dan Fullscreen Guard dicatat sebagai event terpisah.
- Fullscreen pause tidak mengubah client generation. Jalur RESUME umum menolak pause FULLSCREEN_EXIT dan mengarahkan ke pemulihan fullscreen khusus.
- Durasi pause ditambahkan kembali ke deadline ketika pause berakhir; saat Attempt paused, remaining time dihitung dari deadline dikurangi waktu pause mulai.

## 4. STRICT Answer Sync dan timeout

Source `AnswerSyncService::processMutation()` dan `assets/js/exam-sync.js` diperiksa:
- Attempt dan Prepared Assignment menentukan domain; client tidak dapat memilih Academic/Psychology service.
- Replay mutation yang sudah memiliki ledger diverifikasi payload hash dan di-ACK sebelum pemeriksaan deadline. Replay ini idempotent dan tidak menulis jawaban baru.
- Mutation baru harus diterima pada atau sebelum deadline server; tidak ada grace period dan timestamp client tidak memengaruhi penerimaan.
- ACK accepted menghapus queue lokal; ACK permanent rejection menghapus queue dari antrean retry dan menyimpan catatan penolakan lokal.
- `REANSWER_REQUIRED` tidak masuk daftar permanent rejection sehingga mutation tetap dapat dicoba lagi setelah client menerima revisi server terbaru.
- `TIME_EXPIRED` memicu timeout-authority dan masuk daftar permanent rejection; mutation tersebut tidak ikut scoring server.

### Temuan AS-07 — label status penolakan kedaluwarsa belum eksplisit

Kontrak Dokumen Acuan Utama menyebut mutation yang pertama kali tiba setelah deadline berstatus `REJECTED_EXPIRED`. Sebelumnya client hanya menyimpan `reason: TIME_EXPIRED` pada `rejected_mutations`, tanpa field status eksplisit.

Perbaikan:
- Catatan penolakan lokal kini menyimpan `status: REJECTED_EXPIRED` jika ACK reason `TIME_EXPIRED`.
- Penolakan permanen lain disimpan sebagai `status: REJECTED`.
- Field `reason` asli tetap dipertahankan untuk diagnosis.

Commit: `80aacaeeab0a6789106023cc2eceb2724decb137`.

## 5. Finalisasi

- Client melakukan flush input debounced lalu drain sync queue sebelum mengirim FINALIZE.
- Jika timeout dan drain belum selesai, client mempertahankan state `TIMEOUT_PENDING` dan retry ketika online; local answer store tidak dibersihkan.
- Server menolak TIMEOUT yang diajukan sebelum deadline, tetapi mengubah SUBMIT yang tiba setelah deadline menjadi TIMEOUT.
- Server membuat snapshot berdasarkan domain Attempt yang dipercaya: Psychology atau Academic.
- Perubahan status FINISHED, penghapusan active lock, snapshot, pointer, dan operasi idempotency berada dalam transaksi.
- Setelah finalisasi berhasil, client baru membersihkan cache Attempt lokal.

## 6. Kesimpulan audit

Tidak ditemukan cacat source-level tambahan pada dispatch Preparation, domain START, participant-aware order gate, RESUME/pause, penerimaan STRICT Answer Sync, dan urutan finalisasi dalam cakupan pembacaan ini. Satu ketidaksesuaian status lokal `REJECTED_EXPIRED` ditemukan dan diperbaiki.

Belum dijalankan:
- PHP lint dan Node syntax check pada environment proyek;
- PHPUnit atau unit test khusus Answer Sync/client state;
- MariaDB integration fixtures untuk Akademik dan Psikologi;
- browser offline/reconnect, fullscreen, pause/resume, timeout, dan retry;
- uji beban serentak START/Sync/FINALIZE.

Status: **SOURCE AUDIT COMPLETE / RUNTIME ACCEPTANCE PENDING**. Ujicoba Menyeluruh tetap ditunda sampai implementasi seluruh scope selesai.
