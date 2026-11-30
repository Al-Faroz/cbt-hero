# CBT-HERO — Batch 5D Attempt / Renderer / Mobile Source Audit

Tanggal: 2026-11-25

> Source-level audit dan hardening. Acceptance browser/device, PHP lint, PHPUnit, dan integrasi tetap DEFERRED. Dokumen ini tidak menyatakan PASS.

## Scope source

- Participant renderer: `exam-renderer.js`, `question-renderer.js`, `exam-display.js`.
- Local-first answer persistence: `exam-answer-store.js`, `exam-db.js`.
- Navigation, palette, image zoom: `exam-navigation.js`, `exam-display.js`.
- Timer, bootstrap, offline cache: `exam-timer.js`, `exam-bootstrap.js`, `exam-runtime-state.js`.
- Sync/revision/finalize: `exam-sync.js`, `exam-submit.js`.
- Pause/fullscreen/tab lock: `exam-fullscreen-guard.js`, `exam-tab-lock.js`.
- API status: `AttemptRuntimeService.php`.

## Temuan dan perbaikan

### 5D-01 — error handler Fullscreen Guard memanggil elemen DOM sebagai fungsi
Di catch `sendPause()`, `message` adalah HTMLElement tetapi dipanggil seperti fungsi. Ini melempar TypeError sebelum retry timer dijadwalkan, sehingga kegagalan simpan pause (misalnya offline) dapat membuat tombol resume tetap disabled dan tidak ada retry.

Perbaikan: gunakan `message.textContent`; retry dengan pause Idempotency-Key yang sama tetap dijadwalkan.

File: `assets/js/exam-fullscreen-guard.js`  
Commit: `a64f39957994c02836f4ba02d45cb97e9e60e31f`

### 5D-02 — input debounce dapat hidup kembali setelah revision REANSWER/VOID
`applyRevisionChanges()` sebelumnya menghapus answer/sync queue sebelum flush text debounce. `renderIndex()` kemudian flush pending snapshot lama dan dapat membuat kembali jawaban/queue yang seharusnya dihapus.

Perbaikan: flush pending renderer lebih dahulu, baru transaction revision update dan penerapan answer policy.

File: `assets/js/exam-sync.js`  
Commit: `a7811c28ee4678b6b95f317dec386750340ea565`

### 5D-03 — retryable ACK dapat menyebabkan sync loop rapat
Jika batch mengandung ACK transient/unknown atau ACK hilang, mutation tetap berada di queue tetapi client sebelumnya segera menjalankan `queueMicrotask(syncOnce)`. Hal ini dapat mengulang request terus-menerus.

Perbaikan:
- Batch dengan mutation unresolved memakai exponential backoff + jitter.
- Retry timer tidak dibatalkan oleh panggilan `drain()`; `syncOnce()` tidak melewati backoff yang masih aktif.
- Batch yang seluruhnya selesai tetap dapat melanjutkan chunk berikutnya tanpa delay.

File: `assets/js/exam-sync.js`  
Commits: `a26763c3641961956a1855a6e637f7824ec6d9d5`, `36ec4b381e54f1578b1cf42ea63ecad97c23c6c9`

### 5D-04 — cache offline dapat menghidupkan kembali Attempt setelah server menolak akses
Bootstrap sebelumnya fallback ke cache untuk semua HTTP error, termasuk 401/403/404/409 yang merupakan penolakan otoritatif server.

Perbaikan:
- HTTP 4xx otoritatif (kecuali 408/429) hard-lock dan tidak memakai cache.
- Status Attempt terakhir dari status API dipersist di IndexedDB.
- Cache recovery menolak status terakhir non-ACTIVE.

File: `assets/js/exam-bootstrap.js`, `assets/js/exam-sync.js`  
Commits: `94eb46b100e44f27dafa87c2e47fd237ff600f2d`, `f6470ce4ede38b9598a81381a869b04b5f3e2c8d`, `9237186c40f6fa15c650b1dc2a5b8fdea22f3362`

### 5D-05 — pause server tidak tercermin konsisten pada workspace/timer
Status API sudah mengembalikan `paused`, tetapi client hanya memeriksa status ACTIVE/FINISHED. Operator pause dapat tidak mengunci input; timer juga dapat tetap berjalan. Timer bootstrap juga dapat menghitung deadline mentah ketika Attempt sudah paused.

Perbaikan:
- Status API mengembalikan `pause_reason` dari pause event aktif.
- Runtime menyimpan `pauseReason`; sync status mengunci workspace, menampilkan overlay sesuai alasan, dan membuka kembali sesi setelah server resume.
- Server resume memicu pemeriksaan ulang Fullscreen Guard dan sync queue.
- Bootstrap paused langsung membekukan timer pada `remaining_seconds`; status polling paused tidak mengirim event yang membatalkan pause timer.
- UI resume Fullscreen Guard dapat diaktifkan saat status server mengonfirmasi pause.

File:
- `app/Services/AttemptRuntimeService.php`
- `assets/js/exam-runtime-state.js`
- `assets/js/exam-sync.js`
- `assets/js/exam-timer.js`
- `assets/js/exam-fullscreen-guard.js`

