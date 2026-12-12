# CBT-HERO — Audit Integrasi Akademik–Psikologi dan Answer Sync

Tanggal: 10 Desember 2026  
Branch: `feat/psychology-report-exports-spec`  
Cakupan: Audit integrasi terakhir lintas domain pada jalur Attempt, Answer Sync, scoring, Susulan, pointer hasil, dan finalisasi.  
Status: SOURCE AUDIT + SOURCE FIXES COMMITTED — RUNTIME VERIFICATION PENDING.

## 1. Pemisahan domain Akademik dan Psikologi

- `AnswerSyncService` menentukan domain dari Attempt yang dimiliki peserta, bukan dari input domain client.
- Attempt Akademik memuat item dari `soal_revision` dan menggunakan `AcademicAnswerService`.
- Attempt Psikologi memuat item dari `psych_item_revision`, metadata runtime dari Prepared Assignment, dan menggunakan `PsychologyAnswerService`.
- Kedua domain berbagi mekanisme ownership, client UUID/generation, server sync revision, mutation ledger, ACK, deadline otoritatif, dan batas item pada Prepared Assignment.
- Snapshot akhir tetap dipisahkan: `AcademicScoringService` untuk Akademik dan `PsychologyScoringService` untuk Psikologi.
- Finalisasi root memeriksa domain serta versi instrumen semua Attempt dalam grup Jadwal Psikologi sebelum menghitung ulang dan membuat snapshot FINAL.

## 2. Temuan AS-06 — reason partial ACK hilang

### Temuan
Pada beberapa cabang penolakan di `AnswerSyncService::processMutation()`, kode mengembalikan:

```php
return $baseAck + ['reason' => 'INVALID_MUTATION', ...];
```

Namun `$baseAck` sudah memiliki key `reason => null`. Operator array `+` PHP mempertahankan key dari array sebelah kiri, sehingga alasan penolakan baru tidak pernah menggantikan nilai null.

Cabang yang terdampak:
- Mutation bukan array.
- Format mutation tidak valid.
- Item tidak berada dalam Prepared Assignment Attempt.

ACK tetap berstatus `accepted=false`, tetapi client tidak menerima alasan yang benar. Ini melemahkan penanganan partial ACK dan pesan pemulihan jawaban.

### Perbaikan
Ketiga cabang sekarang mengisi `$baseAck['reason']` terlebih dahulu, baru mengembalikan ACK. Cabang penolakan lain yang sudah mengisi reason secara eksplisit tetap dipertahankan.

Commit: `a0cc61e04aa8b335abbe438e2b3ed002efb4e4ae`.

## 3. Temuan PS-ML-01 — pasangan MOST_LEAST parsial dapat dianggap scoring COMPLETE

### Temuan
`PsychologyAnswerService` memang menerima pasangan Most/Least parsial sebagai draft dengan auto score nol. Namun `PsychologyScoringService::scoreMostLeastSnapshot()` mengembalikan raw score nol dan tidak memberi sinyal bahwa satu sisi masih kosong. Akibatnya, loop scoring dapat tetap mempertahankan flag global `$complete=true`, sehingga hasil instrumen berpotensi menjadi COMPLETE walaupun pasangan MOST_LEAST baru diisi sebagian.

Hal ini tidak sesuai kontrak: pasangan hanya lengkap bila Most dan Least keduanya ada dan berbeda; pasangan parsial tetap draft dan kontribusi skornya nol.

### Perbaikan
Pada saat snapshot menghitung item MOST_LEAST, bila tepat satu sisi terisi, kontribusi raw tetap nol tetapi flag keseluruhan scoring menjadi incomplete. Respons kosong (kedua sisi null) tetap diperlakukan sebagai unanswered/AUTO_ZERO dan tidak disamakan dengan pasangan parsial.

Perbaikan berada di `PsychologyScoringService::snapshot()`.

Commit perbaikan akhir: `70cb24209a4057782441a7f4df408d88365c7d2d`.

## 4. Siklus Susulan dan hasil resmi

Source yang ditelusuri:
- `AttemptStartService::start()`
- `AttemptFinalizeService::finalize()`
- `ResultSnapshotService::create()`
- `ResultFinalizationService::finalize()`
- `PsychologyScoringService::snapshot()`
- `AcademicScoringService::snapshot()`

