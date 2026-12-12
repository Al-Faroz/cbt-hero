# CBT-HERO — Final Integration Audit (Source Review)

Tanggal: 30 November 2026  
Branch: `feat/batch-5g-integration-hardening`  
Status: **SOURCE REVIEW COMPLETE — NOT TESTED — NOT READY TO MERGE**

## Cakupan

Pemeriksaan akhir source dilakukan terhadap rangkaian Batch 5D, 5F, dan 5G yang terhubung melalui branch berjenjang:

- Attempt START/RESUME, Preparation, discovery portal peserta, dan Answer Sync.
- Scoring Akademik/Psikologi, koreksi manual, snapshot hasil, official result pointer.
- Finalisasi root Jadwal dan seluruh Attempt Susulan.
- Laporan Akademik, analisis soal, rekap, serta hasil Psikologi.
- Routes dan proteksi halaman/API manager.
- Urutan migration yang diperlukan oleh implementasi terbaru.

## Hasil integrasi yang diperiksa pada source

1. **Preparation → START:** portal peserta memakai pemeriksaan readiness/fingerprint yang sama dengan START; assignment READY yang sudah stale tidak ditawarkan sebagai siap mulai.
2. **Attempt → Answer Sync:** deadline bersifat server-authoritative dan STRICT. Mutation baru yang pertama diterima setelah deadline ditolak; replay mutation yang sudah di-ACK mengikuti ledger idempotensi dan fingerprint payload.
3. **Academic scoring:** revisi soal dan bobot mengikuti Prepared Assignment, bukan master yang mungkin berubah setelah ujian.
4. **Psychology runtime:** menggunakan versi instrumen immutable yang dikunci pada Preparation; scoring Psikologi dipisahkan dari domain Akademik.
5. **Root Jadwal + Susulan:** finalisasi dan rescore dijalankan dari root; Attempt aktif di seluruh grup menghalangi finalisasi; snapshot tiap Attempt memakai domain scoring miliknya.
6. **Official result pointer:** snapshot Attempt lama tidak dapat menggantikan pointer hasil Attempt yang lebih baru; snapshot terbaru dari Attempt yang sama tetap dapat memperbarui pointer.
7. **Koreksi manual:** root dikunci sebelum child. Root FINAL memblokir koreksi. Untuk Susulan, domain/instrumen/versi harus sama dengan root sebelum response, adjustment log, atau snapshot diubah.
8. **Laporan Psikologi:** rekap hanya menggabungkan versi instrumen yang sama; mismatch ditandai, skor disembunyikan, tidak dihitung dalam statistik, dan detail/export diblokir.
9. **Privasi laporan:** API dan halaman hasil Psikologi menggunakan `Cache-Control: no-store, private`; akses daftar/detail/export dan antrean koreksi dicatat pada audit log.
10. **Akses manager:** halaman dan API Hasil Psikologi dilindungi `master.exam.manage`. Pemisahan role khusus untuk melihat, mengoreksi, dan mengekspor hasil Psikologi belum ditetapkan; jangan menganggap permission saat ini sebagai granular privacy policy.
11. **Desktop fullscreen:** status fullscreen dari browser adalah sinyal client, bukan bukti yang dapat diverifikasi server. Ini adalah guard operasional, bukan proteksi anti-cheat yang absolut.
12. **Exambro Android:** verifier signature/challenge APK belum dibuat. Jadwal dengan `exam_browser_required=1` sekarang fail-closed: proof kosong ditolak `EXAM_BROWSER_REQUIRED`; proof non-kosong ditolak `EXAM_BROWSER_VERIFIER_UNAVAILABLE`. Ini mencegah string sembarang dianggap bukti sah. Integrasi APK/server tetap pekerjaan tersendiri.
13. **Norma Psikologi:** skor saat ini adalah skor mentah dan statistik deskriptif. Norma/populasi tidak diterapkan otomatis dan tidak ada diagnosis/interpretasi klinis yang dibuat tanpa kebijakan normatif.
14. **Media Psikologi:** upload media item/opsi sudah punya jalur input dan manifest assignment; hasil render browser/mobile belum dibuktikan sampai uji menyeluruh.