Commits:
- `f59867076c62df8f10d8b8aa96047677ceeb2e78`
- `1a0a1574cc6c3daec8bec5d1eecd4fd852b2d169`
- `a07c6a734f4249f9931de114cd9bbd1379152d8e`
- `2631efa3d3c906fbb3da6cdd9516a56bba6dea42`
- `3d82e60544d92bbd63d475c9e638550468c2c067`
- `9486f830d2ce8fbfc568db46d03141a2b9ea1732`
- `f92b7b23f3c172ed8d97ed39b4975a49a18286f4`

Acceptance E33–E57 ditambahkan pada `CBT-HERO_PHASE_6_ATTEMPT_ENGINE_ACCEPTANCE.md`.

## Acceptance yang masih DEFERRED

- E01–E57: seluruh Attempt Engine, local-first, sync, timeout, pause/resume, finalisasi, cache, dan security.
- PRM01–PRM20: enam tipe soal, rich content, zoom, mobile viewport, offline, palette, dan jawaban.
- Belum menjalankan PHP lint, PHPUnit, browser automation, Android device/browser tests, IndexedDB fault/reload tests, atau DB concurrency.
- Belum ada klaim PASS.

## Sisa source audit sebelum Batch 5D ditutup

1. Selesaikan review semantik enam tipe soal terhadap bank/import/scoring (termasuk PG Bertingkat dan Matching) serta mobile viewport.
2. Selesaikan review Answer Sync server-side terhadap ACK transient/permanent, pause, deadline, dan revision policy.
3. Review offline re-entry, timeout pending, dan finalize idempotency end-to-end.
4. Sinkronkan master docs, route/API contract, dan acceptance setelah audit selesai.

Semua perubahan pada dokumen ini tetap source-level; acceptance E01–E57 dan PRM01–PRM20 belum dieksekusi.


### 5D-06 — pause/resume server tidak tersinkron ke workspace dan timer
Attempt status API sudah menyertakan `paused`, tetapi client sebelumnya hanya memeriksa `status=ACTIVE/FINISHED`. Operator pause dapat tidak mengunci input dan timer dapat terus berjalan. Timer bootstrap juga menghitung `deadline_at` mentah pada Attempt paused.

Perbaikan:
- Status API menambahkan `pause_reason` dari event pause terbuka.
- Runtime menyimpan alasan pause; sync status mengunci workspace dan menampilkan overlay sesuai OPERATOR/FULLSCREEN_EXIT.
- Server resume membuka kembali sesi, memperbarui deadline, memicu Fullscreen Guard untuk memeriksa fullscreen, dan meminta sync queue dilanjutkan.
- Timer paused menggunakan `remaining_seconds` dari server; status poll paused tidak mengirim event deadline yang membatalkan pause.
- Pause yang sudah ada sebelum workspace dibuka juga dikunci, termasuk client dengan Exambro-required ON.

File: `AttemptRuntimeService.php`, `exam-runtime-state.js`, `exam-sync.js`, `exam-timer.js`, `exam-fullscreen-guard.js`.

Commits:
- `f59867076c62df8f10d8b8aa96047677ceeb2e78`
- `1a0a1574cc6c3daec8bec5d1eecd4fd852b2d169`
- `a07c6a734f4249f9931de114cd9bbd1379152d8e`
- `2631efa3d3c906fbb3da6cdd9516a56bba6dea42`
- `3d82e60544d92bbd63d475c9e638550468c2c067`
- `9486f830d2ce8fbfc568db46d03141a2b9ea1732`
- `f92b7b23f3c172ed8d97ed39b4975a49a18286f4`

### 5D-07 — status polling mengabaikan penolakan otoritatif client/session
Status polling sebelumnya mengabaikan seluruh HTTP error. Jika server mengembalikan CLIENT_MISMATCH/CLIENT_GENERATION_MISMATCH/ATTEMPT_NOT_ACTIVE, workspace masih dapat menerima input lokal dan sync queue akan mencoba ulang.

Perbaikan:
- HTTP 4xx otoritatif selain 408/429 mem-hard-lock workspace.
- Cache status ditandai BLOCKED sehingga tidak dapat dipulihkan sebagai sesi ACTIVE offline.
- Attempt runtime ditandai BLOCKED agar Answer Sync tidak meneruskan request.
- Attempt non-ACTIVE dari Manager menampilkan overlay selesai dan tautan kembali ke daftar ujian.

File: `assets/js/exam-sync.js`  
Commits: `3dd57f0bccbe6516d127e1b564f34f9709a94448`, `89d2253f9eb39ed53d6b0dcab89ebc63d048e252`.

Acceptance E36–E40 ditambahkan pada Phase 6; masih DEFERRED.


### 5D-08 — retry Fullscreen Resume memakai key baru
Service Fullscreen Guard sudah mendukung replay melalui `participant_operations`, tetapi client sebelumnya membuat Idempotency-Key baru pada setiap klik. Jika server berhasil resume tetapi response hilang, retry baru akan mendapat FULLSCREEN_PAUSE_NOT_FOUND.

Perbaikan: client menyimpan `resumeKey` selama satu operasi resume; key baru dibuat hanya untuk siklus pause/resume berikutnya. Key di-reset setelah sukses dan ketika pause fullscreen baru dimulai.

File: `assets/js/exam-fullscreen-guard.js`  
Commit: `edd543fc643e005018c2f80431ad277224076bf7`  
Acceptance E41 ditambahkan; belum diuji melalui retry API/browser.