Kontrak yang terlihat konsisten pada source:
- START mengunci root Jadwal sebelum child/Susulan, sejalan dengan finalisasi.
- Replacement hanya dapat menggantikan Attempt FINISHED terbaru; Attempt lama menjadi SUPERSEDED dalam transaksi START.
- AttemptFinalize memproses Attempt aktif, menghitung snapshot sesuai domain, mengubah status menjadi FINISHED, lalu membuat snapshot dan pointer dalam transaksi yang sama.
- ResultSnapshotService memvalidasi konteks Attempt Psikologi dari database sebelum insert: FINISHED, root MAIN, hubungan root/Susulan, Kegiatan, dan membership peserta.
- Pointer resmi tidak mundur ke Attempt ID lebih rendah; rescore Attempt lama tidak dapat mengganti hasil Susulan yang lebih baru.
- Finalisasi root menolak Attempt ACTIVE, memvalidasi pointer Psikologi yang ada, menghitung ulang Attempt FINISHED, dan menolak scoring yang belum COMPLETE.
- Attempt SUPERSEDED tidak ikut diproses sebagai Attempt FINISHED pada finalisasi root.

## 5. Batas audit

- Source client/browser yang mengelola antrean mutation belum diverifikasi secara lengkap pada audit ini. Pemeriksaan bahwa client hanya menghapus mutation yang ACK accepted dan mempertahankan yang ditolak tetap wajib.
- Belum dibuktikan melalui DB fixture bahwa skor MATRIX Answer Sync sama dengan skor snapshot untuk seluruh tipe respons valid.
- Belum dijalankan uji pasangan MOST_LEAST kosong, parsial, lengkap, pilihan sama, dan opsi tidak dikenal melalui API hingga hasil final.
- Belum dijalankan uji replacement Susulan berantai dan pointer resmi di MariaDB.
- Belum dijalankan PHP lint, PHPUnit, SQL upgrade, browser/offline retry, atau concurrency test.

## 6. Checklist sebelum Ujicoba Menyeluruh

- [ ] Uji unit regresi ACK untuk INVALID_MUTATION, ITEM_NOT_ASSIGNED, ANSWER_INVALID, TIME_EXPIRED, dan DUPLICATE_ACK.
- [ ] Uji API Answer Sync Akademik dan Psikologi, termasuk batch campuran accepted/rejected.
- [ ] Uji client: mutation rejected tidak dihapus; mutation accepted tidak dikirim sebagai perubahan baru; retry memakai mutation ID dan payload yang sama.
- [ ] Uji MOST_LEAST empty/partial/complete dan pastikan partial membuat scoring status IN_PROCESS serta final_score null.
- [ ] Bandingkan hasil auto score pada Answer Sync dengan hasil snapshot untuk MATRIX SINGLE_CHOICE, MULTIPLE_CHOICE, dan MOST_LEAST.
- [ ] Uji Attempt utama → Susulan replacement → Susulan replacement berikutnya → official pointer → finalisasi.
- [ ] Uji role permission pada endpoint scoring generik dan Psikologi.
- [ ] Jalankan lint, PHPUnit, SQL preflight/upgrade yang diperlukan, dan acceptance runtime setelah seluruh implementasi selesai.

## Kesimpulan

Dua cacat source-level ditemukan dan diperbaiki pada audit ini: alasan penolakan partial ACK yang hilang, serta pasangan MOST_LEAST parsial yang dapat membuat scoring dianggap lengkap. Jalur pemisahan domain Akademik/Psikologi, penggantian Attempt, snapshot, pointer resmi, dan finalisasi konsisten pada pembacaan source dalam cakupan ini. Status keseluruhan tetap **SOURCE AUDIT COMPLETE / RUNTIME VERIFICATION PENDING**.


## Audit lanjutan — permanent rejection dan FINALIZE client (11 Desember 2026)

### Temuan
- `exam-sync.js` menghapus mutation dari `sync_queue` setelah server memberi permanent ACK rejection, lalu menyimpan payload dan alasan ke `runtime_state.rejected_mutations`.
- `drain()` sebelumnya hanya memeriksa jumlah baris `sync_queue`. Ketika semua mutation mendapat permanent rejection, queue menjadi kosong dan `drain()` mengembalikan sukses.
- Akibatnya `exam-submit.js` dapat meneruskan FINALIZE walaupun jawaban lokal ditolak server.
- Ringkasan konfirmasi menghitung `answer_store` lokal tanpa mengecualikan item yang memiliki rejection belum terselesaikan. Jawaban yang belum pernah tersimpan di server dapat terlihat sebagai sudah dijawab.

