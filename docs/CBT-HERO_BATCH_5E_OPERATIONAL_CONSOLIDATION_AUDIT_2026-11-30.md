# CBT-HERO — Batch 5E Operational Consolidation Audit

Tanggal: 30 November 2026  
Branch: `feat/batch-5d-attempt-renderer-mobile`  
Status: **SOURCE AUDIT + HARDENING — BELUM FUNCTIONAL ACCEPTANCE**

## Cakupan audit

Batch 5E mengonsolidasikan operasi Token, Monitoring, Reset Akses, Tambah Waktu, Paksa Selesai, audit log, dan idempotency command. Phase 7 source sudah tersedia; acceptance E01–E25 tetap DEFERRED sampai regression terpadu.

## Temuan dan perubahan

### 5E-01 — Command idempotency memiliki race pada first-use key

Sebelumnya `AttemptControlOperationService::begin()` menjalankan `SELECT ... FOR UPDATE` untuk key yang belum tentu ada, lalu melakukan INSERT. Pada dua transaksi bersamaan dengan key baru yang sama, tidak ada row existing yang dapat dikunci pada SELECT pertama; kedua transaksi berpotensi melewati pemeriksaan lalu bersaing pada unique key. Salah satu request dapat berakhir sebagai error generik, bukan replay idempotent yang deterministik.

Perubahan:
- `begin()` sekarang melakukan `INSERT IGNORE` pada primary key idempotency terlebih dahulu.
- Setelah insert/duplicate-key arbitration, service membaca row menggunakan `SELECT ... FOR UPDATE`.
- Request bersamaan dengan key dan payload sama akan membaca operasi tunggal; setelah transaksi pertama commit, request berikutnya melihat status COMPLETED dan mengembalikan replay.
- Key sama dengan action atau payload hash berbeda tetap ditolak sebagai IDEMPOTENCY_CONFLICT.
- Jika row tidak tersedia setelah insert arbitration, helper mengembalikan kegagalan aman.

Service ini dipakai bersama oleh Reset Akses, Tambah Waktu, dan Paksa Selesai.

Acceptance baru: E25 pada `CBT-HERO_PHASE_7_EXECUTION_ACCEPTANCE.md`.

Status: IMPLEMENTED IN SOURCE — NOT TESTED. Wajib diuji dengan dua koneksi database independen dan race yang disinkronkan.

### 5E-02 — Reset Akses mempertahankan satu transaksi per bulk command

Source ResetAccessService:
- Menormalisasi, mengurutkan, dan membatasi target maksimal 100 Attempt.
- Memulai transaksi dan mencatat idempotency operation.
- Mengunci seluruh Attempt dengan `ORDER BY id FOR UPDATE`.
- Memastikan semua target ACTIVE dan belum berada dalam pause/reset terbuka sebelum mengubah satu pun target.
- Mengubah client UUID/generation, mencatat pause event dan client event, mempertahankan response/prepared assignment, lalu audit dan commit.
- Kegagalan pada salah satu target me-rollback seluruh command.

Belum dinyatakan lulus sampai diuji rollback bulk parsial, retry idempotent, client lama, dan resume setelah reset.

### 5E-03 — Tambah Waktu dan Paksa Selesai

Kedua service menggunakan operation idempotency yang sama dan mengunci Attempt target secara berurutan. Tambah Waktu menulis deadline dan adjustment log dalam transaksi. Paksa Selesai memeriksa pending-sync risk dan membutuhkan konfirmasi eksplisit sebelum finalisasi jawaban server-side.

Perlu regression:
- batas detik dan maksimal 100 target;
- retry setelah response hilang;
- key reuse dengan payload berbeda;
- pending-sync risk dan confirmation;
- rollback seluruh target jika satu target gagal;
- force-finish tidak mengklaim mengambil jawaban yang hanya tersimpan lokal.

### 5E-04 — Monitoring dan Token

Audit source awal:
- Monitoring menggunakan Jadwal sebagai konteks, summary status, pagination server-side, connection telemetry, pause reason, pending-sync risk, dan detail Attempt.
- Kegiatan/Jadwal akademik difilter terpisah dari instrumen Psikologi; integrasi Psikologi harus masuk melalui domain resolver Batch 5F/5G, bukan memaksa jadwal psikologi memakai Bank Akademik.
- Token global memakai row lock, lazy rotation pada read/validation, current + next token, serta audit perubahan.
- Token tetap wajib diuji pada START/RESUME, auto-rotate lintas halaman, perubahan ON/OFF, dan race rotasi vs validasi.

Catatan source: helper Token menggunakan `mb_strtoupper`; environment PHP deployment harus menyediakan mbstring. Ini pemeriksaan deployment, bukan perubahan runtime Batch 5E.

## File utama yang diaudit

- `app/Services/AttemptControlOperationService.php`
- `app/Services/ResetAccessService.php`
- `app/Services/TimeAdjustmentService.php`
- `app/Services/ForceFinishService.php`
- `app/Services/TokenService.php`
- `app/Services/MonitoringService.php`
- `app/Controllers/Api/Manager/Execution/*`
- `docs/CBT-HERO_PHASE_7_EXECUTION_ACCEPTANCE.md`

## Status Batch 5E

**IN PROGRESS — NOT TESTED.** Source hardening awal idempotency sudah diterapkan. Belum menjalankan PHP lint, PHPUnit, database integration, concurrent request test, browser automation, atau operator acceptance. Jangan menyatakan Phase 7/Batch 5E PASS dan jangan menggabungkan PR sebelum regression terpadu.



### 5E-05 — Participant START/RESUME idempotency race dan token rotation replay

Audit lanjutan menemukan dua masalah yang berkaitan:
- `ParticipantOperationService::begin()` memakai pola SELECT FOR UPDATE sebelum INSERT. Pada key yang belum ada, dua transaksi bersamaan tidak dapat mengunci row yang belum tercipta dan dapat bersaing pada unique key.
- START/RESUME memvalidasi token global sebelum memeriksa replay operasi yang sudah COMPLETED. Jika response sukses hilang lalu token berotasi, retry identik dapat ditolak oleh token baru meskipun operasi sebenarnya sudah berhasil.

Perubahan:
- ParticipantOperationService sekarang memakai `INSERT IGNORE` sebagai arbitration first-use, lalu `SELECT ... FOR UPDATE` untuk membaca row idempotency tunggal.
- START memeriksa replay operasi COMPLETED sebelum validasi token aktif; START baru tetap wajib memvalidasi token.
- RESUME tetap memvalidasi status Attempt, Jadwal, client generation, dan client ownership. Jika operasi dengan key/payload yang sama sudah COMPLETED, replay mengembalikan hasil tanpa mewajibkan token lama yang sudah berotasi.
- Token tetap wajib untuk operasi START/RESUME baru.

Acceptance baru: E26 (token rotation replay) dan E27 (concurrent participant operation) pada Phase 7 acceptance.

Status: IMPLEMENTED IN SOURCE — NOT TESTED. Wajib diuji pada dua koneksi database independen, termasuk response hilang, token rotation, client generation berubah, dan key/payload conflict.