### 5D-09 — replay Fullscreen Pause dapat melaporkan state lama
Jika pause request berhasil tetapi response hilang, lalu Manager sudah resume sebelum retry pause tiba, service sebelumnya mengembalikan `paused=true` hanya berdasarkan operasi lama meskipun Attempt sudah tidak paused.

Perbaikan:
- Replay pause membaca state Attempt terkini.
- Jika pause sudah diakhiri, response replay mengembalikan `paused=false` dan deadline terkini.
- Client menutup overlay lama dan memicu pemeriksaan ulang fullscreen; jika browser masih keluar fullscreen, pause cycle baru dimulai dengan key baru.

File:
- `app/Services/AttemptFullscreenGuardService.php`
- `assets/js/exam-fullscreen-guard.js`

Commits:
- `1d68428cbb0833d879a0d0f4d08472bea3cbdaa5`
- `b4b8104a0e12a511be87f2c60fd60083ef66610e`

Acceptance E42 ditambahkan; belum diuji dengan concurrency/retry fixture.


### 5D-10 — timer tetap berjalan setelah status terminal dari server
Status non-ACTIVE sebelumnya hanya mengunci input. Countdown lokal masih dapat mencapai nol dan mengirim TIMEOUT kedua setelah Manager mengakhiri Attempt.

Perbaikan: status FINISHED/SUPERSEDED maupun error ATTEMPT_NOT_ACTIVE/NOT_FOUND mengunci timer dengan pause reason terminal. Client mismatch pada Attempt yang masih ACTIVE tetap tidak menghentikan waktu authority.

File: `assets/js/exam-sync.js`  
Commits: `0f6b9d182b8225021507254f8ac8dec31924b484`, `626e829f942dd7210a684e438f4258ceb50434a1`.

Acceptance E43 ditambahkan; belum diuji dengan Manager force-finish/status polling.


### 5D-11 — TIMEOUT_PENDING tidak retry jika server gagal saat client sudah online
Timeout offline disimpan sebagai `TIMEOUT_PENDING` dan dicoba ulang saat event online/bootstrap. Namun jika finalisasi sudah dicoba online lalu gagal sementara (misalnya 5xx), tidak ada event baru yang menjamin retry; peserta dapat tertahan dalam state pending.

Perbaikan:
- Drain yang belum selesai menjadwalkan retry timeout finalization.
- Error finalization timeout menjadwalkan exponential backoff + jitter hingga 30 detik.
- Idempotency-Key `finish_key` dipertahankan pada semua retry.
- Event online mempercepat retry dengan membatalkan timer backoff yang sedang menunggu.
- Sukses finalisasi membersihkan timer retry dan cache lokal.

File: `assets/js/exam-submit.js`  
Commit: `e89d6ab174adcf3474ca553efd97e842b8f21dda`  
Acceptance E44 ditambahkan; belum diuji melalui fault injection.


Routes/API contract juga disinkronkan: status participant sekarang mendokumentasikan `remaining_seconds` dan `pause_reason` untuk pause/resume server.

Commit: `3e3b478545c18ee2605fa5d8fa00ee63ff94edf1`.



### 5D-12 — pause state hasil polling belum disimpan untuk offline reload
Status polling sudah mengunci workspace ketika server pause, tetapi hanya menyimpan status ACTIVE/deadline/sync revision. Jika browser refresh saat offline, cache dapat memulihkan `paused=false` dari bootstrap lama dan membuka input.

Perbaikan:
- IndexedDB runtime_state menyimpan `server_paused`, `server_pause_reason`, dan `server_remaining_seconds` setiap status poll.
- Bootstrap cache memulihkan nilai terakhir tersebut; status resume terbaru juga menghapus pause cache.
- Bootstrap network menyimpan state pause yang diterima dari server.

File: `assets/js/exam-sync.js`, `assets/js/exam-bootstrap.js`  
Commits: `b5e25bf9c1d90fb39b700d0f729018f2a4f2ee4e`, `dc916b194ca4776aa2f0d8459da7f7d0dc6a3d1c`.  
Acceptance E45 ditambahkan; belum diuji dengan IndexedDB reload/offline fixture.


### 5D-13 — bootstrap 4xx belum menandai cache sebagai BLOCKED
Status polling sudah mempersist BLOCKED pada penolakan client, tetapi bootstrap 4xx hanya menampilkan hard-lock. Jika peserta kemudian offline dan reload, runtime_state lama masih ACTIVE dan cache dapat dipulihkan.

Perbaikan: bootstrap authoritative 4xx juga menyimpan `server_attempt_status=BLOCKED`; hanya bootstrap network yang berhasil dapat mengembalikannya ke ACTIVE.

File: `assets/js/exam-bootstrap.js`  
Commit: `8f4a01e4e6b5ba20a70b45e1c8151802ac0bf5ad`.  
Acceptance E46 ditambahkan; belum diuji melalui reload sequence.


### 5D-14 — workspace bootstrap melewati gate TAHAN
`AttemptResumeService` sudah memeriksa `access_state=BUKA`, tetapi reload workspace memanggil `AttemptBootstrapService` langsung tanpa memeriksa akses Jadwal. Peserta yang refresh setelah Manager menahan Jadwal dapat memuat ulang soal tanpa RESUME.

