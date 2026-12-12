# CBT-HERO — PHASE 6 Attempt Engine + IndexedDB + Sync + Timer Acceptance

Tanggal baseline: 2026-09-29

> **Status pengujian: DEFERRED.**
> Pengujian dijalankan pada checkpoint akhir Master Ujian Akademis sebelum
> Master Ujian Psikologi. DEFERRED bukan PASS.

## Scope

Phase 6 akademik mencakup:

- START Attempt dari Prepared Assignment READY;
- RESUME/re-entry;
- satu peserta maksimum satu Attempt ACTIVE;
- satu Attempt satu client generation;
- bootstrap package tanpa answer key;
- IndexedDB/Dexie local-first;
- Answer Sync batch kecil dan revision-safe;
- timer authority dari `deadline_at`;
- recovery refresh/offline;
- duplicate-tab guard;
- media manifest/prefetch gambar kritis;
- submit melalui satu modal konfirmasi final yang menampilkan ringkasan jawaban;
- timeout offline → TIMEOUT_PENDING → reconnect → sync → finalize;
- finalize idempotent;
- provisional/complete academic result snapshot.

## SQL

Jalankan setelah upgrade Phase 5B:

```text
docs/CBT-HERO_PHASE_6_ATTEMPT_ENGINE_UPGRADE.sql
```

Tabel `participant_operations` menyimpan idempotency command START, RESUME, dan
FINALIZE. Mutation jawaban tetap memakai `mutation_id + client_revision`.

## Answer Contract Client

| Tipe | Payload |
|---|---|
| PG | `{"selected":"A"}` |
| PG Kompleks | `{"selected":["A","C"]}` |
| PG Bertingkat | `{"selected":"B"}` |
| Menjodohkan | `{"pairs":{"L1":"R3","L2":"R1"}}` |
| Isian Singkat | `{"value":"jawaban"}` |
| Uraian | `{"text":"jawaban panjang"}` |

Server menghitung skor sendiri. Client tidak pernah mengirim skor/kunci.

Khusus Menjodohkan, `left_key/right_key` internal tidak dikirim ke participant.
Preparation membuat opaque presentation key acak untuk sisi kiri/kanan dan Answer
Sync menerjemahkannya kembali di server sebelum validasi/scoring. Pergantian kontrak
ini ikut fingerprint Preparation sehingga assignment lama terdeteksi STALE.

## Acceptance tersimpan

