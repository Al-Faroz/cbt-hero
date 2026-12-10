# CBT-HERO — Audit Keamanan dan Konsistensi Operasional Peserta
Tanggal: 10 Desember 2026
Branch: `feat/psychology-report-exports-spec`
PR: #15 (Draft)

## Ruang lingkup
Audit source-level terhadap kepemilikan Attempt, session peserta, client UUID/generation, Reset Akses, START/RESUME, Answer Sync, fullscreen pause, kontrol operator, perubahan Jadwal, token, Susulan, dan status hasil resmi.

## Temuan dan perbaikan

### OPS-01 — Reset Akses tidak dapat diikuti RESUME (FIXED)
**Temuan:** `ResetAccessService` mengosongkan `attempt.client_uuid`, menaikkan `client_generation`, dan membuat pause event. Namun `AttemptResumeService` memanggil validasi client normal yang menolak setiap Attempt tanpa `client_uuid`. Akibatnya, Attempt tetap tampil sebagai LANJUTKAN dari discovery, tetapi RESUME selalu gagal setelah Reset Akses.

**Perbaikan:**
- Menambahkan `AttemptOwnershipService::validateClientForResume()`.
- Client baru hanya dapat diikat ketika Attempt masih ACTIVE, generation sama persis, UUID baru valid, `client_uuid` lama memang kosong, dan pause event masih terbuka dengan alasan selain `FULLSCREEN_EXIT`.
- Jika client UUID lama masih terikat, client lain tetap ditolak.
- Tanpa pause event terbuka, atau generation lama, rebind tetap ditolak.
- Pause fullscreen tetap wajib melalui `AttemptFullscreenGuardService`; tidak bisa memakai jalur rebind Reset Akses.
- RESUME tetap mensyaratkan session peserta yang valid, akses Jadwal BUKA, Attempt ACTIVE, root dan Susulan belum FINAL, token valid (jika token diaktifkan), serta pemeriksaan Exam Browser fail-closed.

Regression unit tests ditambahkan pada `tests/unit/AttemptResetAccessResumeTest.php` untuk tujuh kondisi: rebind sesudah reset dengan session baru, session lama, timestamp detik yang sama, tanpa pause, fullscreen, generation kedaluwarsa, dan takeover saat UUID lama masih terikat.

## Konfirmasi source-level lain

### Kepemilikan dan session
- Query Attempt peserta memakai pasangan `attempt.id + attempt.peserta_id`; ID Attempt dari request tidak menjadi otorisasi tunggal.
- ParticipantAuthFilter memvalidasi status akun dan `credential_revision` dari database pada setiap request; sesi lama menjadi tidak valid setelah perubahan kredensial/revisi.
- Endpoint participant API berada di bawah filter `participant-auth:api`; bootstrap, media, status, revisions, Answer Sync, RESUME, dan FINALIZE juga mengambil participant ID dari session server.
- UUID/generation divalidasi pada jalur mutasi/runtime aktif. Generation lama ditolak.

### START/RESUME dan lifecycle
- START mengunci peserta, root Jadwal, Jadwal child, membership, dan memeriksa domain, hak membership, token, Prepared Assignment, urutan peserta, target Susulan, active lock, serta riwayat Attempt.
- RESUME mengunci peserta → root → child → Attempt; Batas Mulai tidak menjadi gate RESUME, tetapi access state harus BUKA dan root/child belum FINAL.
- Reset Akses menaikkan generation dan membatalkan UUID lama. Setelah perbaikan, sesi baru dapat mengikat client baru melalui RESUME dengan syarat di atas.
- Fullscreen pause memiliki endpoint dan validasi khusus. Attempt yang dijeda karena fullscreen tidak bisa dipulihkan melalui RESUME biasa.
- Exam Browser wajib tetap fail-closed sampai verifier APK yang kriptografis tersedia; proof string non-empty tidak dianggap bukti sah.

### Jadwal dan operasi operator
- Struktur Jadwal terkunci setelah Preparation atau START pertama; Jadwal yang pernah START atau FINAL tidak dapat dihapus.
- Perubahan akses BUKA/TAHAN tetap tersedia selama belum FINAL dan dibaca oleh jalur START/RESUME/Answer Sync.
- Perpanjangan Batas Mulai hanya boleh maju; tidak mengubah deadline Attempt yang sudah berjalan.
- Tambah waktu mengunci Jadwal/Attempt dan hanya mengubah Attempt ACTIVE; operasi memiliki idempotency key.
- Hasil visibility terkunci setelah START pertama.
- Reset Akses, Tambah Waktu, dan Paksa Selesai menggunakan operation key dan audit log. Paksa Selesai meminta konfirmasi jika status sync menunjukkan risiko pending.
- Susulan memvalidasi membership aktif, tidak ada Attempt aktif lain, target belum pending, serta FIRST_ATTEMPT/REPLACEMENT menunjuk riwayat yang benar.

### Hasil resmi
- Hasil resmi tetap melalui snapshot + official pointer; source audit sebelumnya memvalidasi relasi Attempt, membership, Jadwal root/Susulan, snapshot, dan finalisasi.
- Attempt SUPERSEDED tidak boleh kembali menjadi hasil resmi hanya karena client melakukan retry.

## Batas audit dan verifikasi yang belum dilakukan
Audit ini adalah pemeriksaan source, bukan bukti keamanan runtime. Belum dijalankan:
- PHP lint dan PHPUnit untuk commit terbaru.
- DB integration test Reset Akses → login ulang → RESUME → bootstrap → Answer Sync.
- Race Reset Akses vs RESUME, Reset Akses vs FINALIZE, serta dua client yang mencoba rebind bersamaan.
- Role/permission matrix, CSRF/session rotation browser test, replay operation key, dan pengujian token rotasi.
- Uji perangkat/browser dan concurrency/load.

## Status
**SOURCE AUDIT COMPLETE; OPS-01 FIXED IN SOURCE; RUNTIME/DB VERIFICATION PENDING.**
Jangan tandai operational PASS sebelum regression test dan alur DB/browser di atas dijalankan. PR #15 tetap Draft dan stacked setelah PR #14.