Perbaikan: bootstrap menolak `access_state != BUKA` dengan `423 SCHEDULE_HELD`. Workspace yang sudah aktif dan tidak refresh tetap berjalan; status polling tidak mem-pause Attempt karena TAHAN bukan pause.

File: `app/Services/AttemptBootstrapService.php`  
Commit: `11d5493d41f785c1b13ca505008d29fdaaddb734`.  
Acceptance E47 ditambahkan; belum diuji dengan perubahan access state saat sesi aktif.


Routes/API contract Phase 6 juga disinkronkan untuk guard `SCHEDULE_HELD` pada bootstrap re-entry dan membedakannya dari sesi yang sudah aktif.

Commit: `0ad99e6b645f00a709f8e77ecd2d4a6510e68a26`.


### 5D-15 — critical image hanya dipre-fetch ke HTTP cache, bukan penyimpanan offline yang durable
`exam-media.js` sebelumnya membuat `Image()` untuk critical image dan menunggu load, tetapi tidak menyimpan blob di IndexedDB. Browser cache dapat dieviction sehingga reload offline tidak menjamin gambar tersedia.

Perbaikan:
- Dexie v2 menambahkan `media_cache` keyed per Attempt + media asset.
- Critical local image di-fetch dengan same-origin credentials dan disimpan sebagai Blob.
- Bootstrap network/cache menghidupkan object URL dari Blob sebelum event bootstrap-ready/render.
- Live revision juga memprefetch/cache media baru; event PACKAGE_READY tidak dikirim ulang.
- Cleanup finalisasi menghapus blob media untuk Attempt tersebut.
- Media external Google Drive tetap berupa referensi; tidak diklaim offline-cached.

File:
- `assets/js/exam-db.js`
- `assets/js/exam-media.js`
- `assets/js/exam-bootstrap.js`
- `assets/js/exam-sync.js`
- `assets/js/exam-submit.js`
- `app/Services/QuestionRuntimeItemService.php`

Commits:
- `ad25c427dda857688156ed7484d9bfd3b24f6283`
- `3f5adf790ea6950d3ee1f49f2bec5f02050ec025`
- `81e6629698cf1da4d42394713413c37eb220258a`
- `298e664bfcea43bba20f04dec1e0d699768d802e`
- `7fddb5a5b450f055a68c676baa35db520e877668`
- `0628fbf51d4b09f8ef50784b5d86272bae7c6966`
- `3753c7aa8e8a33f7ec0c14d501a19ffa745ff295`
- `ae7fd517929fe96f6bd62c42a6916f486967bc23`

Acceptance E48–E49 ditambahkan; belum diuji dengan IndexedDB quota/reload/offline/device fixtures.


Critical image prefetch kini dibatasi 8 detik per asset menggunakan AbortController agar koneksi media yang macet tidak menahan bootstrap tanpa batas.

Commit: `8aec7317e22596e4d53fbba390cd19802e28c78b`. Acceptance E50 ditambahkan; belum diuji dengan network throttling.


Prefetch gambar critical kini dibatasi maksimal empat fetch paralel per participant; object URL lama tidak dicabut saat live revision agar gambar pada item yang masih tampil tidak rusak. Commits: `6759fddeaa3a50d7dee9a9921214dba61d6f8735`, `755f26309e75daf948db36090ed227ed6f65a44d`. Acceptance E51 ditambahkan; belum diuji pada beban banyak participant.


### 5D-16 — tab lock localStorage check/write tidak atomik
Dua tab yang terbuka hampir bersamaan dapat membaca lock kosong sebelum salah satu menulis; BroadcastChannel sebelumnya hanya menjawab PROBE dan tidak memproses ALIVE.

Perbaikan: tab yang menerima ALIVE dari tab lain segera hard-lock, menghentikan heartbeat, dan melepas lock jika masih miliknya. Release dipasang pada beforeunload dan pagehide. Jika dua tab benar-benar race, keduanya dapat terkunci sementara; tidak ada dua workspace yang dibiarkan aktif.

File: `assets/js/exam-tab-lock.js`  
Commit: `4b8078152bf0d4186176d9a1491b727b0d571faf`.  
Acceptance E52 ditambahkan; belum diuji dengan browser automation multi-tab.


Tab lock juga menangani Back-Forward Cache: pagehide melepas heartbeat/lock tanpa menutup channel; pageshow persisted memeriksa lock terbaru lalu menyalakan heartbeat kembali. Commit: `1d393eacdcdb91f3728d65b39f429ae0e08bb972`. Acceptance E53 ditambahkan; belum diuji pada browser mobile/BFCache.


### 5D-18 — replay Fullscreen Resume lama dapat menutupi pause baru
Jika operasi Resume lama di-replay setelah Attempt masuk pause baru, service sebelumnya selalu mengembalikan `paused=false`. Client dapat membuka overlay padahal server masih paused.

Perbaikan:
- Replay Resume memeriksa pause event yang masih terbuka dan mengembalikan state pause terkini.
- Client mempertahankan lock dan menampilkan tombol Resume hanya bila reason adalah FULLSCREEN_EXIT; pause operator tetap menunggu Manager.
- Resume key lama di-reset ketika replay mendeteksi pause cycle baru.

File:
- `app/Services/AttemptFullscreenGuardService.php`
- `assets/js/exam-fullscreen-guard.js`