| ID | Langkah | Hasil yang diharapkan |
|---|---|---|
| E01 | Peserta login dan buka Konfirmasi ujian yang Prepared READY. | Tombol Mulai aktif sesuai window/access/token. |
| E02 | Double click/retry START. | Hanya satu Attempt dibuat; idempotency/retry mengembalikan Attempt yang sama. |
| E03 | Peserta sudah punya Attempt ACTIVE lalu START ujian lain. | Ditolak ACTIVE_ATTEMPT_EXISTS. |
| E04 | START ketika Prepared Assignment belum READY/stale. | Ditolak NOT_PREPARED; tidak ada randomisasi fallback. |
| E05 | START akademik Bank tingkat 9 oleh peserta tingkat lain. | Ditolak LEVEL_MISMATCH. |
| E06 | Token ON dengan token salah. | START/RESUME ditolak TOKEN_INVALID. |
| E07 | Exam Browser required tanpa proof. | Ditolak EXAM_BROWSER_REQUIRED. |
| E08 | Bootstrap setelah START. | Package berisi soal assignment, snapshot peserta, timer, answers ACK, media manifest. |
| E09 | Audit bootstrap package. | Tidak ada is_correct, point_value PG Bertingkat, accepted answer, rubric rahasia, atau pasangan benar Matching. Key internal pasangan Matching tidak dikirim; client memakai opaque presentation key. |
| E10 | PG/PGK/PGB dikerjakan. | Payload lokal sesuai tipe dan server melakukan validasi sendiri. |
| E11 | Menjodohkan dengan gambar/rumus pada sisi kanan. | Daftar pasangan kanan tetap dapat dilihat; satu pilihan kanan tidak dapat dipakai dua kali. |
| E12 | Isian teks/numeric dan Uraian dikerjakan. | Nilai disimpan lokal dan tersinkron sesuai matcher/server contract. |
| E13 | Matikan jaringan, jawab beberapa soal, pindah nomor. | UI tetap bekerja; jawaban tersimpan IndexedDB; tidak hilang saat navigasi. |
| E14 | Refresh saat offline dengan cache tersedia. | Workspace pulih dari IndexedDB tanpa kehilangan jawaban lokal. |
| E15 | Sambungkan jaringan kembali. | Queue terkirim batch kecil; retry tidak storm; status kembali Tersinkron. |
| E16 | Kirim mutation duplicate. | Server ACK aman tanpa write/score ganda. |
| E17 | Kirim client_revision lebih lama. | Di-ignore sebagai STALE_REVISION tanpa merusak jawaban terbaru. |
| E18 | Buka Attempt sama di tab kedua. | Tab kedua diblok lokal; tab utama tetap berjalan. |
| E19 | Tutup browser 5 menit lalu buka kembali. | Timer berkurang 5 menit; browser close tidak pause. |
| E20 | Putus jaringan sampai timer 0. | Input lock, TIMEOUT_PENDING lokal, jawaban pending sebelum timeout tetap tersimpan. |
| E21 | Koneksi kembali setelah E20. | Pending valid disync lalu FINALIZE TIMEOUT. |
| E22 | Klik Selesai. | Modal menampilkan total/dijawab/belum dijawab/ditandai → konfirmasi final → drain queue → FINALIZE SUBMIT. |
| E23 | Finalize request diulang dengan Idempotency-Key sama. | State FINISHED sama dikembalikan; snapshot tidak digandakan destruktif. |
| E24 | Setelah FINISHED. | `attempt_active_lock` dilepas dan peserta dapat membuka ujian lain. |
| E25 | Refresh workspace setelah FINISHED. | Dialihkan ke halaman selesai. |
| E26 | Result visibility OFF. | Halaman selesai tidak menampilkan skor. |
| E27 | Result visibility ON dan seluruh skor auto selesai. | Nilai final dapat tampil. |
| E28 | Ada Uraian berjawab belum dikoreksi. | scoring_status IN_PROCESS, final_score belum final. |
| E29 | Media gambar pada soal/opsi. | Gambar termuat dari manifest/route Attempt; audio/video GDrive tetap streaming online. |
| E30 | Coba memakai client_uuid lain tanpa Reset Akses. | Ditolak CLIENT_MISMATCH. |
| E31 | Setelah Reset Akses (Phase 7) generation berubah dan pause server dibuat. | Client lama invalid; resume generation baru melanjutkan Attempt yang sama dan deadline bergeser sebesar pause. |
| E32 | Pindah device/cache hilang tetapi server ACK sudah ada. | Bootstrap membangun ulang jawaban yang sudah ACK; jawaban local-only device lama tidak dapat dipulihkan. |
| E33 | Server mengembalikan ACK retryable (misalnya Attempt sedang dijeda) atau tidak mengembalikan ACK untuk mutation dalam batch. | Client memakai exponential backoff dan tidak mengulang request rapat, termasuk ketika drain dipanggil saat submit. Setelah kondisi pulih, queue dapat disinkronkan. |
| E34 | Server sudah mengembalikan status Attempt non-ACTIVE, lalu browser di-refresh ketika jaringan putus. | Cache lokal tidak menghidupkan kembali workspace; participant dikunci karena status server terakhir sudah non-ACTIVE. |
| E35 | Ada input teks pending debounce, lalu server menerapkan revision REANSWER/VOID pada item itu. | Client flush snapshot input lebih dulu, baru menerapkan policy revision; jawaban lama tidak muncul kembali setelah dihapus. |
| E36 | Pengawas pause Attempt saat workspace peserta terbuka, lalu resume dari Manager. | Status poll mengunci input dan membekukan timer saat pause; setelah server resume, client membuka kembali sesi dan sinkronisasi berlanjut. |
| E37 | Pause Fullscreen Guard gagal tersimpan karena jaringan putus, lalu koneksi kembali. | Pesan error tidak memutus retry; pause dikirim ulang dengan Idempotency-Key yang sama sampai terkonfirmasi. |
| E38 | Attempt sudah paused sebelum workspace dibuka (termasuk Exambro-required). | Timer langsung menampilkan remaining_seconds yang dibekukan; input tetap terkunci sampai server resume atau Fullscreen Guard memvalidasi resume. |
| E39 | Client menerima 401/403/404/409 otoritatif dari status API (misalnya CLIENT_MISMATCH atau CLIENT_GENERATION_MISMATCH). | Workspace hard-lock, tombol resume fullscreen tidak ditawarkan, cache ditandai BLOCKED, dan answer sync berhenti. |
| E40 | Attempt diakhiri Manager saat workspace peserta masih terbuka. | Poll status mengunci input dan menampilkan overlay selesai dengan tautan kembali ke daftar ujian. |
| E41 | Server berhasil memproses Fullscreen Resume tetapi response hilang; peserta mencoba lagi. | Client mengirim Idempotency-Key resume yang sama dan menerima replay sukses tanpa menambah paused_seconds/deadline dua kali. |
| E42 | Fullscreen Pause berhasil, lalu Manager sudah resume sebelum retry pause dengan key lama tiba. | Replay pause melaporkan state server terkini (paused=false); client tidak menampilkan tombol resume palsu dan mengunci ulang jika browser masih keluar fullscreen. |
| E43 | Server menyatakan Attempt FINISHED/SUPERSEDED atau status API mengembalikan ATTEMPT_NOT_ACTIVE. | Timer berhenti, input tetap terkunci, dan workspace menampilkan status terminal tanpa mengirim TIMEOUT kedua. |
| E44 | Timeout finalization gagal sementara ketika koneksi sudah online (misalnya 5xx setelah sync drain). | State TIMEOUT_PENDING tetap tersimpan dan client mencoba ulang finalisasi dengan exponential backoff; Idempotency-Key tetap sama sampai sukses. |
| E45 | Server pause/resume sudah terdeteksi status polling, lalu browser refresh saat offline. | Cache memulihkan server_paused, pause_reason, dan remaining_seconds terakhir; timer/input tetap mengikuti status pause/resume terakhir yang diketahui. |
| E46 | Bootstrap menerima penolakan otoritatif (Attempt nonaktif/client mismatch), lalu browser refresh offline. | Status BLOCKED sudah dipersist sehingga cache lama tidak dapat menghidupkan kembali workspace. |
| E47 | Manager mengubah akses Jadwal menjadi TAHAN setelah Attempt dibuat; peserta refresh workspace. | Bootstrap menolak re-entry dengan SCHEDULE_HELD; peserta yang sudah berada di workspace tanpa refresh tetap berjalan, sesuai policy TAHAN. |
| E48 | Paket ujian berisi gambar lokal critical; peserta membuka paket online lalu reload offline. | Blob gambar tersimpan di IndexedDB dan dirender dari object URL; cache blob dibersihkan saat Attempt selesai. |
| E49 | Live revision menambahkan/mengganti gambar critical. | Media baru ikut diprefetch/cache sebelum renderer menerapkan perubahan; tidak mengirim PACKAGE_READY duplikat. |
| E50 | Endpoint image lambat/tidak merespons saat bootstrap. | Prefetch berhenti maksimal 8 detik per asset; bootstrap tetap dapat menampilkan soal dan tidak menunggu request media tanpa batas. |
| E51 | Paket memiliki banyak gambar critical pada banyak participant bersamaan. | Tiap client membatasi maksimal empat fetch gambar bersamaan agar prefetch tidak membuat burst request tak terbatas. |
| E52 | Dua tab membuka Attempt hampir bersamaan sebelum localStorage lock sempat terlihat oleh tab lain. | BroadcastChannel ALIVE mendeteksi race; paling banyak satu tab melanjutkan, tab lain hard-lock. |
| E53 | Tab masuk Back-Forward Cache lalu dipulihkan dengan pageshow persisted. | Tab memeriksa lock terbaru dan mengaktifkan heartbeat kembali; tab lain tidak dapat membuka Attempt bersamaan. |
| E54 | Resume operation lama di-replay setelah Attempt mengalami pause baru. | Server mengembalikan pause state terkini; client tetap terkunci dan tidak menampilkan resume sukses palsu. |
| E55 | Bank memakai option_key numerik (misalnya "1", "2", "3"). | Runtime mempertahankan semua opsi dalam urutan Prepared Assignment; tidak ada opsi yang hilang karena key berubah menjadi integer saat decode JSON/PHP. |
| E56 | Bank Matching memakai left_key/right_key numerik dan peserta menyimpan pasangan. | Sync, storage JSON, scoring, dan bootstrap alias mempertahankan key numerik; pasangan tidak hilang saat PHP mengubah key menjadi integer. |
| E57 | PG Kompleks menerima payload selected yang berisi tipe non-string atau key melebihi 64 karakter. | Payload ditolak sebagai ANSWER_INVALID; nilai invalid tidak dibuang diam-diam menjadi jawaban parsial. |
| E58 | IndexedDB menolak penyimpanan Blob gambar critical (quota/write failure). | Gambar tidak dihitung sebagai cached; saat online renderer tetap memakai URL asli, dan offline recovery tidak mengklaim gambar tersedia jika Blob gagal disimpan. |
| E59 | Fullscreen Pause sudah tercatat sebelum deadline, tetapi response hilang dan retry tiba setelah deadline awal. | Server mengembalikan pause yang sudah tercatat; retry tidak membuat pause baru atau mengubah deadline. Deadline tetap diperiksa untuk pause baru. |
| E60 | Request SUBMIT berhasil di server tetapi response hilang; sebelum retry, countdown mencapai nol dan client mencoba TIMEOUT. | finish_key dan finish_reason pertama tetap dipakai; server mengembalikan hasil idempotent, dan deadline server menentukan apakah finish_reason final menjadi TIMEOUT. |
| E61 | Browser/WebView tidak menyediakan BroadcastChannel; dua tab membuka Attempt hampir bersamaan. | Storage event mendeteksi lock tab lain; jika race tidak dapat ditentukan, workspace gagal secara aman (hard-lock), bukan membiarkan dua tab aktif. |
| E62 | Answer Sync sedang backoff karena ATTEMPT_PAUSED, lalu status polling mengonfirmasi server sudah resume. | Retry timer lama dibatalkan dan antrean jawaban segera dicoba ulang dengan backoff awal; drain/finalisasi tidak tertahan oleh backoff pause sebelumnya. |
| E63 | (a) Mutation online baru dikirim setelah deadline; (b) mutation offline dijawab sebelum deadline menurut client tetapi baru diterima server setelah deadline dengan timestamp dimundurkan dan elapsed time palsu; (c) retry idempotent atas mutation yang server sudah ACK sebelum deadline, termasuk setelah mutation lain pada item yang sama diterima. Ledger `attempt_answer_mutations` mengembalikan ACK/revision asli dan tidak menulis jawaban atau scoring ulang. | **STRICT:** (a) dan (b) ditolak berdasarkan waktu penerimaan server; client timestamp tidak mengubah hasil dan tidak ada grace period. (c) mengembalikan ACK/hasil terdahulu karena bukan mutation baru. Queue yang tidak pernah diterima server ditandai REJECTED_EXPIRED dan tidak masuk scoring. |\n| E64 | Desktop browser mengirim `fullscreen_active=true` ke endpoint resume secara langsung ketika browser sebenarnya tidak fullscreen. | Sistem mencatat keterbatasan trust boundary: nilai fullscreen dari browser adalah sinyal client, bukan proof server-verifiable. Klaim produk dibatasi sebagai guard operasional; mode Exambro-required harus memakai proof APK yang divalidasi server. |\n| E65 | Client mengirim string `exam_browser_proof` sembarang atau proof lama/replayed saat START/RESUME dengan `exam_browser_required=1`. | Server menolak proof tanpa signature/challenge valid, expired, salah Attempt/participant/client generation, atau nonce yang sudah dipakai. Presence-check string non-kosong saja tidak boleh dianggap verifikasi Exambro. |\n
## Catatan Exam Browser