### Perbaikan source
- Drain untuk submit normal sekarang mensyaratkan queue kosong **dan** tidak ada permanent rejection yang belum diselesaikan.
- Drain untuk TIMEOUT tetap dapat selesai setelah seluruh queue memperoleh ACK terminal, termasuk `TIME_EXPIRED`; ini mempertahankan kewajiban menutup Attempt saat waktu habis.
- Rejection disimpan sebagai riwayat. Jika mutation baru untuk item yang sama diterima server pada revision yang mencakup revision yang ditolak, rejection sebelumnya ditandai `RESOLVED`. `REANSWER_REQUIRED` dapat diselesaikan oleh mutation baru pada revision reset yang sama.
- Ringkasan konfirmasi tidak lagi menghitung jawaban lokal pada item dengan rejection aktif; warning menjelaskan jumlah jawaban yang ditolak.
- Drain berhenti segera jika queue sudah kosong tetapi masih ada rejection aktif; tidak menunggu timeout retry yang tidak akan menyelesaikan apa pun.

### Regression test dan CI
- Ditambahkan Node built-in test untuk: normal drain menolak unresolved rejection; timeout drain tetap dapat menutup Attempt; rejection RESOLVED tidak memblokir; accepted revision menyelesaikan rejection sebelumnya; dan `REANSWER_REQUIRED` dapat diselesaikan pada revision reset.
- Workflow Quality Gate kini menjalankan `node --test tests/js/*.test.js` selain syntax check.
- Commit source terakhir untuk perbaikan drain: `9d8e128c1626888e31e597ff3ba99fa42835f9f5`.
- MariaDB integration baseline tetap: **3 tests / 169 assertions**.
- Quality Gate run `48799717215` pada commit tersebut: seluruh 5 job PASS; JavaScript behavior test **5/5 PASS**.

### Batas verifikasi
- Node tests memakai mock minimal runtime/storage, bukan IndexedDB browser sesungguhnya.
- Belum dilakukan browser acceptance offline → reconnect → rejected ACK → re-answer → accepted ACK → submit, termasuk refresh/pagehide dan dua tab.
- Belum dilakukan stress/concurrency test Answer Sync vs Live Edit vs FINALIZE pada MariaDB.
- TIMEOUT tetap mengikuti strict server deadline; client archive lokal dibersihkan setelah FINALIZE sukses sesuai cleanup lifecycle. Pengujian browser nyata untuk kondisi ini masih diperlukan.


## Verifikasi lanjutan tab lease dan status rejection (11 Desember 2026)

### Perubahan
- Status sinkronisasi pada antrean kosong dan setelah ACK sekarang menghitung hanya rejection yang belum berstatus `RESOLVED`. Riwayat rejection yang sudah diperbaiki tidak lagi ditampilkan sebagai rejection aktif.
- Regression test tab lease mencakup: tab kedua ditolak ketika lease pertama masih segar; lease kedaluwarsa dapat diambil alih; halaman lama yang kembali dari BFCache mengunci diri jika tab lain telah mengambil lease.
- Test client dijalankan bersama test drain/rejection pada Quality Gate.

### Hasil CI
- Commit: `c0dd0b5f239704e7ea608b8ab49a65d4decf647c`.
- JavaScript behavior tests: **8 tests, 8 PASS**.
- PHP 8.2 lint/PHPUnit: PASS.
- PHP 8.3 lint/PHPUnit: PASS.
- MariaDB 10.4 Psychology integration: PASS.
- MariaDB 10.4 Phase 9 idempotency migration: PASS.
- Seluruh 5 job Quality Gate: PASS.

### Batas verifikasi yang tetap berlaku
- Tab lease tests menggunakan VM dan mock localStorage/window; belum menggunakan dua tab browser nyata atau menguji BroadcastChannel antar-tab di browser.
- Belum ada Playwright/Cypress browser acceptance untuk offline → reconnect → rejection → re-answer → accepted ACK → submit.
- Belum diuji pagehide/pageshow pada browser nyata, IndexedDB quota/transaction failure, multi-tab race timing, maupun dua tab yang menulis bersamaan.
- Karena itu hasil ini adalah regression test client-side dan CI, bukan klaim browser E2E.


## Audit keamanan sesi peserta — revocation race (11 Desember 2026)