Commits:
- `2c10a9e36f15dafdb710761abb4643669e5d3aeb`
- `057a0e8c70cf4637b71f90e87b169c3c40caffba`

Acceptance E54 ditambahkan; belum diuji dengan pause/resume race.


### 5D-19 — numeric option_key dapat hilang dari payload participant
Schema mengizinkan `option_key VARCHAR(64)`, tetapi PHP associative array mengubah key numerik menjadi integer. Runtime sebelumnya hanya menerima string pada loop option order sehingga opsi bernilai numerik dapat terbuang.

Perbaikan: option order dan keys dinormalisasi menjadi string sebelum de-duplication dan payload dibangun.

File: `app/Services/QuestionRuntimeItemService.php`  
Commit: `c7d7a48c3e08cba4d9b8f7c287d75c74d0f3343b`.  
Acceptance E55 ditambahkan; belum diuji dengan fixture numeric keys.


### 5D-20 — numeric Matching keys hilang pada validasi/scoring/bootstrap
Schema mengizinkan left_key/right_key VARCHAR numerik. PHP mengubah key object JSON menjadi integer ketika decode associative; `AcademicAnswerService::matching()` dan bootstrap alias sebelumnya hanya menerima string. Jawaban Matching dapat ditolak atau hilang ketika dipulihkan.

Perbaikan:
- Matching validator menerima key string/int lalu menormalisasi string.
- Pasangan disimpan sebagai JSON object agar numeric keys tidak berubah menjadi array.
- Bootstrap memetakan raw numeric keys kembali ke alias publik.
- PG Kompleks kini menolak nilai non-string/terlalu panjang, bukan membuangnya diam-diam.

File:
- `app/Services/AcademicAnswerService.php`
- `app/Services/AttemptBootstrapService.php`

Commits:
- `e42358295d7900aa5ec5fffdebde22441af818f5`
- `6c7c3a3663ed6966dcac61835e1067b0f34b0505`
- `c76440d499064d1dee3e0c5c1e924c8def377c75`

Acceptance E56–E57 ditambahkan; belum diuji dengan numeric key fixtures dan round-trip DB.


### 5D-21 — IndexedDB quota/write failure sebelumnya dihitung sebagai cache berhasil
Pada prefetch gambar critical, kode menetapkan Blob ke state lokal sebelum media_cache.put() selesai. Jika IndexedDB menolak write (misalnya quota/storage error), catch mengabaikan error tetapi Blob tetap dipakai untuk object URL dan dihitung sebagai gambar cached. Gambar tampil pada sesi online saat itu, tetapi tidak tersedia untuk offline reload meskipun metrik cached_images menyatakan berhasil.

Perbaikan: Blob baru ditandai cached dan dipakai sebagai sumber offline setelah media_cache.put() berhasil. Jika write gagal, prepareOne() melaporkan gagal-cached dan renderer tetap dapat memakai URL asli selama jaringan tersedia.

File: assets/js/exam-media.js  
Commit: ce5c2c82fd32d7ae13c2fdd346b92aa376cf1950.  
Acceptance E58 ditambahkan; belum diuji dengan simulasi quota/write failure IndexedDB.


### 5D-22 — retry Fullscreen Pause ditolak setelah deadline walau pause sudah tercatat
Validasi deadline sebelumnya dijalankan sebelum pemeriksaan pause yang sudah terbuka. Jika server sudah mencatat FULLSCREEN_EXIT sebelum deadline tetapi response hilang dan retry tiba setelah waktu deadline awal, endpoint menolak retry sebagai ATTEMPT_DEADLINE_REACHED. Client tidak pernah menerima konfirmasi pause dan tombol pemulihan tetap terkunci, padahal pause server sudah sah.

Perbaikan: jika Attempt sudah memiliki pause event FULLSCREEN_EXIT yang masih terbuka, endpoint mengembalikan status paused yang sudah tercatat tanpa memeriksa deadline awal. Validasi deadline tetap berlaku sebelum membuat pause baru, sehingga retry tidak dapat memperpanjang waktu.

File: app/Services/AttemptFullscreenGuardService.php  
Commit: 60ece49bf236e088b10a43efb75d05f51efc9b3d.  
Acceptance E59 ditambahkan; belum diuji dengan response-loss dan retry setelah deadline.


### 5D-23 — finish reason berubah saat timeout retry memakai idempotency key submit
Client mempertahankan satu finish_key, tetapi tidak menyimpan finish_reason yang pertama. Jika request SUBMIT berhasil di server namun response hilang, lalu countdown mencapai nol, retry mengirim TIMEOUT dengan key yang sama. Payload hash berbeda sehingga server menolak IDEMPOTENCY_CONFLICT dan retry timeout dapat berulang tanpa memperoleh response final.

Perbaikan: finish_reason pertama disimpan bersama finish_key di IndexedDB dan dipakai konsisten pada seluruh retry. Server tetap menjadi otoritas deadline dan mengubah alasan menjadi TIMEOUT bila request diterima setelah deadline. Ini menjaga idempotency tanpa mempercayai jam client.

File: assets/js/exam-submit.js  
Commit: d63c2ffc7044134f68f0eee182c8f59081e2fd0c.  
Acceptance E60 ditambahkan; belum diuji dengan response-loss pada submit lalu timeout.