Keputusan deadline: STRICT. Server menolak setiap mutation baru yang pertama kali diterima setelah deadline, termasuk offline queue; client timestamp tidak memberi pengecualian dan tidak ada grace period. Retry idempotent untuk mutation yang sudah di-ACK server sebelum deadline tetap mengembalikan hasil terdahulu.

Phase 6 sudah menyediakan gate `exam_browser_proof` pada START/RESUME ketika
`exam_browser_required=1`. Integrasi proof konkret dengan aplikasi Exam Browser
yang dipilih harus dikunci bersama konfigurasi Pelaksanaan/Exam Browser pada
phase operasional; browser biasa tanpa proof ditolak.

## Status

**DEFERRED — belum dijalankan.** Acceptance E65 mensyaratkan implementasi proof verifier APK/server terlebih dahulu.


| E66 | Koneksi peserta terputus ketika Attempt aktif; peserta tetap menjawab offline, pengawas memantau, koneksi pulih sebelum atau sesudah deadline. | Attempt tidak otomatis pause; peserta dan pengawas melihat status offline serta antrean tertunda. Jawaban yang diterima server sebelum deadline diproses normal; jawaban yang baru tiba setelah deadline ditolak STRICT, ditandai REJECTED_EXPIRED, dan tidak masuk scoring. UI membedakan tersimpan lokal, pending sync, server ACK, dan expired. Deadline tidak berubah. |
| E67 | Mutation ditolak permanen oleh server (termasuk TIME_EXPIRED) lalu peserta refresh workspace atau memulihkan paket dari IndexedDB. | Mutation dikeluarkan dari retry queue, alasan penolakan dan identitas mutation dipersist pada runtime_state, dan UI tetap menampilkan jumlah jawaban ditolak; antrean kosong tidak boleh dilabeli sebagai sinkron penuh tanpa peringatan. |