### Temuan
Filter `participant-auth:api` memvalidasi status akun dan `credential_revision` sebelum controller berjalan. Beberapa operasi mutasi kemudian memulai transaksi dan mengunci baris peserta, tetapi tidak memeriksa ulang nilai otoritatif tersebut di dalam transaksi. Perubahan status akun atau reset kredensial yang terjadi di antara kedua tahap itu dapat membuat satu request yang membawa sesi lama tetap melanjutkan operasi.

### Perbaikan
- Menambahkan `ParticipantSessionGuardService::lockActive()`: mengunci baris `peserta`, memastikan status `ACTIVE`, dan membandingkan `credential_revision` sesi dengan nilai database.
- Menerapkan pemeriksaan transaksional untuk START, RESUME, Answer Sync, FINALIZE Attempt, Fullscreen Pause, dan Fullscreen Resume.
- Controller meneruskan `credential_revision` dari sesi yang telah divalidasi filter.
- Request yang tertinggal setelah reset kredensial ditolak dengan `SESSION_REVOKED`; akun yang tidak aktif/tidak ditemukan ditolak dengan `AUTH_REQUIRED`.
- Menambahkan 4 unit test untuk sesi cocok, revision berubah, akun nonaktif, dan peserta tidak ditemukan.

### Batas verifikasi
Pemeriksaan ini menutup celah antara filter dan transaksi pada jalur mutasi yang disebutkan. Endpoint baca seperti bootstrap/status/media masih mengandalkan filter request-level; tidak diklaim sebagai transaksi yang mengunci sesi sepanjang pembacaan. Uji race paralel yang benar-benar mengubah kredensial bersamaan dengan request masih memerlukan integrasi MariaDB terisolasi.


## Browser E2E — IndexedDB offline recovery (11 Desember 2026)

### Skenario yang benar-benar dijalankan
- Chromium headless dengan IndexedDB browser nyata (Dexie).
- Jawaban masuk antrean ketika browser offline.
- Halaman ditutup dan dibuka kembali; antrean dan runtime state tetap tersedia.
- Browser kembali online dan server mock memberi permanent rejection `ANSWER_INVALID`.
- `drain()` normal tetap menolak finalisasi ketika rejection belum diselesaikan.
- Peserta mengirim jawaban baru dengan revisi lebih tinggi; server mock memberi accepted ACK.
- Riwayat rejection berubah menjadi `RESOLVED` dan `drain()` normal mengizinkan proses berikutnya.

### Hasil
- Workflow commit `abddfeefd0c5d2203721a6b008ecfe47203e7226`: **5/5 job PASS**.
- Browser E2E: PASS pada Chromium + IndexedDB; test menjalankan UI Submit aktual, memastikan FINALIZE tidak dipanggil saat rejection belum selesai, lalu mengirim FINALIZE setelah re-answer diterima.
- JavaScript behavior tests: 8/8 PASS.
- PHP 8.2, PHP 8.3, MariaDB 10.4 Psychology integration, dan Phase 9: PASS.

### Batas verifikasi
- Request Answer Sync memakai mock response; test ini tidak menjalankan CI4 controller/service atau MariaDB untuk mutation yang sama.
- Test menjalankan `exam-submit.js` dan memverifikasi POST FINALIZE melalui mock endpoint setelah ACK diterima, termasuk cleanup IndexedDB/localStorage setelah redirect. Endpoint FINALIZE masih mock, bukan CI4 controller/service dan MariaDB.
- Konflik pembukaan Attempt dari dua tab Chromium nyata sudah diuji: tab pertama memperoleh lease dan tab kedua dikunci. Race ketika kedua tab dibuka hampir bersamaan, pertukaran BroadcastChannel saat timing bersamaan, serta BFCache pada browser nyata masih belum diuji.
- Quota/transaction failure IndexedDB dan refresh ketika fetch Answer Sync sedang berlangsung masih belum diuji.
- Dengan demikian, ini adalah browser E2E untuk pemulihan antrean offline, bukan full participant-exam E2E.

### Infrastruktur CI
Job browser dipatok ke `ubuntu-24.04` karena runner `ubuntu-latest` yang tersedia pada percobaan awal memakai Ubuntu 26.04 yang belum didukung Playwright 1.56.1.

## Race pembukaan dua tab serentak — Chromium (11 Desember 2026)