### 5D-24 — tab lock tidak memiliki fallback lintas-tab saat BroadcastChannel tidak tersedia
Pemeriksaan awal localStorage saja tidak atomik. BroadcastChannel menutup race pada browser modern, tetapi browser/WebView yang tidak menyediakan BroadcastChannel masih dapat melewatkan tab kedua yang menulis lock hampir bersamaan.

Perbaikan: tambahkan listener storage event untuk mendeteksi heartbeat/lock dari tab lain sebagai fallback. Jika dua tab benar-benar berlomba, keduanya dapat hard-lock (fail-closed), tetapi tidak dibiarkan aktif bersamaan.

File: assets/js/exam-tab-lock.js  
Commit: 513f3d592ea09195791d7a44f3a51e41b1721e5d.  
Acceptance E61 ditambahkan; belum diuji pada browser/WebView tanpa BroadcastChannel dan skenario multi-tab race.


### 5D-25 — sync jawaban tetap menunggu backoff lama setelah server resume
Ketika Attempt paused, Answer Sync dapat menerima ATTEMPT_PAUSED dan menjadwalkan exponential backoff hingga 30 detik. Setelah status polling memastikan server sudah resume, pemanggilan sync-needed sebelumnya tetap tertahan oleh retryTimer lama sehingga antrean jawaban tidak segera dikirim dan drain/finalisasi dapat menunggu lebih lama.

Perbaikan: event server-resumed membatalkan retry timer lama, mengembalikan backoff ke 1 detik, dan memulai sync ulang. Event ini hanya dipicu setelah state resume dikonfirmasi server.

File: assets/js/exam-sync.js  
Commit: c8d5f9e09c63c9a4892e823480c8d6f894644e87.  
Acceptance E62 ditambahkan; belum diuji dengan pause/resume dan queue retry fixture.


### 5D-26 — bukti waktu mutation offline belum dapat dianggap tepercaya
Audit Answer Sync menemukan bahwa `withinAuthority()` menerima mutation setelah deadline berdasarkan `answered_at_client` dan `client_elapsed_ms` yang dikirim browser. Batas durasi dan toleransi lima detik membatasi nilai yang tidak masuk akal, tetapi kedua field tetap dapat dimodifikasi oleh client; keduanya bukan bukti kriptografis bahwa jawaban benar-benar dibuat sebelum deadline.

Temuan ini tidak langsung diubah menjadi penolakan semua mutation terlambat karena akan merusak kebutuhan recovery jawaban offline yang sah. Sebelum penutupan Phase 6, kebijakan harus membedakan:
- mutation yang diterima server sebelum deadline;
- mutation yang sudah berada di antrean lokal sebelum deadline tetapi baru terkirim setelah koneksi pulih;
- klaim waktu client yang tidak dapat diverifikasi.

File yang diaudit: `app/Services/AnswerSyncService.php` (`withinAuthority()` dan `clientDate()`).

Status: OPEN — perlu keputusan kebijakan dan pengujian manipulasi waktu. Jangan menganggap toleransi client timestamp sebagai proteksi anti-cheat.


### 5D-27 — domain Ujian Psikologi belum tersedia pada runtime saat ini
Pemeriksaan `app/Config/Routes.php` dan `AcademicAnswerService.php` menunjukkan route/API dan validator runtime yang tersedia saat ini masih berorientasi pada alur akademik; belum ada domain instrumen Psikologi tersendiri. Ini bukan alasan untuk menambah tipe Psikologi ke `AcademicAnswerService` atau memakai randomisasi akademik untuk instrumen.

Tindak lanjut lintas-batch:
- Batch 5F harus membangun domain Psikologi tersendiri dengan versioning instrumen, section, item, aturan scoring/norma, hasil, akses, dan laporan.
- Fondasi lifecycle Attempt, jadwal, Preparation, client guard, fullscreen, monitoring, sync, dan finalisasi tetap digunakan bersama.
- Urutan section objektif lalu isian dipertahankan; urutan instrumen tidak tunduk pada randomisasi akademik.
- Rancangan baseline: `docs/CBT-HERO_BATCH_5F_PSIKOLOGI_DESIGN_BASELINE.md`.

Status: PLANNED — belum ada implementasi runtime Psikologi dan belum ada acceptance Psikologi yang dijalankan.

### 5D-28 — terdapat seam schema Psikologi, tetapi START dan scoring masih akademik-only
Audit lebih lanjut menemukan referensi `jadwal.psych_instrument_id` pada `AttemptStartService` dan `attempt.psych_instrument_id` pada `AttemptFinalizeService`. Ini menunjukkan ada hook/kolom integrasi parsial, tetapi belum membentuk runtime Psikologi yang dapat digunakan.

Batas yang terlihat pada source:
- `AttemptStartService::start()` secara eksplisit hanya menerima `kegiatan_jenis = AKADEMIK`, wajib `bank_soal_id`, dan menolak jadwal dengan `psych_instrument_id` terisi.
- `JadwalService` membatasi pilihan Kegiatan/Bank ke `AKADEMIK`, dan `PreparationService` membangun assignment dari Bank Soal akademik.
- `AttemptStartService::start()` hanya menerima `kegiatan_jenis = AKADEMIK`, wajib `bank_soal_id`, dan menolak jadwal dengan `psych_instrument_id`.
- `AttemptFinalizeService::finalize()` dan `forceFinishLocked()` masih membuat snapshot melalui `AcademicScoringService`.
- `ResultSnapshotService::create()` menulis `result_type = ACADEMIC` dan menyimpan item snapshot dengan struktur soal akademik.
- `ResultFinalizationService::finalize()` secara eksplisit menolak jadwal yang memiliki `psych_instrument_id` karena finalisasi saat ini hanya untuk hasil akademik.
- `app/Config/Routes.php` belum memaparkan endpoint manager/participant khusus instrumen Psikologi.