## Urutan migration yang perlu diperhatikan

Migration bukan untuk dijalankan sekaligus tanpa membaca precondition. Ikuti urutan dan catatan pada masing-masing file:

1. Base schema CBT-HERO dan upgrade sebelumnya yang menjadi prasyarat.
2. `CBT-HERO_PHASE_6D_ANSWER_SYNC_IDEMPOTENCY_UPGRADE.sql` (membuat ledger awal bila belum ada).
3. `CBT-HERO_PHASE_6D_ANSWER_SYNC_PAYLOAD_HASH_UPGRADE.sql` (menambah kolom nullable untuk ledger yang sudah ada; jangan dijalankan ulang).
4. `CBT-HERO_PHASE_5F_PSYCHOLOGY_VERSIONING_UPGRADE.sql`.
5. `CBT-HERO_PHASE_5G_PSYCHOLOGY_DIMENSION_SNAPSHOT_UPGRADE.sql`.

Periksa kondisi database sebelum setiap migration. Backup database terlebih dahulu. Migration lama dan upgrade yang sudah pernah diterapkan tidak boleh dijalankan ulang secara membabi buta. Mapping instrumen Psikologi legacy tetap membutuhkan pemetaan manual; jangan auto-infer versi/section dari data yang tidak cukup.

## Pengujian yang belum dilakukan

Belum ada bukti eksekusi untuk:

- PHP lint/static analysis.
- SQL migration pada database salinan yang representatif.
- PHPUnit/unit tests dan API/integration tests.
- Concurrency/locking dan idempotency race tests.
- START/RESUME/timeout/offline queue/reconnect/STRICT deadline.
- Academic dan Psychology renderer, media, desktop fullscreen, Android WebView/APK.
- Scoring, koreksi manual, rescore, finalisasi root/Susulan, pointer snapshot.
- Browser/mobile regression, ekspor CSV/XLSX/PDF, serta formula injection fixtures.
- Regression keseluruhan modul Akademik sampai Psikologi.

PR berjenjang yang diperiksa: #4 (5D), #5 (5F), dan #6 (5G); ketiganya masih Draft/open dan belum di-merge. Pada commit yang diperiksa, GitHub mengembalikan **0 commit statuses dan 0 workflow runs** untuk ketiga head SHA. `mergeable=true` pada PR #6 hanya berarti GitHub tidak mendeteksi konflik merge saat status terakhir diperiksa; itu bukan tanda bahwa aplikasi lolos pengujian.

## Keputusan kesiapan

**Source review selesai untuk putaran ini. Pengujian menyeluruh menjadi tahap berikutnya setelah seluruh batch implementasi dinyatakan lengkap.**

Jangan merge atau deploy berdasarkan audit source saja. Sebelum produksi, dua keputusan kebijakan yang belum boleh ditebak adalah:

- siapa yang berhak melihat, mengoreksi, dan mengekspor hasil Psikologi;
- norma/populasi mana yang boleh dipakai untuk interpretasi Psikologi, jika fitur itu memang dikehendaki.

Pekerjaan verifier APK/server Exambro harus diselesaikan sebelum Jadwal Exambro-required diaktifkan. Sampai saat itu, fail-closed guard tetap berlaku.

## Focused CI follow-up — 12 December 2026

Batch 5G workflow run `48962719169`: PHP 8.2/8.3 changed-file lint, JavaScript syntax, PHPUnit (16 tests / 72 assertions per PHP version), ordered MariaDB 10.4 migrations and Psychology runtime regression (1 test / 30 assertions) PASS. This evidence does not claim full HTTP/browser, concurrency/fault-injection, media lifecycle, physical mobile/Exambro, export-fixture or operational-scale load acceptance; those remain deferred as recorded in the Batch 5G acceptance document.