### Pengujian
- Browser E2E sekarang membuka dua halaman Chromium pada origin dan Attempt yang sama secara bersamaan.
- Kedua halaman disiapkan lebih dahulu, lalu script `exam-tab-lock.js` diinjeksi pada kedua tab dalam satu giliran eksekusi untuk memperbesar overlap inisialisasi.
- Skenario diulang 8 kali menggunakan Attempt ID berbeda.
- Invariant yang diuji: maksimal satu tab boleh tetap aktif. Dua tab terkunci bersamaan tetap dianggap fail-closed dan tidak melanggar invariant keselamatan; test tidak mengklaim tepat satu tab selalu menang.

### Hasil CI
- Commit: `bdffaef0752845c7338198b8c7c53ece20c4803d`.
- Browser E2E Chromium: PASS untuk pemulihan offline, submit guard, FINALIZE mock, konflik tab berurutan, dan 8 putaran pembukaan tab serentak.
- Quality Gate run `48805668064`: **5/5 job PASS** (PHP 8.2, PHP 8.3, JavaScript + Chromium E2E, MariaDB 10.4 Psychology integration, MariaDB 10.4 Phase 9 migration).

### Batas verifikasi
- Test memverifikasi invariant tidak ada dua tab aktif bersamaan, bukan fairness atau jaminan satu tab pasti memperoleh lease.
- Test berjalan pada Chromium headless CI dan tidak membuktikan perilaku semua browser/perangkat.
- Race BroadcastChannel dan storage event diuji lewat startup browser nyata, tetapi belum dilakukan stress test multi-proses/perangkat.
- Answer Sync dan FINALIZE tetap menggunakan endpoint mock pada browser E2E; integrasi alur browser sampai CI4 controller/service dan MariaDB belum dijalankan.

## Pengujian lanjutan — refresh Sync, kegagalan IndexedDB, dan batas BFCache (11 Desember 2026)

### Refresh saat Answer Sync berlangsung
- Browser Chromium memutus request `/sync` setelah mutation dikirim tetapi sebelum ACK diterima.
- Setelah halaman ditutup dan dibuka kembali, mutation tetap ada pada IndexedDB.
- Retry mengirim `mutation_id` yang persis sama; ACK diterima dan mutation dihapus dari antrean.
- Hasil: PASS. Pengujian menggunakan endpoint mock; bukan endpoint CI4/MariaDB.

### Kegagalan transaksi penyimpanan lokal
- Browser E2E memaksa transaksi Dexie/IndexedDB gagal dengan `QuotaExceededError`.
- `CbtExamAnswerStore.save()` harus reject, mengunci input dan Attempt, mengeluarkan event `cbt:local-storage-error`, mengubah status menjadi `locked`, serta tidak meninggalkan answer atau mutation parsial.
- Hasil: PASS pada Chromium E2E.

### Pembukaan tab serentak
- Dua tab dibuka hampir bersamaan untuk Attempt yang sama dan diulang 8 putaran.
- Invariant: tidak boleh ada dua tab yang sama-sama aktif. Kondisi kedua tab terkunci tetap fail-closed.
- Hasil: PASS pada Chromium E2E.

### BFCache — batas pengujian
- Implementasi tab lock diperbaiki agar kanal BroadcastChannel ditutup pada `pagehide`, kemudian dibuat kembali setelah `pageshow.persisted` lolos pemeriksaan lease. Listener `beforeunload` dihapus karena `pagehide` sudah menangani pelepasan lease dan listener tambahan dapat menghambat BFCache.
- Unit test `a page restored from bfcache locks itself when another tab acquired the lease` PASS.
- Browser E2E Chromium CI tidak benar-benar memulihkan halaman dari BFCache (event `pageshow.persisted` tidak terpenuhi pada harness). Karena itu navigasi BFCache browser nyata **belum dinyatakan PASS** dan tidak dimasukkan sebagai syarat browser E2E yang lulus. Perilaku lintas browser/perangkat tetap perlu diuji pada browser target.

### Quality Gate
- Commit terverifikasi: `d7c601263f8e65ca21472ffad197e23da9920358`.
- Run `48808712603`: **5/5 job PASS** — PHP 8.2, PHP 8.3, JavaScript + Chromium E2E, MariaDB 10.4 Psychology integration, MariaDB 10.4 Phase 9 migration.
- Browser log: `PASS: Chromium offline recovery + submit guard + FINALIZE + refresh retry + IndexedDB failure guard + sequential and simultaneous two-tab lock`.
- Sync/FINALIZE masih memakai endpoint mock pada browser E2E. Belum ada klaim browser E2E terhadap controller/service CI4 dan MariaDB.