Implikasi desain:
- Jangan menghapus hook Psikologi yang sudah ada tanpa audit schema dan referensi.
- Jadwal/Preparation/START/Bootstrap/Sync/Finalize perlu memakai resolver domain berdasarkan jenis jadwal atau strategi domain yang eksplisit, bukan menyisipkan kondisi ad hoc ke seluruh service akademik.
- Scoring dan snapshot Psikologi harus menggunakan service serta payload result type tersendiri; hasil Psikologi tidak boleh masuk ke snapshot ACADEMIC.
- Batch 5F wajib melakukan audit schema penuh sebelum migration/SQL baru ditulis.

Status: CONFIRMED SOURCE GAP — belum ada jalur START-to-result Psikologi yang lengkap; perlu implementasi Batch 5F.


### 5D-29 — status fullscreen desktop adalah sinyal client, bukan bukti yang dapat diverifikasi server
Audit `AttemptFullscreenGuardService::resume()` menemukan server memvalidasi bahwa payload mengirim `fullscreen_active=true`, tetapi server tidak dapat memeriksa keadaan Fullscreen API browser secara independen. Browser yang dimodifikasi atau request API langsung dapat mengirim nilai tersebut tanpa benar-benar berada dalam fullscreen. Sebaliknya, event `fullscreenchange` pada client normal tetap berguna untuk mengunci workspace dan mengirim PAUSE secara operasional.

Implikasi:
- Desktop auto-fullscreen adalah guard operasional/deterrent, bukan jaminan anti-cheat atau bukti kriptografis bahwa browser selalu fullscreen.
- Jangan menyebut nilai boolean browser sebagai proof tepercaya.
- Untuk mode Exambro-required, proof harus berasal dari integrasi APK CBT-HERO yang dirancang tersendiri; kontrak proof, rotasi, validasi server, dan threat model harus diaudit sebelum diaktifkan.
- Server tetap menjadi otoritas status Attempt dan pause/resume, tetapi tidak boleh mengklaim dapat mengesahkan fullscreen desktop dari request client.

Status: LIMITATION CONFIRMED — perlu dicantumkan pada spesifikasi keamanan dan acceptance desktop/Exambro.


### 5D-30 — gate Exambro saat ini hanya memeriksa proof tidak kosong
Pada `AttemptStartService::start()` dan `AttemptResumeService::resume()`, ketika `exam_browser_required=1`, source hanya memeriksa bahwa string `exam_browser_proof` tidak kosong. Belum terlihat validasi signature, challenge, expiry, audience, device binding, atau replay protection untuk proof tersebut.

Implikasi:
- Gate ini saat ini hanya presence-check, belum membuktikan request berasal dari APK Exambro CBT-HERO.
- Jangan mengaktifkan `exam_browser_required=1` sebagai kontrol keamanan produksi sebelum validator proof server tersedia.
- Desain APK harus menetapkan challenge/response yang terikat ke Attempt, participant, client generation, expiry, dan nonce; server harus memverifikasi signature dan menolak replay.
- Mekanisme desktop fullscreen tidak boleh dianggap pengganti proof APK.

Status: SECURITY GAP CONFIRMED — proof verifier dan acceptance anti-forgery/replay wajib menjadi bagian integrasi Exambro.

### 5D-31 — kebijakan deadline mutation dikunci: STRICT (keputusan 30 November 2026)
Keputusan pemilik proyek: **STRICT**. Batas akhir ujian adalah batas otoritatif server untuk menerima mutation jawaban baru.

Aturan:
1. Mutation yang pertama kali diterima server sebelum atau tepat pada deadline dapat diterima sesuai validasi normal.
2. Mutation baru yang diterima server setelah deadline ditolak, termasuk mutation yang baru disinkronkan dari offline queue setelah koneksi pulih.
3. `answered_at_client` dan `client_elapsed_ms` tidak dapat mengubah keputusan deadline dan tidak dapat dipakai untuk mengklaim bahwa mutation offline terjadi sebelum deadline.
4. Retry/replay idempotent atas mutation yang sudah diterima dan dicatat server sebelum deadline harus mengembalikan ACK/hasil penerimaan terdahulu, bukan diperlakukan sebagai mutation baru.
5. Setelah deadline, client harus menghentikan input, menjalankan finalisasi TIMEOUT sesuai otoritas server, dan membersihkan/menandai queue yang tidak diterima sebagai REJECTED_EXPIRED. UI harus menjelaskan bahwa jawaban yang belum sempat diterima server sebelum deadline tidak masuk hasil.
6. Tidak ada grace period sinkronisasi. Toleransi 5 menit yang pernah dibahas tidak dipakai.