## Eksekusi CI — 12 Desember 2026

**PASS — subset Answer Sync service/database.**

Workflow MariaDB 10.4 disposable GitHub Actions:
- Run: `48957937026`
- Commit test: `fbd1b4bf0cacca59f218cc9bf7eb84dd65aab6ee`
- PHP lint + PHPUnit: PASS pada PHP 8.2 dan 8.3.
- Migration ledger + FK/unique/index smoke: PASS.
- `MariaDbBatch5dAnswerSyncTest`: **1 test, 30 assertions PASS** (termasuk ParticipantOperationService replay).

Skenario yang terbukti:
- Mutation yang pertama kali diterima server setelah deadline ditolak `TIME_EXPIRED`, walaupun timestamp client dibuat sebelum deadline dan elapsed time dimundurkan/dipalsukan.
- Mutation valid diterima dengan server revision monotonik.
- Replay mutation yang pernah di-ACK tetap mengembalikan ACK/revision asli setelah deadline dan setelah mutation lebih baru pada item yang sama.
- ParticipantOperationService: first-use key membuat operasi IN_PROGRESS, complete menyimpan Attempt, replay key yang sama mengembalikan operasi COMPLETED/Attempt yang sama, dan payload berbeda ditolak. Ini menguji replay pada service operation ledger, bukan race dua sesi START/RESUME.
- Replay lama tidak menimpa jawaban terbaru atau menurunkan server revision.
- Reuse mutation ID dengan client revision berbeda ditolak `IDEMPOTENCY_CONFLICT`.
- Mutation yang ditolak karena deadline tidak menghasilkan response maupun ledger row.

**Batas klaim:** ini membuktikan subset Answer Sync replay/STRICT dan participant operation replay pada level service/MariaDB, bukan concurrency START/RESUME atau seluruh E01–E67/PRM01–PRM20.

**Masih DEFERRED:** E63(a) sebagai skenario terpisah, transaksi race/rollback/fault injection, START/RESUME idempotency bersamaan, control-operation race, full HTTP/API, browser IndexedDB/offline/quota, multi-tab, media lifecycle, mobile browser dan device acceptance.