Konsekuensi yang disengaja: peserta yang menjawab saat offline tetapi baru mengirim jawaban setelah deadline dapat kehilangan jawaban tersebut. Ini adalah trade-off kebijakan STRICT demi integritas waktu ujian; sistem tetap berupaya menyimpan lokal selama sesi aktif, tetapi penyimpanan lokal bukan penerimaan server.

Acceptance E63 harus menguji secara eksplisit skenario ini, termasuk backdated client timestamp, elapsed time palsu, mutation online terlambat, mutation offline terlambat, dan retry idempotent atas mutation yang server telah ACK sebelum deadline.

Status: POLICY DECIDED — implementasi kode dan security acceptance masih harus dikerjakan; keputusan ini sendiri bukan bukti bahwa runtime telah menegakkannya.


### 5D-32 — kebijakan gangguan koneksi saat ujian: tetap berjalan dengan peringatan (keputusan 30 November 2026)
Keputusan pemilik proyek: **OPS C**. Ketika koneksi terputus, Attempt tetap berjalan dan peserta boleh melanjutkan menjawab secara offline. Client harus memberi peringatan yang jelas kepada peserta dan status gangguan/sinkronisasi harus terlihat oleh pengawas.

Batas kebijakan:
1. Gangguan koneksi tidak otomatis menjeda Attempt dan tidak mengubah deadline.
2. Client menyimpan jawaban lokal dalam antrean offline selama sesi berjalan dan terus mencoba sinkronisasi saat koneksi pulih.
3. Mutation baru tetap harus diterima server sebelum deadline sesuai kebijakan STRICT 5D-31. Jawaban lokal bukan ACK server.
4. Mutation yang belum diterima server sampai deadline ditandai REJECTED_EXPIRED dan tidak masuk hasil; tidak ada grace period.
5. Status koneksi dan jumlah antrean tertunda perlu terlihat oleh peserta serta pengawas agar risiko kehilangan jawaban tidak tersembunyi.
6. UI harus membedakan status tersimpan lokal, menunggu sinkronisasi, sudah diterima server, dan ditolak karena kedaluwarsa.

Status: POLICY DECIDED — implementasi indikator peserta/pengawas, penyimpanan lokal, retry, dan acceptance masih harus dikerjakan. Keputusan ini bukan bukti runtime sudah memenuhi kebijakan.


### 5D-33 — implementasi awal STRICT server-time gate dan durable mutation ACK ledger

Perubahan source pada 30 November 2026:
- AnswerSyncService::withinAuthority() kini hanya membandingkan waktu server dengan deadline_at. answered_at_client dan client_elapsed_ms tidak lagi dapat meloloskan mutation baru setelah deadline.
- Replay mutation yang sudah di-ACK diperkuat melalui tabel ledger attempt_answer_mutations, sehingga ACK lama tetap dapat dikembalikan meskipun item yang sama telah menerima mutation lebih baru.
- Replay dengan mutation ID sama tetapi item/revision berbeda menghasilkan IDEMPOTENCY_CONFLICT, dan client memperlakukannya sebagai penolakan permanen.
- SQL upgrade terpisah tersedia di docs/CBT-HERO_PHASE_6D_ANSWER_SYNC_IDEMPOTENCY_UPGRADE.sql.
- E63 diperjelas agar menguji replay historis, bukan hanya replay mutation terakhir pada satu response.

Status: IMPLEMENTED IN SOURCE — NOT TESTED. SQL upgrade harus diterapkan sebelum deploy source. E63 tetap OPEN sampai migration, automated/integration tests, dan skenario acceptance dijalankan. Audit race/concurrency dan perilaku rollback juga masih perlu diverifikasi.


### 5D-34 — transaction serialization and visible rejection state (30 November 2026)

Audit lanjutan AnswerSyncService:
- `sync()` membuka transaksi database sebelum mengambil Attempt melalui `AttemptOwnershipService::owned(..., true)`.
- Query ownership menambahkan `FOR UPDATE`; request sync untuk Attempt yang sama diserialisasi oleh row lock selama transaksi berjalan.
- Penulisan response, ledger mutation, dan kenaikan `server_sync_revision` berada dalam transaksi yang sama. Jika transaksi rollback, ACK tidak boleh dianggap tersimpan.
- Pemeriksaan ledger dipindahkan sebelum lookup item runtime agar replay atas mutation yang sudah di-ACK tetap mendapat ACK aslinya tanpa bergantung pada metadata assignment saat ini.
- Client menyimpan daftar mutation yang ditolak permanen pada `runtime_state.rejected_mutations`, menghapusnya dari antrean retry, dan menampilkan status `Tersinkron · N jawaban ditolak` alih-alih menyebut antrean kosong sebagai sinkron penuh.

Batas yang masih harus diuji:
- Deadlock/duplicate-key dan rollback pada dua request bersamaan untuk Attempt yang sama.
- Migrasi ledger wajib tersedia sebelum endpoint sync versi ini digunakan.
- Status penolakan harus bertahan setelah refresh/recovery IndexedDB.
- Pengujian browser harus memastikan status penolakan tidak tertimpa oleh status bootstrap atau event sync lain.
- Validasi UX rinci per nomor soal dan prosedur pengawas masih bagian acceptance, bukan dinyatakan selesai hanya dari label status.

Status: SOURCE HARDENED — NOT TESTED. E63 tetap OPEN.
